<?php
require_once __DIR__ . "/includes/session.php";
start_secure_session();

require_once __DIR__ . "/includes/database.php";
require_once __DIR__ . "/includes/csrf.php";
require_once __DIR__ . "/includes/admin_guard.php";
require_once __DIR__ . "/includes/feed_lib.php";
require_once __DIR__ . "/includes/notify.php";
require_once __DIR__ . "/includes/audit.php";
require_once __DIR__ . "/includes/helpers.php";

$tab    = ($_GET["tab"] ?? "posts") === "comments" ? "comments" : "posts";
$filter = $_GET["status"] ?? "all";
if (!in_array($filter, ["all", "visible", "hidden"], true)) {
    $filter = "all";
}

$messages = [
    "visible" => "Item is now visible.",
    "hidden"  => "Item has been hidden.",
    "deleted" => "Item deleted permanently.",
    "error"   => "Could not update this item. Please try again.",
];

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $action = $_POST["action"] ?? "";
    $kind   = $_POST["kind"] ?? "post";
    $itemId = filter_input(INPUT_POST, "item_id", FILTER_VALIDATE_INT);
    $result = "error";

    if (csrf_valid() && $itemId && $itemId > 0) {
        try {
            if ($kind === "post") {
                if ($action === "hide" || $action === "show") {
                    $newStatus = $action === "hide" ? "hidden" : "visible";
                    $stmt = $conn->prepare("UPDATE feed_posts SET status = ? WHERE post_id = ?");
                    $stmt->bind_param("si", $newStatus, $itemId);
                    if ($stmt->execute()) {
                        $result = $newStatus;
                        audit_log($conn, $adminId, "feed_post_" . $action, "feed_post", $itemId, "Status set to " . $newStatus);
                    }
                    $stmt->close();
                } elseif ($action === "delete") {
                    $stmt = $conn->prepare("SELECT image FROM feed_posts WHERE post_id = ?");
                    $stmt->bind_param("i", $itemId);
                    $stmt->execute();
                    $post = $stmt->get_result()->fetch_assoc();
                    $stmt->close();

                    if ($post) {
                        $conn->begin_transaction();
                        foreach (["feed_likes", "feed_comments", "feed_saves", "feed_posts"] as $table) {
                            $stmt = $conn->prepare("DELETE FROM $table WHERE post_id = ?");
                            $stmt->bind_param("i", $itemId);
                            $stmt->execute();
                            $stmt->close();
                        }
                        notify_cleanup_for_link($conn, "feed.php?post=" . $itemId);
                        $conn->commit();

                        feed_delete_image($post["image"]);
                        audit_log($conn, $adminId, "feed_post_delete", "feed_post", $itemId, "Deleted feed post");
                        $result = "deleted";
                    }
                }
            } elseif ($kind === "comment") {
                if ($action === "hide" || $action === "show") {
                    $newStatus = $action === "hide" ? "hidden" : "visible";
                    $stmt = $conn->prepare("UPDATE feed_comments SET status = ? WHERE comment_id = ?");
                    $stmt->bind_param("si", $newStatus, $itemId);
                    if ($stmt->execute()) {
                        $result = $newStatus;
                        audit_log($conn, $adminId, "feed_comment_" . $action, "feed_comment", $itemId, "Status set to " . $newStatus);
                    }
                    $stmt->close();
                } elseif ($action === "delete") {
                    $stmt = $conn->prepare("DELETE FROM feed_comments WHERE comment_id = ?");
                    $stmt->bind_param("i", $itemId);
                    if ($stmt->execute() && $stmt->affected_rows === 1) {
                        $result = "deleted";
                        audit_log($conn, $adminId, "feed_comment_delete", "feed_comment", $itemId, "Deleted feed comment");
                    }
                    $stmt->close();
                }
            }
        } catch (Throwable $e) {
            if ($conn->errno) {
                @$conn->rollback();
            }
            error_log("Admin feed error: " . $e->getMessage());
            $result = "error";
        }
    }

    $conn->close();
    header("Location: admin_feed.php?tab=" . urlencode($tab) . "&status=" . urlencode($filter) . "&msg=" . $result);
    exit;
}

