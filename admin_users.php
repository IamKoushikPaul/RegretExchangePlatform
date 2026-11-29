<?php
session_start();

require_once __DIR__ . "/includes/database.php";
require_once __DIR__ . "/includes/csrf.php";

require_once __DIR__ . "/includes/admin_guard.php";

$adminId = (int) $_SESSION["user_id"];

// Delete a normal user and everything that belongs to them
function delete_user_as_admin(mysqli $conn, int $userId): string
{
    // Only normal users can be deleted, never admins
    $stmt = $conn->prepare(
        "SELECT profile_picture FROM users WHERE user_id = ? AND role = 'user'"
    );
    $stmt->bind_param("i", $userId);
    $stmt->execute();
    $user = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$user) {
        return "error";
    }

    try {
        $conn->begin_transaction();

        // Comments, votes and reports on this user's stories
        foreach (["comments", "supports", "reports"] as $table) {
            $stmt = $conn->prepare("
                DELETE FROM $table
                WHERE regret_id IN (SELECT regret_id FROM regrets WHERE user_id = ?)
            ");
            $stmt->bind_param("i", $userId);
            $stmt->execute();
            $stmt->close();
        }

        // Things this user did on other stories, and their alerts
        foreach (["comments", "supports", "reports", "notifications"] as $table) {
            $stmt = $conn->prepare("DELETE FROM $table WHERE user_id = ?");
            $stmt->bind_param("i", $userId);
            $stmt->execute();
            $stmt->close();
        }

        $stmt = $conn->prepare("DELETE FROM regrets WHERE user_id = ?");
        $stmt->bind_param("i", $userId);
        $stmt->execute();
        $stmt->close();

        $stmt = $conn->prepare("DELETE FROM users WHERE user_id = ? AND role = 'user'");
        $stmt->bind_param("i", $userId);
        $stmt->execute();
        $stmt->close();

        $conn->commit();
    } catch (Throwable $e) {
        $conn->rollback();

        return "error";
    }

    // Remove the profile picture file too
    $file = $user["profile_picture"] ?? "";

    if ($file && preg_match('/^[a-f0-9]{32}\.(jpg|png|webp)$/', $file)) {
        @unlink(__DIR__ . "/uploads/avatars/" . $file);
    }

    return "deleted";
}

// Which users to show: all, active or blocked
$filter = $_GET["status"] ?? "all";
if (!in_array($filter, ["all", "active", "blocked"], true)) {
    $filter = "all";
}

$search = mb_substr(trim($_GET["q"] ?? ""), 0, 100);

$messages = [
    "blocked"   => "User blocked. They can no longer use their account.",
    "unblocked" => "User unblocked. They can log in again.",
    "deleted"   => "User and all their stories, comments and votes were deleted.",
    "promoted"  => "This user is now an admin.",
    "demoted"   => "This admin is now a normal user.",
    "error"     => "Could not change this user. Please try again.",
];

