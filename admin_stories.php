<?php
session_start();

require_once __DIR__ . "/includes/database.php";
require_once __DIR__ . "/includes/csrf.php";
require_once __DIR__ . "/includes/admin_guard.php";

// Delete a story for good (with its comments, votes and reports)
// and tell the author about it
function delete_story_as_admin(mysqli $conn, int $regretId): string
{
    $stmt = $conn->prepare("SELECT user_id, title FROM regrets WHERE regret_id = ?");
    $stmt->bind_param("i", $regretId);
    $stmt->execute();
    $story = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$story) {
        return "error";
    }

    try {
        $conn->begin_transaction();

        foreach (["comments", "supports", "reports"] as $table) {
            $stmt = $conn->prepare("DELETE FROM $table WHERE regret_id = ?");
            $stmt->bind_param("i", $regretId);
            $stmt->execute();
            $stmt->close();
        }

        $stmt = $conn->prepare("DELETE FROM regrets WHERE regret_id = ?");
        $stmt->bind_param("i", $regretId);
        $stmt->execute();
        $stmt->close();

        // Tell the author what happened
        $ownerId = (int) $story["user_id"];
        $note = 'Your story "' . mb_strimwidth($story["title"], 0, 80, "...")
            . '" was removed by an administrator.';

        $stmt = $conn->prepare("INSERT INTO notifications (user_id, message) VALUES (?, ?)");
        $stmt->bind_param("is", $ownerId, $note);
        $stmt->execute();
        $stmt->close();

        $conn->commit();

        return "deleted";
    } catch (Throwable $e) {
        $conn->rollback();

        return "error";
    }
}

// Which stories to show: all, published or hidden
$filter = $_GET["status"] ?? "all";
if (!in_array($filter, ["all", "published", "hidden"], true)) {
    $filter = "all";
}

$search = mb_substr(trim($_GET["q"] ?? ""), 0, 100);

$messages = [
    "published" => "Story is published and visible to everyone.",
    "hidden"    => "Story is hidden from other users.",
    "deleted"   => "Story deleted permanently.",
    "error"     => "Could not change this story. Please try again.",
];

// ---------- Publish or hide a story ----------
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $regretId = filter_input(INPUT_POST, "regret_id", FILTER_VALIDATE_INT);
    $status = $_POST["status"] ?? "";
    $result = "error";

    $action = $_POST["action"] ?? "status";

    if ($action === "delete") {
        if (csrf_valid() && $regretId && $regretId > 0) {
            $result = delete_story_as_admin($conn, $regretId);
        }
    } elseif (
        csrf_valid() &&
        $regretId && $regretId > 0 &&
        in_array($status, ["published", "hidden"], true)
    ) {
        $stmt = $conn->prepare("UPDATE regrets SET status = ? WHERE regret_id = ?");
        $stmt->bind_param("si", $status, $regretId);

        if ($stmt->execute()) {
            $result = $status;
        }

        $stmt->close();
    }

    $conn->close();
    header(
        "Location: admin_stories.php?status=" . urlencode($filter)
        . "&q=" . urlencode($search) . "&msg=" . $result
    );
    exit;
}

$message = $messages[$_GET["msg"] ?? ""] ?? "";
$messageIsError = ($_GET["msg"] ?? "") === "error";

// ---------- Get stories ----------
$sql = "SELECT
            r.regret_id,
            r.title,
            r.status,
            r.created_at,
            u.name AS author_name,
            c.category_name
        FROM regrets r
        JOIN users u ON r.user_id = u.user_id
        JOIN categories c ON r.category_id = c.category_id
        WHERE 1 = 1";

$types = "";
$params = [];

if ($filter !== "all") {
    $sql .= " AND r.status = ?";
    $types .= "s";
    $params[] = $filter;
}

if ($search !== "") {
    $like = "%" . addcslashes($search, "%_\\") . "%";
    $sql .= " AND (r.title LIKE ? OR u.name LIKE ?)";
    $types .= "ss";
    array_push($params, $like, $like);
}

$sql .= " ORDER BY r.created_at DESC LIMIT 200";

$stmt = $conn->prepare($sql);

if ($params) {
    $stmt->bind_param($types, ...$params);
}

$stmt->execute();
$stories = $stmt->get_result();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Stories | Regret Exchange</title>
    <link rel="stylesheet" href="css/style.css">