$message = $messages[$_GET["msg"] ?? ""] ?? "";
$messageIsError = ($_GET["msg"] ?? "") === "error";

$perPage = 25;
$pageNum = max(1, (int) (filter_input(INPUT_GET, "page", FILTER_VALIDATE_INT) ?: 1));
$totalRows = 0;
$totalPages = 1;
$rows = null;
$unavailable = false;

try {
    if ($tab === "posts") {
        $whereSql = " FROM feed_posts p JOIN users u ON u.user_id = p.user_id";
        if ($filter !== "all") {
            $whereSql .= " WHERE p.status = ?";
        }
        $cStmt = $conn->prepare("SELECT COUNT(*)" . $whereSql);
        if ($filter !== "all") { $cStmt->bind_param("s", $filter); }
        $cStmt->execute();
        $totalRows = (int) $cStmt->get_result()->fetch_row()[0];
        $cStmt->close();

        $totalPages = max(1, (int) ceil($totalRows / $perPage));
        $pageNum = min($pageNum, $totalPages);
        $offset = ($pageNum - 1) * $perPage;

        $sql = "SELECT p.post_id, p.caption, p.image, p.status, p.created_at, u.name AS author_name"
             . $whereSql . " ORDER BY p.created_at DESC LIMIT ? OFFSET ?";
        $stmt = $conn->prepare($sql);
        if ($filter !== "all") {
            $stmt->bind_param("sii", $filter, $perPage, $offset);
        } else {
            $stmt->bind_param("ii", $perPage, $offset);
        }
    } else {
        $whereSql = " FROM feed_comments c JOIN users u ON u.user_id = c.user_id JOIN feed_posts p ON p.post_id = c.post_id";
        if ($filter !== "all") {
            $whereSql .= " WHERE c.status = ?";
        }
        $cStmt = $conn->prepare("SELECT COUNT(*)" . $whereSql);
        if ($filter !== "all") { $cStmt->bind_param("s", $filter); }
        $cStmt->execute();
        $totalRows = (int) $cStmt->get_result()->fetch_row()[0];
        $cStmt->close();

        $totalPages = max(1, (int) ceil($totalRows / $perPage));
        $pageNum = min($pageNum, $totalPages);
        $offset = ($pageNum - 1) * $perPage;

        $sql = "SELECT c.comment_id, c.post_id, c.comment_text, c.status, c.created_at, u.name AS author_name"
             . $whereSql . " ORDER BY c.created_at DESC LIMIT ? OFFSET ?";
        $stmt = $conn->prepare($sql);
        if ($filter !== "all") {
            $stmt->bind_param("sii", $filter, $perPage, $offset);
        } else {
            $stmt->bind_param("ii", $perPage, $offset);
        }
    }

    $stmt->execute();
    $rows = $stmt->get_result();
} catch (Throwable $e) {
    $unavailable = true;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Feed Moderation | Regret Exchange</title>
    <?php require __DIR__ . "/includes/social_meta.php"; ?>
    <link rel="stylesheet" href="css/style.css">
</head>
<body>

<?php require __DIR__ . "/includes/page_bg.php"; ?>
<?php require __DIR__ . "/includes/navbar.php"; ?>

<div class="admin-shell">
    <?php require __DIR__ . "/includes/admin_sidebar.php"; ?>

    <main class="admin-content">
        <h1>Feed Moderation</h1>
        <p class="admin-subtitle">Hide, restore or delete community feed posts and comments.</p>

        <?php if ($message !== ""): ?>
            <div class="admin-flash <?= $messageIsError ? "error" : "" ?>">
                <?= htmlspecialchars($message) ?>
            </div>
        <?php endif; ?>

        <div class="admin-toolbar">
            <nav class="admin-tabs">
                <a href="admin_feed.php?tab=posts&status=<?= urlencode($filter) ?>" class="<?= $tab === "posts" ? "active" : "" ?>">Posts</a>
                <a href="admin_feed.php?tab=comments&status=<?= urlencode($filter) ?>" class="<?= $tab === "comments" ? "active" : "" ?>">Comments</a>
            </nav>
            <nav class="admin-tabs" style="margin-left:auto;">
                <?php foreach (["all" => "All", "visible" => "Visible", "hidden" => "Hidden"] as $k => $lbl): ?>
                    <a href="admin_feed.php?tab=<?= urlencode($tab) ?>&status=<?= $k ?>" class="<?= $filter === $k ? "active" : "" ?>"><?= $lbl ?></a>
                <?php endforeach; ?>
            </nav>
        </div>

        <?php if ($unavailable): ?>
            <div class="admin-empty">Feed tables are not available yet. Import <strong>database_schema.sql</strong> first.</div>
        <?php elseif ($rows && $rows->num_rows > 0): ?>
            <div class="admin-table-wrap">
                <table class="admin-table">
                    <thead>
                        <tr>
                            <th><?= $tab === "posts" ? "Post" : "Comment" ?></th>
                            <th>Author</th>
                            <th>Status</th>
                            <th>Date</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php while ($r = $rows->fetch_assoc()): ?>
                        <?php
                            $id = (int) ($tab === "posts" ? $r["post_id"] : $r["comment_id"]);
                            $text = (string) ($tab === "posts" ? ($r["caption"] ?? "") : $r["comment_text"]);
                            $isVisible = $r["status"] === "visible";
                        ?>
                        <tr>
                            <td class="reason">
                                <a href="feed.php?post=<?= (int) $r["post_id"] ?>">
                                    <?= htmlspecialchars(mb_strimwidth($text, 0, 140, "...")) ?: "(photo/empty post)" ?>
                                </a>
                            </td>
                            <td><?= htmlspecialchars($r["author_name"]) ?></td>
                            <td>
                                <span class="ui-tag <?= $isVisible ? "green" : "red" ?>">
                                    <?= htmlspecialchars(ucfirst($r["status"])) ?>
                                </span>
                            </td>
                            <td><?= htmlspecialchars(date("d M Y", strtotime($r["created_at"]))) ?></td>
                            <td>
                                <div class="row-actions">
                                    <form method="POST">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="kind" value="<?= $tab === "posts" ? "post" : "comment" ?>">
                                        <input type="hidden" name="item_id" value="<?= $id ?>">
                                        <input type="hidden" name="action" value="<?= $isVisible ? "hide" : "show" ?>">
                                        <button type="submit" class="ui-btn small <?= $isVisible ? "outline" : "primary" ?>">
                                            <?= $isVisible ? "Hide" : "Show" ?>
                                        </button>
                                    </form>
                                    <form method="POST" onsubmit="return confirm('Delete permanently? This cannot be undone.');">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="kind" value="<?= $tab === "posts" ? "post" : "comment" ?>">
                                        <input type="hidden" name="item_id" value="<?= $id ?>">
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
                        <a href="<?= htmlspecialchars(page_url("admin_feed.php", ["tab" => $tab, "status" => $filter], $pageNum - 1)) ?>">&larr; Prev</a>
                    <?php endif; ?>
                    <?php for ($p = max(1, $pageNum - 2); $p <= min($totalPages, $pageNum + 2); $p++): ?>
                        <a class="<?= $p === $pageNum ? "active" : "" ?>" href="<?= htmlspecialchars(page_url("admin_feed.php", ["tab" => $tab, "status" => $filter], $p)) ?>"><?= $p ?></a>
                    <?php endfor; ?>
                    <?php if ($pageNum < $totalPages): ?>
                        <a href="<?= htmlspecialchars(page_url("admin_feed.php", ["tab" => $tab, "status" => $filter], $pageNum + 1)) ?>">Next &rarr;</a>
                    <?php endif; ?>
                </nav>
            <?php endif; ?>
        <?php else: ?>
            <div class="admin-empty">No items found.</div>
        <?php endif; ?>
    </main>
</div>

<script src="js/ui.js"></script>
</body>
</html>
<?php
if (isset($stmt)) { $stmt->close(); }
$conn->close();
?>
