<?php
// Opens a notification: marks it as read, then goes to the story or post it is about.
session_start();

require_once __DIR__ . "/includes/database.php";
require_once __DIR__ . "/includes/notify.php";

if (!isset($_SESSION["user_id"])) {
    header("Location: login.php");
    exit;
}

$userId = (int) $_SESSION["user_id"];
$id     = filter_input(INPUT_GET, "id", FILTER_VALIDATE_INT);
$target = "notifications.php";

if ($id) {
    notify_ensure_link_column($conn);

    $stmt = $conn->prepare("SELECT message, link, created_at FROM notifications WHERE notification_id = ? AND user_id = ?");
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

            if ($link !== null) {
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