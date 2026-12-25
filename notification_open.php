<?php
// Opens a notification: marks it as read, then goes to the story or post it is about.
require_once __DIR__ . "/includes/session.php";
start_secure_session();

require_once __DIR__ . "/includes/database.php";
require_once __DIR__ . "/includes/notify.php";
require_once __DIR__ . "/includes/helpers.php";

if (!isset($_SESSION["user_id"])) {
    header("Location: login.php");
    exit;
}

$userId = (int) $_SESSION["user_id"];
$id     = filter_input(INPUT_GET, "id", FILTER_VALIDATE_INT);
$target = "notifications.php";

if ($id) {
    $hasLinkCol = db_has_column($conn, "notifications", "link");
    $linkSelect = $hasLinkCol ? "link," : "NULL AS link,";

    $stmt = $conn->prepare("SELECT message, {$linkSelect} created_at FROM notifications WHERE notification_id = ? AND user_id = ?");
    $stmt->bind_param("ii", $id, $userId);
    $stmt->execute();
    $note = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if ($note) {
        $stmt = $conn->prepare("UPDATE notifications SET is_read = 1 WHERE notification_id = ? AND user_id = ?");
        $stmt->bind_param("ii", $id, $userId);
        $stmt->execute();
        $stmt->close();

        $link = notify_safe_link($note["link"]);

        // An old notification (no link saved): find the exact story, post or comment now
        if ($link === null) {
            $link = notify_safe_link(
                notify_guess_link($conn, $userId, $note["message"], $note["created_at"])
            );

            if ($link !== null && $hasLinkCol) {
                $stmt = $conn->prepare("UPDATE notifications SET link = ? WHERE notification_id = ? AND user_id = ?");
                $stmt->bind_param("sii", $link, $id, $userId);
                $stmt->execute();
                $stmt->close();
            }
        }

        if ($link !== null) {
            $target = $link;
        }
    }
}

$conn->close();
header("Location: " . $target);
exit;
