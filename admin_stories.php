<?php
require_once __DIR__ . "/includes/session.php";
start_secure_session();

require_once __DIR__ . "/includes/database.php";
require_once __DIR__ . "/includes/csrf.php";
require_once __DIR__ . "/includes/admin_guard.php";
require_once __DIR__ . "/includes/notify.php";
require_once __DIR__ . "/includes/audit.php";
require_once __DIR__ . "/includes/helpers.php";

// Delete a story for good (with its comments, votes and reports)
// and tell the author about it
function delete_story_as_admin(mysqli $conn, int $regretId, int $adminId): string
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
        $deleted = $stmt->affected_rows === 1;
        $stmt->close();

        if (!$deleted) {
            throw new RuntimeException("Story was not deleted.");
        }

        notify_cleanup_for_link($conn, "regret.php?id=" . $regretId);

        // Tell the author what happened
        $ownerId = (int) $story["user_id"];
        $note = 'Your story "' . mb_strimwidth($story["title"], 0, 80, "...")
            . '" was removed by an administrator.';
        notify_user($conn, $ownerId, $note, "my_regrets.php");

        $conn->commit();
        audit_log($conn, $adminId, "story_delete", "regret", $regretId, mb_strimwidth($story["title"], 0, 100, "..."));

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
            $result = delete_story_as_admin($conn, $regretId, $adminId);
        }
    } elseif (
        csrf_valid() &&
        $regretId && $regretId > 0 &&
        in_array($status, ["published", "hidden"], true)
    ) {
        $infoStmt = $conn->prepare("SELECT user_id, title, status FROM regrets WHERE regret_id = ?");
        $infoStmt->bind_param("i", $regretId);
        $infoStmt->execute();
        $storyRow = $infoStmt->get_result()->fetch_assoc();
        $infoStmt->close();

        if ($storyRow) {
            $stmt = $conn->prepare("UPDATE regrets SET status = ? WHERE regret_id = ?");
            $stmt->bind_param("si", $status, $regretId);

            if ($stmt->execute()) {
                $result = $status;
                audit_log($conn, $adminId, "story_" . $status, "regret", $regretId, mb_strimwidth($storyRow["title"], 0, 100, "..."));

                // Notify author when hiding a previously published story
                if ($status === "hidden" && $storyRow["status"] !== "hidden") {
                    notify_user(
                        $conn,
                        (int) $storyRow["user_id"],
                        'Your story "' . mb_strimwidth($storyRow["title"], 0, 80, "...") . '" was hidden by an administrator.',
                        "my_regrets.php"
                    );
                }
            }

            $stmt->close();
        }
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

// ---------- Get stories (with pagination) ----------
$whereSql = " FROM regrets r
              JOIN users u ON r.user_id = u.user_id
              JOIN categories c ON r.category_id = c.category_id
              WHERE 1 = 1";

$types = "";
$params = [];

if ($filter !== "all") {
    $whereSql .= " AND r.status = ?";
    $types .= "s";
    $params[] = $filter;
}

if ($search !== "") {
    $like = "%" . addcslashes($search, "%_\\") . "%";
    $whereSql .= " AND (r.title LIKE ? OR u.name LIKE ?)";
    $types .= "ss";
    array_push($params, $like, $like);
}

$perPage = 25;
$pageNum = max(1, (int) (filter_input(INPUT_GET, "page", FILTER_VALIDATE_INT) ?: 1));

$countStmt = $conn->prepare("SELECT COUNT(*)" . $whereSql);
if ($params) {
    $countStmt->bind_param($types, ...$params);
}
$countStmt->execute();
$totalRows = (int) $countStmt->get_result()->fetch_row()[0];
$countStmt->close();

$totalPages = max(1, (int) ceil($totalRows / $perPage));
if ($pageNum > $totalPages) {
    $pageNum = $totalPages;
}
$offset = ($pageNum - 1) * $perPage;

$sql = "SELECT
            r.regret_id,
            r.title,
            r.status,
            r.created_at,
            u.name AS author_name,
            c.category_name"
     . $whereSql
     . " ORDER BY r.created_at DESC LIMIT ? OFFSET ?";

$pageTypes = $types . "ii";
$pageParams = array_merge($params, [$perPage, $offset]);

$stmt = $conn->prepare($sql);
$stmt->bind_param($pageTypes, ...$pageParams);
$stmt->execute();
$stories = $stmt->get_result();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Stories | Regret Exchange</title>
    <?php require __DIR__ . "/includes/social_meta.php"; ?>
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

            <?php if ($totalPages > 1): ?>
                <nav class="admin-tabs" style="justify-content:center;margin-top:20px;" aria-label="Pagination">
                    <?php if ($pageNum > 1): ?>
                        <a href="<?= htmlspecialchars(page_url("admin_stories.php", ["status" => $filter, "q" => $search], $pageNum - 1)) ?>">&larr; Prev</a>
                    <?php endif; ?>
                    <?php for ($p = max(1, $pageNum - 2); $p <= min($totalPages, $pageNum + 2); $p++): ?>
                        <a class="<?= $p === $pageNum ? "active" : "" ?>" href="<?= htmlspecialchars(page_url("admin_stories.php", ["status" => $filter, "q" => $search], $p)) ?>"><?= $p ?></a>
                    <?php endfor; ?>
                    <?php if ($pageNum < $totalPages): ?>
                        <a href="<?= htmlspecialchars(page_url("admin_stories.php", ["status" => $filter, "q" => $search], $pageNum + 1)) ?>">Next &rarr;</a>
                    <?php endif; ?>
                </nav>
            <?php endif; ?>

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