</head>
<body>

<?php require __DIR__ . "/includes/page_bg.php"; ?>
<?php require __DIR__ . "/includes/navbar.php"; ?>

<div class="admin-shell">
    <?php require __DIR__ . "/includes/admin_sidebar.php"; ?>

    <main class="admin-content">

        <h1>Story Management</h1>
        <p class="admin-subtitle">Publish or hide stories shared by users.</p>

        <?php if ($message !== ""): ?>
            <div class="admin-flash <?= $messageIsError ? "error" : "" ?>">
                <?= htmlspecialchars($message) ?>
            </div>
        <?php endif; ?>

        <div class="admin-toolbar">
            <nav class="admin-tabs">
                <?php foreach (["all" => "All", "published" => "Published", "hidden" => "Hidden"] as $key => $label): ?>
                    <a
                        href="admin_stories.php?status=<?= $key ?>&q=<?= urlencode($search) ?>"
                        class="<?= $filter === $key ? "active" : "" ?>"
                    ><?= $label ?></a>
                <?php endforeach; ?>
            </nav>

            <form method="GET" action="admin_stories.php" class="admin-search">
                <input type="hidden" name="status" value="<?= htmlspecialchars($filter) ?>">
                <input
                    type="search"
                    name="q"
                    placeholder="Search title or author..."
                    maxlength="100"
                    value="<?= htmlspecialchars($search) ?>"
                >
                <button type="submit">Search</button>
            </form>
        </div>

        <?php if ($stories->num_rows > 0): ?>

            <div class="admin-table-wrap">
                <table class="admin-table">
                    <thead>
                        <tr>
                            <th>Story</th>
                            <th>Author</th>
                            <th>Category</th>
                            <th>Status</th>
                            <th>Created</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>

                    <?php while ($story = $stories->fetch_assoc()): ?>
                        <?php $isPublished = $story["status"] === "published"; ?>
                        <tr>
                            <td>
                                <a href="regret.php?id=<?= (int) $story["regret_id"] ?>">
                                    <?= htmlspecialchars($story["title"]) ?>
                                </a>
                            </td>
                            <td><?= htmlspecialchars($story["author_name"]) ?></td>
                            <td><?= htmlspecialchars($story["category_name"]) ?></td>
                            <td>
                                <span class="ui-tag <?= $isPublished ? "green" : "red" ?>">
                                    <?= htmlspecialchars(ucfirst($story["status"])) ?>
                                </span>
                            </td>
                            <td>
                                <?= htmlspecialchars(date(
                                    "d M Y",
                                    strtotime($story["created_at"])
                                )) ?>
                            </td>
                            <td>
                                <div class="row-actions">
                                    <a
                                        href="regret.php?id=<?= (int) $story["regret_id"] ?>"
                                        class="ui-btn outline small"
                                    >View</a>

                                    <form method="POST">
                                        <?= csrf_field() ?>
                                        <input
                                            type="hidden"
                                            name="regret_id"
                                            value="<?= (int) $story["regret_id"] ?>"
                                        >
                                        <input
                                            type="hidden"
                                            name="status"
                                            value="<?= $isPublished ? "hidden" : "published" ?>"
                                        >
                                        <button
                                            type="submit"
                                            class="ui-btn small <?= $isPublished ? "danger" : "primary" ?>"
                                        >
                                            <?= $isPublished ? "Hide" : "Publish" ?>
                                        </button>
                                    </form>

                                    <form
                                        method="POST"
                                        onsubmit="return confirm('Delete this story permanently? Its comments, helpful votes and reports will also be deleted. This cannot be undone.');"
                                    >
                                        <?= csrf_field() ?>
                                        <input
                                            type="hidden"
                                            name="regret_id"
                                            value="<?= (int) $story["regret_id"] ?>"
                                        >
                                        <input type="hidden" name="action" value="delete">
                                        <button type="submit" class="ui-btn small danger">Delete</button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    <?php endwhile; ?>

                    </tbody>
                </table>
            </div>

        <?php else: ?>

            <div class="admin-empty">No stories found.</div>

        <?php endif; ?>

    </main>
</div>

<script src="js/ui.js"></script>
</body>
</html>
<?php
$stmt->close();
$conn->close();
?>