// Block or unblock a user
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $userId = filter_input(INPUT_POST, "user_id", FILTER_VALIDATE_INT);
    $action = $_POST["action"] ?? "";
    $result = "error";

    if (
        csrf_valid() &&
        $userId && $userId > 0 &&
        $userId !== $adminId &&
        ($action === "block" || $action === "unblock" || $action === "delete")
    ) {
        if ($action === "delete") {
            $result = delete_user_as_admin($conn, $userId);
        }
    }

    if (
        $result === "error" &&
        $action !== "delete" &&
        csrf_valid() &&
        $userId && $userId > 0 &&
        $userId !== $adminId &&
        ($action === "block" || $action === "unblock")
    ) {
        $newStatus = $action === "block" ? "blocked" : "active";

        // Only normal users can be changed here, never admins
        $stmt = $conn->prepare("
            UPDATE users
            SET status = ?
            WHERE user_id = ? AND role = 'user'
        ");
        $stmt->bind_param("si", $newStatus, $userId);
        $stmt->execute();

        if ($stmt->affected_rows > 0) {
            $result = $action === "block" ? "blocked" : "unblocked";
        }

        $stmt->close();
    }

    // Give or take away the admin role (never for yourself)
    if (
        $result === "error" &&
        csrf_valid() &&
        $userId && $userId > 0 &&
        $userId !== $adminId &&
        ($action === "make_admin" || $action === "remove_admin")
    ) {
        if ($action === "make_admin") {
            $stmt = $conn->prepare("
                UPDATE users SET role = 'admin'
                WHERE user_id = ? AND role = 'user' AND status = 'active'
            ");
        } else {
            $stmt = $conn->prepare("
                UPDATE users SET role = 'user'
                WHERE user_id = ? AND role = 'admin'
            ");
        }

        $stmt->bind_param("i", $userId);
        $stmt->execute();

        if ($stmt->affected_rows > 0) {
            $result = $action === "make_admin" ? "promoted" : "demoted";
        }

        $stmt->close();
    }

    $conn->close();
    header(
        "Location: admin_users.php?status=" . urlencode($filter)
        . "&q=" . urlencode($search)
        . "&msg=" . $result
    );
    exit;
}

// Numbers shown in the cards at the top
$userNumbers = $conn->query("
    SELECT COUNT(*) AS total,
           COALESCE(SUM(status = 'active'), 0)  AS active,
           COALESCE(SUM(status = 'blocked'), 0) AS blocked,
           COALESCE(SUM(role = 'admin'), 0)     AS admins,
           COALESCE(SUM(created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)), 0) AS new_week
    FROM users
")->fetch_assoc();

$message = $messages[$_GET["msg"] ?? ""] ?? "";

// Get users with their story and comment counts
$sql = "SELECT
            u.user_id,
            u.name,
            u.email,
            u.role,
            u.status,
            u.profile_picture,
            u.created_at,
            (SELECT COUNT(*) FROM regrets r
              WHERE r.user_id = u.user_id) AS regret_count,
            (SELECT COUNT(*) FROM comments c
              WHERE c.user_id = u.user_id) AS comment_count
        FROM users u
        WHERE 1 = 1";

$types = "";
$params = [];

if ($filter !== "all") {
    $sql .= " AND u.status = ?";
    $types .= "s";
    $params[] = $filter;
}

if ($search !== "") {
    $like = "%" . addcslashes($search, "%_\\") . "%";
    $sql .= " AND (u.name LIKE ? OR u.email LIKE ?)";
    $types .= "ss";
    array_push($params, $like, $like);
}

$sql .= " ORDER BY u.created_at DESC LIMIT 200";

// Download the list as a CSV file (opens in Excel)
if (($_GET["export"] ?? "") === "csv") {
    // A cell that starts with = + - @ could run as a formula in Excel
    $safe = function ($value): string {
        $value = (string) $value;

        return preg_match('/^[=+\-@\t\r]/', $value) ? "'" . $value : $value;
    };

    $exportStmt = $conn->prepare(str_replace(" LIMIT 200", "", $sql));

    if ($params) {
        $exportStmt->bind_param($types, ...$params);
    }

    $exportStmt->execute();
    $exportRows = $exportStmt->get_result();

    header("Content-Type: text/csv; charset=utf-8");
    header("Content-Disposition: attachment; filename=users-" . date("Y-m-d") . ".csv");

    echo "\xEF\xBB\xBF"; // so Excel reads the letters correctly
    $out = fopen("php://output", "w");

    fputcsv($out, ["ID", "Name", "Email", "Role", "Status", "Stories", "Comments", "Joined"]);

    while ($row = $exportRows->fetch_assoc()) {
        fputcsv($out, [
            $row["user_id"],
            $safe($row["name"]),
            $safe($row["email"]),
            $row["role"],
            $row["status"],
            $row["regret_count"],
            $row["comment_count"],
            $row["created_at"],
        ]);
    }

    fclose($out);
    $conn->close();
    exit;
}

$stmt = $conn->prepare($sql);

if ($params) {
    $stmt->bind_param($types, ...$params);
}

$stmt->execute();
$users = $stmt->get_result();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin User Management | Regret Exchange</title>
    <link rel="stylesheet" href="css/style.css">

    <style>
        .admin-page {
            max-width: 1100px;
            margin: 40px auto;
            padding: 0 20px;
        }

        .admin-links a {
            margin-right: 14px;
        }

        .toolbar {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 12px;
            margin: 20px 0;
        }

        .filter-tabs {
            display: flex;
            gap: 10px;
        }

        .filter-tabs a {
            padding: 8px 16px;
            border: 1px solid #cbd5e1;
            border-radius: 20px;
            background: #fff;
            color: #334155;
            text-decoration: none;
        }

        .filter-tabs a.active {
            background: #4f46e5;
            border-color: #4f46e5;
            color: #fff;
        }

        .search-form {
            display: flex;
            gap: 8px;
            margin-left: auto;
        }

        .search-form input {
            padding: 9px 12px;
            border: 1px solid #cbd5e1;
            border-radius: 7px;
            min-width: 220px;
            font: inherit;
        }

        .search-form button {
            padding: 9px 16px;
            border: none;
            border-radius: 7px;
            background: #4f46e5;
            color: #fff;
            cursor: pointer;
            font: inherit;
        }

        .flash {
            padding: 12px;
            margin-bottom: 15px;
            border-radius: 6px;
            background: #dcfce7;
            color: #166534;
        }

        .table-wrap {
            overflow-x: auto;
            background: #fff;
            border: 1px solid #e2e8f0;
            border-radius: 10px;
        }

        .users-table {
            width: 100%;
            border-collapse: collapse;
            min-width: 760px;
        }

        .users-table th,
        .users-table td {
            padding: 12px 14px;
            text-align: left;
            border-bottom: 1px solid #e2e8f0;
            overflow-wrap: anywhere;
        }

        .users-table th {
            background: #f8fafc;
            font-size: 13px;
            color: #475569;
        }

        .users-table tr:last-child td {
            border-bottom: none;
        }

        .badge {
            display: inline-block;
            padding: 3px 10px;
            border-radius: 20px;
            font-size: 12px;
            background: #dcfce7;
            color: #166534;
        }

        .badge.blocked {
            background: #fee2e2;
            color: #991b1b;
        }

        .badge.admin {
            background: #eef2ff;
            color: #4338ca;
        }

        .users-table form {
            margin: 0;
        }

        .users-table button {
            padding: 7px 14px;
            border: none;
            border-radius: 6px;
            cursor: pointer;
            font: inherit;
            color: #fff;
            background: #dc2626;
        }

        .users-table button.unblock {
            background: #16a34a;
        }

        .muted {
            color: #94a3b8;
            font-size: 13px;
        }

        .user-cards {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
            gap: 14px;
            margin-bottom: 22px;
        }

        .user-card {
            padding: 16px;
            text-align: center;
        }

        .user-card strong {
            display: block;
            color: #4f46e5;
            font-size: 30px;
            line-height: 1.2;
        }

        .user-card.green strong { color: #16a34a; }
        .user-card.red strong   { color: #dc2626; }
        .user-card.amber strong { color: #d97706; }

        .user-card span {
            color: #64748b;
            font-size: 13px;
        }

        .download-link {
            padding: 9px 16px;
            border: 1.5px solid #c7d2fe;
            border-radius: 8px;
            background: #ffffff;
            color: #4f46e5;
            font-weight: 600;
            text-decoration: none;
        }

        .download-link:hover {
            background: #eef2ff;
        }

        .shown-line {
            margin: 0 0 12px;
            color: #64748b;
        }
    </style>
</head>
<body>

<?php require __DIR__ . "/includes/page_bg.php"; ?>
<?php require __DIR__ . "/includes/navbar.php"; ?>

<div class="admin-shell">
    <?php require __DIR__ . "/includes/admin_sidebar.php"; ?>

    <main class="admin-content">

    <h1>User Management</h1>
    <p class="admin-subtitle">
        Everyone who has an account. Click a name to see all the details.
    </p>

    <section class="user-cards">
        <?php foreach ([
            ["Total users",     (int) $userNumbers["total"],    ""],
            ["Active",          (int) $userNumbers["active"],   "green"],
            ["Blocked",         (int) $userNumbers["blocked"],  "red"],
            ["Admins",          (int) $userNumbers["admins"],   ""],
            ["Joined this week", (int) $userNumbers["new_week"], "amber"],
        ] as [$label, $value, $color]): ?>
            <div class="ui-card user-card <?= $color ?>">
                <strong data-count="<?= $value ?>"><?= $value ?></strong>
                <span><?= htmlspecialchars($label) ?></span>
            </div>
        <?php endforeach; ?>
    </section>


    <?php if ($message !== ""): ?>
        <div class="flash"><?= htmlspecialchars($message) ?></div>
    <?php endif; ?>

    <div class="toolbar">
        <nav class="filter-tabs">
            <?php foreach (["all" => "All", "active" => "Active", "blocked" => "Blocked"] as $key => $label): ?>
                <a
                    href="admin_users.php?status=<?= $key ?>&q=<?= urlencode($search) ?>"
                    class="<?= $filter === $key ? "active" : "" ?>"
                ><?= $label ?></a>
            <?php endforeach; ?>
        </nav>

        <form method="GET" action="admin_users.php" class="search-form">
            <input type="hidden" name="status" value="<?= htmlspecialchars($filter) ?>">
            <input
                type="search"
                name="q"
                placeholder="Search name or email..."
                maxlength="100"
                value="<?= htmlspecialchars($search) ?>"
            >
            <button type="submit">Search</button>
        </form>

        <a
            href="admin_users.php?export=csv&status=<?= urlencode($filter) ?>&q=<?= urlencode($search) ?>"
            class="download-link"
        >Download list (CSV)</a>
    </div>

    <p class="shown-line">
        Showing <strong><?= $users->num_rows ?></strong>
        of <strong><?= (int) $userNumbers["total"] ?></strong> users
        <?= ($filter !== "all" || $search !== "") ? "(filtered)" : "" ?>
    </p>

    <?php if ($users->num_rows > 0): ?>

        <div class="table-wrap">
            <table class="users-table">
                <thead>
                    <tr>
                        <th>Name</th>
                        <th>Email</th>
                        <th>Role</th>
                        <th>Status</th>
                        <th>Stories</th>
                        <th>Comments</th>
                        <th>Joined</th>
                        <th>Action</th>
                    </tr>
                </thead>
                <tbody>

                <?php while ($user = $users->fetch_assoc()): ?>
                    <tr>
                        <td>
                            <?php
                                $pFile = $user["profile_picture"] ?? "";
                                $pUrl = preg_match('/^[a-f0-9]{32}\.(jpg|png|webp)$/', $pFile)
                                    ? "uploads/avatars/" . $pFile
                                    : null;
                            ?>
                            <a
                                href="admin_user.php?id=<?= (int) $user["user_id"] ?>"
                                style="display: flex; align-items: center; gap: 10px; color: inherit; font-weight: 600;"
                            >
                                <?php if ($pUrl): ?>
                                    <img
                                        src="<?= htmlspecialchars($pUrl) ?>"
                                        alt=""
                                        style="width: 34px; height: 34px; border-radius: 50%; object-fit: cover;"
                                    >
                                <?php else: ?>
                                    <span style="display: flex; align-items: center; justify-content: center; width: 34px; height: 34px; border-radius: 50%; background: #eef2ff; color: #4f46e5; font-weight: 800;">
                                        <?= htmlspecialchars(mb_strtoupper(mb_substr($user["name"], 0, 1))) ?>
                                    </span>
                                <?php endif; ?>
                                <?= htmlspecialchars($user["name"]) ?>
                            </a>
                        </td>
                        <td><?= htmlspecialchars($user["email"]) ?></td>
                        <td>
                            <span class="badge <?= $user["role"] === "admin" ? "admin" : "" ?>">
                                <?= htmlspecialchars(ucfirst($user["role"])) ?>
                            </span>
                        </td>
                        <td>
                            <span class="badge <?= $user["status"] === "blocked" ? "blocked" : "" ?>">
                                <?= htmlspecialchars(ucfirst($user["status"])) ?>
                            </span>
                        </td>
                        <td><?= (int) $user["regret_count"] ?></td>
                        <td><?= (int) $user["comment_count"] ?></td>
                        <td>
                            <?= htmlspecialchars(date(
                                "d M Y",
                                strtotime($user["created_at"])
                            )) ?>
                        </td>
                        <td>
                            <a
                                href="admin_user.php?id=<?= (int) $user["user_id"] ?>"
                                style="display: inline-block; margin-bottom: 8px; padding: 7px 14px; border: 1.5px solid #c7d2fe; border-radius: 6px; background: #ffffff; color: #4f46e5; font-weight: 600; text-decoration: none;"
                            >Details</a><br>
                            <?php if ((int) $user["user_id"] === $adminId): ?>
                                <span class="muted">Protected (you)</span>
                            <?php elseif ($user["role"] === "admin"): ?>
                                <form
                                    method="POST"
                                    onsubmit="return confirm('Remove admin rights from this person?');"
                                >
                                    <?= csrf_field() ?>
                                    <input
                                        type="hidden"
                                        name="user_id"
                                        value="<?= (int) $user["user_id"] ?>"
                                    >
                                    <input type="hidden" name="action" value="remove_admin">
                                    <button type="submit" style="background: #475569;">Remove admin</button>
                                </form>
                            <?php else: ?>
                                <div style="display: flex; flex-wrap: wrap; gap: 8px;">
                                <form
                                    method="POST"
                                    <?php if ($user["status"] === "active"): ?>
                                        onsubmit="return confirm('Block this user? They will be logged out and cannot log in.');"
                                    <?php endif; ?>
                                >
                                    <?= csrf_field() ?>
                                    <input
                                        type="hidden"
                                        name="user_id"
                                        value="<?= (int) $user["user_id"] ?>"
                                    >
                                    <?php if ($user["status"] === "active"): ?>
                                        <input type="hidden" name="action" value="block">
                                        <button type="submit">Block</button>
                                    <?php else: ?>
                                        <input type="hidden" name="action" value="unblock">
                                        <button type="submit" class="unblock">Unblock</button>
                                    <?php endif; ?>
                                </form>

                                <form
                                    method="POST"
                                    onsubmit="return confirm('Delete this user permanently? All their stories, comments and votes will be deleted too. This cannot be undone.');"
                                >
                                    <?= csrf_field() ?>
                                    <input
                                        type="hidden"
                                        name="user_id"
                                        value="<?= (int) $user["user_id"] ?>"
                                    >
                                    <input type="hidden" name="action" value="delete">
                                    <button type="submit" style="background: #7f1d1d;">Delete</button>
                                </form>

                                <?php if ($user["status"] === "active"): ?>
                                    <form
                                        method="POST"
                                        onsubmit="return confirm('Make this user an admin? They will be able to manage everything.');"
                                    >
                                        <?= csrf_field() ?>
                                        <input
                                            type="hidden"
                                            name="user_id"
                                            value="<?= (int) $user["user_id"] ?>"
                                        >
                                        <input type="hidden" name="action" value="make_admin">
                                        <button type="submit" style="background: #4f46e5;">Make admin</button>
                                    </form>
                                <?php endif; ?>
                                </div>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endwhile; ?>

                </tbody>
            </table>
        </div>

    <?php else: ?>

        <p>No users found.</p>

    <?php endif; ?>

</main>
</div>

<footer class="footer">
    <p>Learn from mistakes. Grow from experiences.</p>
    <p>&copy; 2026 Regret Exchange</p>
</footer>

<script src="js/ui.js"></script>
</body>
</html>
<?php
$stmt->close();
$conn->close();
?>