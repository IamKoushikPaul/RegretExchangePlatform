<?php
require_once __DIR__ . "/includes/session.php";
start_secure_session();

require_once __DIR__ . "/includes/database.php";
require_once __DIR__ . "/includes/csrf.php";
require_once __DIR__ . "/includes/admin_guard.php";
require_once __DIR__ . "/includes/audit.php";

$error = "";
$success = "";
$text = "";

// Number of people who will receive the announcement
$recipients = (int) $conn->query(
    "SELECT COUNT(*) FROM users WHERE status = 'active' AND role = 'user'"
)->fetch_row()[0];

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $action = $_POST["action"] ?? "send";

    if (!csrf_valid()) {
        $error = "Your session expired. Please try again.";
    } elseif ($action === "delete_group") {
        $delMessage = $_POST["message_text"] ?? "";
        if ($delMessage !== "" && str_starts_with($delMessage, "Announcement: ")) {
            $stmt = $conn->prepare("DELETE FROM notifications WHERE message = ?");
            $stmt->bind_param("s", $delMessage);
            if ($stmt->execute()) {
                $removed = $stmt->affected_rows;
                $success = "Removed announcement from " . $removed . " " . ($removed === 1 ? "inbox" : "inboxes") . ".";
                audit_log($conn, $adminId, "announcement_delete", "notification", null, mb_strimwidth($delMessage, 0, 120, "..."));
            } else {
                $error = "Could not remove the announcement.";
            }
            $stmt->close();
        }
    } else {
        $text = trim($_POST["message"] ?? "");

        if ($text === "") {
            $error = "Please write a message.";
        } elseif (mb_strlen($text) > 200) {
            $error = "The message can have at most 200 characters.";
        } elseif ($recipients === 0) {
            $error = "There are no active users to send this to yet.";
        } else {
            $full = "Announcement: " . $text;

            // One notification for every active user
            $stmt = $conn->prepare("
                INSERT INTO notifications (user_id, message)
                SELECT user_id, ?
                FROM users
                WHERE status = 'active' AND role = 'user'
            ");
            $stmt->bind_param("s", $full);

            if ($stmt->execute()) {
                $sentCount = $stmt->affected_rows;
                $success = "Announcement sent to " . $sentCount . " "
                    . ($sentCount === 1 ? "user" : "users") . ".";
                audit_log($conn, $adminId, "announcement_send", "notification", null, mb_strimwidth($text, 0, 120, "...") . " (" . $sentCount . " users)");
                $text = "";
            } else {
                $error = "Could not send the announcement. Please try again.";
            }

            $stmt->close();
        }
    }
}

// Recent sent announcements grouped by exact message
$history = $conn->query("
    SELECT message, COUNT(*) AS recipient_count, MAX(created_at) AS last_sent
    FROM notifications
    WHERE message LIKE 'Announcement: %'
    GROUP BY message
    ORDER BY last_sent DESC
    LIMIT 20
");
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Announcements | Regret Exchange</title>
    <?php require __DIR__ . "/includes/social_meta.php"; ?>
    <link rel="stylesheet" href="css/style.css">

    <style>
        .announce-card {
            max-width: 640px;
            padding: 26px;
        }

        .announce-card label {
            display: block;
            margin-bottom: 8px;
            font-weight: 600;
        }

        .announce-card textarea {
            display: block;
            width: 100%;
            min-height: 120px;
            padding: 13px 14px;
            border: 1.5px solid #cbd5e1;
            border-radius: 10px;
            box-sizing: border-box;
            font: inherit;
            resize: vertical;
        }

        .announce-card textarea:focus {
            outline: none;
            border-color: #7c3aed;
            box-shadow: 0 0 0 4px rgba(124, 58, 237, 0.15);
        }

        .announce-card .ui-btn {
            margin-top: 14px;
            border: none;
        }

        .who-line {
            margin: 0 0 16px;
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

        <h1>Announcements</h1>
        <p class="admin-subtitle">
            Send a message to every active user. It appears in their
            Notifications.
        </p>

        <?php if ($error !== ""): ?>
            <div class="admin-flash error"><?= htmlspecialchars($error) ?></div>
        <?php endif; ?>

        <?php if ($success !== ""): ?>
            <div class="admin-flash"><?= htmlspecialchars($success) ?></div>
        <?php endif; ?>

        <section class="ui-card announce-card">
            <p class="who-line">
                This will be sent to <strong><?= $recipients ?></strong>
                <?= $recipients === 1 ? "user" : "users" ?>.
            </p>

            <form method="POST" data-validate>
                <?= csrf_field() ?>

                <label for="message">Message</label>
                <textarea
                    id="message"
                    name="message"
                    maxlength="200"
                    data-counter
                    required
                    placeholder="Example: The website will be down for maintenance tonight."
                ><?= htmlspecialchars($text) ?></textarea>

                <button
                    type="submit"
                    class="ui-btn primary"
                    onclick="return confirm('Send this announcement to all users?');"
                >Send to all users</button>
            </form>
        </section>

        <?php if ($history && $history->num_rows > 0): ?>
            <section class="ui-card" style="max-width:640px;margin-top:24px;padding:22px;">
                <h2 style="margin:0 0 12px;font-size:18px;">Recent announcements</h2>
                <ul style="list-style:none;margin:0;padding:0;">
                    <?php while ($row = $history->fetch_assoc()): ?>
                        <li style="display:flex;justify-content:space-between;align-items:flex-start;gap:12px;padding:12px 0;border-top:1px solid #eef2f7;">
                            <div style="min-width:0;">
                                <div style="overflow-wrap:anywhere;font-weight:500;"><?= htmlspecialchars($row["message"]) ?></div>
                                <small style="color:#94a3b8;">
                                    <?= (int) $row["recipient_count"] ?> <?= (int) $row["recipient_count"] === 1 ? "user" : "users" ?>
                                    &middot;
                                    <?= htmlspecialchars(date("d M Y, h:i A", strtotime($row["last_sent"]))) ?>
                                </small>
                            </div>
                            <form method="POST" style="margin:0;flex-shrink:0;" onsubmit="return confirm('Delete this announcement from all users?');">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="delete_group">
                                <input type="hidden" name="message_text" value="<?= htmlspecialchars($row["message"]) ?>">
                                <button type="submit" class="ui-btn danger small">Remove</button>
                            </form>
                        </li>
                    <?php endwhile; ?>
                </ul>
            </section>
        <?php endif; ?>

    </main>
</div>

<script src="js/ui.js"></script>
<script src="js/validation.js"></script>
</body>
</html>
<?php
$conn->close();
?>