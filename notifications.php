<?php
require_once __DIR__ . "/includes/session.php";
start_secure_session();

require_once __DIR__ . "/includes/database.php";
require_once __DIR__ . "/includes/csrf.php";
require_once __DIR__ . "/includes/notify.php";
require_once __DIR__ . "/includes/helpers.php";

if (!isset($_SESSION["user_id"])) {
    header("Location: login.php");
    exit;
}

$userId = (int) $_SESSION["user_id"];

// Which list to show: all or unread
$filter = ($_GET["filter"] ?? "all") === "unread" ? "unread" : "all";

$messages = [
    "read"     => "Marked as read.",
    "read_all" => "All notifications marked as read.",
    "deleted"  => "Notification deleted.",
    "error"    => "Something went wrong. Please try again.",
];

// ---------- Actions: mark as read, mark all as read, delete ----------
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $action = $_POST["action"] ?? "";
    $notificationId = filter_input(INPUT_POST, "notification_id", FILTER_VALIDATE_INT);
    $result = "error";

    if (csrf_valid()) {
        if ($action === "read" && $notificationId) {
            $stmt = $conn->prepare("
                UPDATE notifications
                SET is_read = 1
                WHERE notification_id = ? AND user_id = ?
            ");
            $stmt->bind_param("ii", $notificationId, $userId);
            $stmt->execute();
            $stmt->close();
            $result = "read";
        } elseif ($action === "read_all") {
            $stmt = $conn->prepare("
                UPDATE notifications SET is_read = 1
                WHERE user_id = ? AND is_read = 0
            ");
            $stmt->bind_param("i", $userId);
            $stmt->execute();
            $stmt->close();
            $result = "read_all";
        } elseif ($action === "delete" && $notificationId) {
            $stmt = $conn->prepare("
                DELETE FROM notifications
                WHERE notification_id = ? AND user_id = ?
            ");
            $stmt->bind_param("ii", $notificationId, $userId);
            $stmt->execute();
            $stmt->close();
            $result = "deleted";
        }
    }

    $conn->close();
    header("Location: notifications.php?filter=" . $filter . "&msg=" . $result);
    exit;
}

$message = $messages[$_GET["msg"] ?? ""] ?? "";
$messageIsError = ($_GET["msg"] ?? "") === "error";

// Totals for the tabs
$stmt = $conn->prepare("
    SELECT COUNT(*) AS total, COALESCE(SUM(is_read = 0), 0) AS unread
    FROM notifications
    WHERE user_id = ?
");
$stmt->bind_param("i", $userId);
$stmt->execute();
$counts = $stmt->get_result()->fetch_assoc();
$stmt->close();

$totalCount = (int) $counts["total"];
$unreadCount = (int) $counts["unread"];

$hasLinkCol = db_has_column($conn, "notifications", "link");
$perPage = 25;
$pageNum = max(1, (int) (filter_input(INPUT_GET, "page", FILTER_VALIDATE_INT) ?: 1));
$filteredTotal = $filter === "unread" ? $unreadCount : $totalCount;
$totalPages = max(1, (int) ceil($filteredTotal / $perPage));
if ($pageNum > $totalPages) {
    $pageNum = $totalPages;
}
$offset = ($pageNum - 1) * $perPage;

// The list (time is measured by the database, so the clock always matches)
$linkSelect = $hasLinkCol ? "link," : "NULL AS link,";
$sql = "SELECT notification_id, message, {$linkSelect} is_read, created_at,
               TIMESTAMPDIFF(SECOND, created_at, NOW()) AS seconds_ago
        FROM notifications
        WHERE user_id = ?";

if ($filter === "unread") {
    $sql .= " AND is_read = 0";
}

$sql .= " ORDER BY created_at DESC LIMIT ? OFFSET ?";

$stmt = $conn->prepare($sql);
$stmt->bind_param("iii", $userId, $perPage, $offset);
$stmt->execute();
$notifications = $stmt->get_result();

// What kind of notification is this? (for the coloured label)
function notification_type(string $message): array
{
    $text = strtolower($message);

    if (str_starts_with($text, "announcement")) {
        return ["Announcement", "purple"];
    }

    if (str_contains($text, "helpful") || str_contains($text, "support")) {
        return ["Support", "purple"];
    }

    if (str_contains($text, "comment")) {
        return ["Comment", "blue"];
    }

    if (
        str_contains($text, "report") ||
        str_contains($text, "hidden") ||
        str_contains($text, "removed")
    ) {
        return ["Notice", "amber"];
    }

    return ["Update", "grey"];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Notifications | Regret Exchange</title>
    <?php require __DIR__ . "/includes/social_meta.php"; ?>
    <link rel="stylesheet" href="css/style.css">

    <style>
        .notify-toolbar {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 14px;
            margin-bottom: 20px;
        }

        .notify-tabs {
            display: flex;
            gap: 10px;
        }

        .notify-tabs a {
            padding: 8px 18px;
            border: 1px solid #dbe2f0;
            border-radius: 999px;
            background: #ffffff;
            color: #334155;
            font-size: 14px;
            font-weight: 600;
            text-decoration: none;
            transition: all 0.2s ease;
        }

        .notify-tabs a:hover {
            border-color: #7c3aed;
            color: #6d28d9;
        }

        .notify-tabs a.active {
            border-color: transparent;
            background: linear-gradient(135deg, #7c3aed, #a855f7);
            color: #ffffff;
            box-shadow: 0 6px 14px rgba(124, 58, 237, 0.3);
        }

        .notify-tabs .count {
            margin-left: 6px;
            padding: 1px 8px;
            border-radius: 20px;
            background: rgba(100, 116, 139, 0.15);
            font-size: 12px;
        }

        .notify-tabs a.active .count {
            background: rgba(255, 255, 255, 0.25);
        }

        .notify-list {
            display: grid;
            gap: 12px;
        }

        .notice {
            position: relative;
            display: flex;
            align-items: flex-start;
            gap: 16px;
            padding: 18px 20px;
            border: 1px solid #e2e8f0;
            border-left: 5px solid #cbd5e1;
            border-radius: 14px;
            background: #ffffff;
            transition: transform 0.2s ease, box-shadow 0.2s ease;
        }

        .notice:hover {
            transform: translateX(4px);
            box-shadow: 0 8px 22px rgba(15, 23, 42, 0.08);
        }

        .notice.unread {
            border-left-color: #7c3aed;
            background: linear-gradient(90deg, #f5f3ff, #ffffff 60%);
        }

        .notice-dot {
            flex-shrink: 0;
            width: 12px;
            height: 12px;
            margin-top: 7px;
            border-radius: 50%;
            background: #cbd5e1;
        }

        .notice.unread .notice-dot {
            background: #7c3aed;
            animation: dotPulse 2s ease-in-out infinite;
        }

        @keyframes dotPulse {
            0%, 100% { box-shadow: 0 0 0 0 rgba(124, 58, 237, 0.5); }
            50%      { box-shadow: 0 0 0 7px rgba(124, 58, 237, 0); }
        }

        .notice-body {
            flex: 1;
            min-width: 0;
        }

        .notice-body p {
            margin: 0 0 6px;
            color: #1e293b;
            overflow-wrap: anywhere;
        }

        .notice.read .notice-body p {
            color: #64748b;
        }

        .notice.unread .notice-body p {
            font-weight: 600;
        }

        .notice-meta {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 10px;
            color: #94a3b8;
            font-size: 13px;
        }

        /* the whole card is the link (like Facebook) */
        .notice.has-link { cursor: pointer; }

        .notice-link {
            color: inherit;
            text-decoration: none;
        }

        .notice-link::after {
            content: "";
            position: absolute;
            inset: 0;
            border-radius: 14px;
        }

        .notice-actions {
            position: relative;
            z-index: 2;
        }

        .notice-open {
            position: relative;
            z-index: 2;
        }

        .notice-link:hover {
            color: #7c3aed;
            text-decoration: underline;
        }

        .notice-open {
            font-weight: 700;
            color: #7c3aed;
            text-decoration: none;
        }

        .notice-open:hover {
            text-decoration: underline;
        }

        html[data-theme="dark"] .notice-link:hover,
        html[data-theme="dark"] .notice-open {
            color: #c4b5fd;
        }

        .ui-tag.purple { background: #f3e8ff; color: #6b21a8; }
        .ui-tag.blue   { background: #dbeafe; color: #1d4ed8; }

        .notice-actions {
            display: flex;
            flex-shrink: 0;
            gap: 8px;
        }

        .notice-actions form {
            margin: 0;
        }

        .empty-box {
            padding: 55px 20px;
            text-align: center;
        }

        .empty-box h2 {
            margin-bottom: 8px;
        }

        .empty-box p {
            margin: 0 0 6px;
            color: #64748b;
        }

        @media (max-width: 650px) {
            .notice {
                flex-direction: column;
            }
        }

        @media (prefers-reduced-motion: reduce) {
            .notice.unread .notice-dot {
                animation: none;
            }
        }
    </style>
</head>
<body>

<?php require __DIR__ . "/includes/page_bg.php"; ?>
<?php require __DIR__ . "/includes/navbar.php"; ?>

<main class="ui-page">

    <section class="page-hero">
        <span class="hero-eyebrow">Stay updated</span>
        <h1>My Notifications</h1>
        <p>
            <?php if ($unreadCount > 0): ?>
                You have <strong><?= $unreadCount ?></strong> unread
                <?= $unreadCount === 1 ? "notification" : "notifications" ?>.
            <?php else: ?>
                You are all caught up. New activity on your stories will show here.
            <?php endif; ?>
        </p>

        <?php if ($unreadCount > 0): ?>
            <div class="page-hero-actions">
                <form method="POST" action="notifications.php?filter=<?= $filter ?>">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="read_all">
                    <button type="submit" class="ui-btn light">Mark all as read</button>
                </form>
            </div>
        <?php endif; ?>
    </section>

    <?php if ($message !== ""): ?>
        <div class="alert <?= $messageIsError ? "alert-error" : "alert-success" ?>">
            <div class="alert-text"><?= htmlspecialchars($message) ?></div>
        </div>
    <?php endif; ?>

    <div class="notify-toolbar ui-in" style="--d: 0.1s;">
        <nav class="notify-tabs">
            <a
                href="notifications.php?filter=all"
                class="<?= $filter === "all" ? "active" : "" ?>"
            >All <span class="count"><?= $totalCount ?></span></a>

            <a
                href="notifications.php?filter=unread"
                class="<?= $filter === "unread" ? "active" : "" ?>"
            >Unread <span class="count"><?= $unreadCount ?></span></a>
        </nav>

        <a href="dashboard.php" class="back-link" style="margin-bottom: 0;">
            <span class="back-arrow" aria-hidden="true"></span>
            <span>Back to Dashboard</span>
        </a>
    </div>

    <?php if ($notifications->num_rows > 0): ?>

        <section class="notify-list">
            <?php $i = 0; ?>
            <?php while ($notification = $notifications->fetch_assoc()): ?>
                <?php
                    $isRead = (int) $notification["is_read"] === 1;
                    [$typeName, $typeColor] = notification_type($notification["message"]);

                    // Where this notification leads (old ones are guessed from the text)
                    $hasLink = notify_is_linkable($notification["link"] ?? null, $notification["message"]);
                    $openUrl = "notification_open.php?id=" . (int) $notification["notification_id"];
                ?>
                <article
                    class="notice <?= $isRead ? "read" : "unread" ?> <?= $hasLink ? "has-link" : "" ?> ui-in"
                    style="--d: <?= min($i, 8) * 0.05 + 0.15 ?>s;"
                >
                    <span class="notice-dot"></span>

                    <div class="notice-body">
                        <p>
                            <?php if ($hasLink): ?>
                                <a class="notice-link" href="<?= $openUrl ?>"><?= htmlspecialchars($notification["message"]) ?></a>
                            <?php else: ?>
                                <?= htmlspecialchars($notification["message"]) ?>
                            <?php endif; ?>
                        </p>

                        <div class="notice-meta">
                            <span class="ui-tag <?= $typeColor ?>"><?= $typeName ?></span>
                            <?php if ($hasLink): ?>
                                <a class="notice-open" href="<?= $openUrl ?>">View <span aria-hidden="true">&rarr;</span></a>
                            <?php endif; ?>
                            <span title="<?= htmlspecialchars(date(
                                "d M Y, h:i A",
                                strtotime($notification["created_at"])
                            )) ?>">
                                <?= time_ago((int) $notification["seconds_ago"]) ?>
                            </span>
                        </div>
                    </div>

                    <div class="notice-actions">
                        <?php if (!$isRead): ?>
                            <form method="POST" action="notifications.php?filter=<?= $filter ?>">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="read">
                                <input
                                    type="hidden"
                                    name="notification_id"
                                    value="<?= (int) $notification["notification_id"] ?>"
                                >
                                <button type="submit" class="ui-btn outline small">
                                    Mark as read
                                </button>
                            </form>
                        <?php endif; ?>

                        <form
                            method="POST"
                            action="notifications.php?filter=<?= $filter ?>"
                            onsubmit="return confirm('Delete this notification?');"
                        >
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="delete">
                            <input
                                type="hidden"
                                name="notification_id"
                                value="<?= (int) $notification["notification_id"] ?>"
                            >
                            <button type="submit" class="ui-btn danger small">Delete</button>
                        </form>
                    </div>
                </article>
                <?php $i++; ?>
            <?php endwhile; ?>
        </section>

        <?php if ($totalPages > 1): ?>
            <nav class="notify-tabs" style="justify-content:center;margin-top:24px;" aria-label="Pagination">
                <?php if ($pageNum > 1): ?>
                    <a href="<?= htmlspecialchars(page_url("notifications.php", ["filter" => $filter], $pageNum - 1)) ?>">&larr; Prev</a>
                <?php endif; ?>
                <?php for ($p = max(1, $pageNum - 2); $p <= min($totalPages, $pageNum + 2); $p++): ?>
                    <a class="<?= $p === $pageNum ? "active" : "" ?>" href="<?= htmlspecialchars(page_url("notifications.php", ["filter" => $filter], $p)) ?>"><?= $p ?></a>
                <?php endfor; ?>
                <?php if ($pageNum < $totalPages): ?>
                    <a href="<?= htmlspecialchars(page_url("notifications.php", ["filter" => $filter], $pageNum + 1)) ?>">Next &rarr;</a>
                <?php endif; ?>
            </nav>
        <?php endif; ?>

    <?php else: ?>

        <section class="ui-card empty-box ui-in" style="--d: 0.15s;">
            <?php if ($filter === "unread"): ?>
                <h2>No unread notifications</h2>
                <p>You have read everything. Nice work!</p>
                <p><a href="notifications.php?filter=all">See all notifications</a></p>
            <?php else: ?>
                <h2>No notifications yet</h2>
                <p>When someone finds your story helpful or comments on it,</p>
                <p>you will see it here.</p>
            <?php endif; ?>
        </section>

    <?php endif; ?>

</main>

<footer class="footer">
    <p>Learn from mistakes. Grow from experiences.</p>
    <p>&copy; <?= date("Y") ?> Regret Exchange</p>
</footer>

<script src="js/ui.js"></script>
</body>
</html>
<?php
$stmt->close();
$conn->close();
?>