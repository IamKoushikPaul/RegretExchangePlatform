<?php
require_once __DIR__ . "/includes/session.php";
start_secure_session();

require_once __DIR__ . "/includes/database.php";
require_once __DIR__ . "/includes/csrf.php";
require_once __DIR__ . "/includes/notify.php";
require_once __DIR__ . "/includes/send_mail.php";

if (!isset($_SESSION["user_id"])) {
    header("Location: login.php");
    exit;
}

$userId = (int) $_SESSION["user_id"];

// Is this file name one that this site created? (never trust a name blindly)
function safe_image_name(?string $file): bool
{
    return (bool) ($file && preg_match('/^[a-f0-9]{32}\.(jpg|png|webp)$/', $file));
}

// Delete the account and everything that belongs to it.
// Returns the picture files to remove from the disk, or null if it failed.
function delete_own_account(mysqli $conn, int $userId, ?string $avatar): ?array
{
    $files = [];

    try {
        $conn->begin_transaction();

        // Pictures and notification cleanup for this user's feed posts
        $stmt = $conn->prepare("SELECT post_id, image FROM feed_posts WHERE user_id = ?");
        $stmt->bind_param("i", $userId);
        $stmt->execute();
        $res = $stmt->get_result();

        while ($row = $res->fetch_assoc()) {
            notify_cleanup_for_link($conn, "feed.php?post=" . (int) $row["post_id"]);
            if (safe_image_name($row["image"])) {
                $files[] = __DIR__ . "/uploads/feed/" . $row["image"];
            }
        }

        $stmt->close();

        // Notification cleanup for this user's regret stories
        $stmt = $conn->prepare("SELECT regret_id FROM regrets WHERE user_id = ?");
        $stmt->bind_param("i", $userId);
        $stmt->execute();
        $rRes = $stmt->get_result();
        while ($row = $rRes->fetch_assoc()) {
            notify_cleanup_for_link($conn, "regret.php?id=" . (int) $row["regret_id"]);
        }
        $stmt->close();

        // Likes, comments and saves that other people left on this user's feed posts
        foreach (["feed_likes", "feed_comments", "feed_saves"] as $table) {
            $stmt = $conn->prepare("
                DELETE FROM $table
                WHERE post_id IN (SELECT post_id FROM feed_posts WHERE user_id = ?)
            ");
            $stmt->bind_param("i", $userId);
            $stmt->execute();
            $stmt->close();
        }

        // What this user did on the feed
        foreach (["feed_likes", "feed_comments", "feed_saves", "feed_posts"] as $table) {
            $stmt = $conn->prepare("DELETE FROM $table WHERE user_id = ?");
            $stmt->bind_param("i", $userId);
            $stmt->execute();
            $stmt->close();
        }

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

        // What this user did on other stories, and their alerts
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

        // Only normal users can delete themselves, never an admin
        $stmt = $conn->prepare("DELETE FROM users WHERE user_id = ? AND role = 'user'");
        $stmt->bind_param("i", $userId);
        $stmt->execute();
        $deleted = $stmt->affected_rows === 1;
        $stmt->close();

        if (!$deleted) {
            throw new RuntimeException("Account was not deleted.");
        }

        $conn->commit();
    } catch (Throwable $e) {
        $conn->rollback();
        error_log("Delete account error: " . $e->getMessage());

        return null;
    }

    if (safe_image_name($avatar)) {
        $files[] = __DIR__ . "/uploads/avatars/" . $avatar;
    }

    return $files;
}

// ---------- Load the current user ----------
$stmt = $conn->prepare("
    SELECT name, email, role, profile_picture, password
    FROM users
    WHERE user_id = ?
");
$stmt->bind_param("i", $userId);
$stmt->execute();
$user = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$user) {
    $conn->close();
    destroy_session_and_cookie();
    header("Location: login.php");
    exit;
}

$isAdmin = $user["role"] !== "user";
$error = "";
$deleted = false;

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $currentPassword = $_POST["current_password"] ?? "";

    if (!csrf_valid()) {
        $error = "Your session expired. Please try again.";
    } elseif ($isAdmin) {
        $error = "Admin accounts cannot be deleted here.";
    } elseif ($currentPassword === "" || !password_verify($currentPassword, $user["password"])) {
        $error = "Please enter your correct current password to confirm account deletion.";
    } elseif (trim($_POST["confirm_text"] ?? "") !== "DELETE") {
        $error = "Please type DELETE in capital letters to confirm.";
    } elseif (!isset($_POST["understand"])) {
        $error = "Please tick the box to confirm that you understand.";
    } else {
        $files = delete_own_account($conn, $userId, $user["profile_picture"]);

        if ($files === null) {
            $error = "Could not delete your account. Please try again.";
        } else {
            foreach ($files as $file) {
                @unlink($file);
            }

            // A goodbye email. If it fails, the account is still deleted.
            send_email(
                $user["email"],
                "Your Regret Exchange account has been deleted",
                "Hello " . $user["name"] . ",\n\n"
                . "Your Regret Exchange account and everything you shared "
                . "(stories, comments, votes and photos) has been deleted.\n\n"
                . "If you did not do this, please contact our support team.\n\n"
                . "You are always welcome to join again.\n\n"
                . "Regret Exchange Team"
            );

            destroy_session_and_cookie();
            $deleted = true;
        }
    }
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Delete Account | Regret Exchange</title>
    <?php require __DIR__ . "/includes/social_meta.php"; ?>
    <link rel="stylesheet" href="css/style.css">
    <link rel="stylesheet" href="css/inner-pages.css">
    <link rel="stylesheet" href="css/theme.css">

    <style>
        .da-wrap {
            position: relative;
            z-index: 1;
            max-width: 720px;
            margin: 34px auto 60px;
            padding: 0 20px;
        }

        .da-card {
            background: rgba(255, 255, 255, 0.82);
            -webkit-backdrop-filter: blur(14px);
            backdrop-filter: blur(14px);
            border: 1px solid rgba(255, 255, 255, 0.95);
            border-radius: 24px;
            box-shadow: 0 18px 44px rgba(91, 33, 182, 0.13);
            padding: 30px 32px 34px;
            color: #1f1b2e;
        }

        .da-card h1 {
            margin: 0 0 8px;
            font-size: 30px;
            font-weight: 800;
            color: #be123c;
        }

        .da-card p { color: #6b6785; line-height: 1.6; }

        .da-list {
            margin: 14px 0 6px;
            padding: 16px 18px 16px 38px;
            border-radius: 14px;
            background: #fff1f2;
            border: 1px solid #fecdd3;
            color: #9f1239;
            line-height: 1.7;
        }

        .da-msg {
            margin: 0 0 20px;
            padding: 14px 18px;
            border-radius: 14px;
            border-left: 5px solid #e11d48;
            background: #fff1f2;
            color: #9f1239;
            font-weight: 500;
        }

        .da-label {
            display: block;
            margin: 22px 0 8px;
            font-size: 14.5px;
            font-weight: 600;
        }

        .da-input {
            display: block;
            width: 100%;
            box-sizing: border-box;
            padding: 13px 16px;
            border: 1.5px solid #fecdd3;
            border-radius: 13px;
            background: #ffffff;
            color: #1f1b2e;
            font: inherit;
            font-size: 15.5px;
        }

        .da-input:focus {
            outline: none;
            border-color: #e11d48;
            box-shadow: 0 0 0 4px rgba(225, 29, 72, 0.14);
        }

        .da-check {
            display: flex;
            align-items: flex-start;
            gap: 10px;
            margin-top: 18px;
            line-height: 1.5;
            cursor: pointer;
        }

        .da-check input { margin-top: 4px; }

        .da-actions {
            display: flex;
            flex-wrap: wrap;
            gap: 12px;
            margin-top: 26px;
        }

        .da-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 13px 26px;
            border: 1.5px solid transparent;
            border-radius: 12px;
            font: inherit;
            font-size: 15.5px;
            font-weight: 600;
            text-decoration: none;
            cursor: pointer;
            transition: transform .2s ease, opacity .2s ease;
        }

        .da-btn:hover:not(:disabled) { transform: translateY(-2px); }

        .da-btn.danger {
            background: #e11d48;
            color: #ffffff;
            box-shadow: 0 10px 22px rgba(225, 29, 72, 0.3);
        }

        .da-btn.danger:disabled {
            opacity: 0.45;
            cursor: not-allowed;
            box-shadow: none;
        }

        .da-btn.soft {
            background: #f5f3ff;
            border-color: #ddd6fe;
            color: #5b21b6;
        }

        @media (max-width: 480px) {
            .da-card { padding: 24px 18px 26px; }
            .da-btn { flex: 1 1 100%; }
        }
    </style>
</head>
<body>

<?php require __DIR__ . "/includes/page_bg.php"; ?>
<?php require __DIR__ . "/includes/navbar.php"; ?>

<main class="da-wrap">
    <div class="da-card">

    <?php if ($deleted): ?>

        <h1 style="color:#5b21b6;">Your account has been deleted</h1>
        <p>
            Your account and everything you shared were removed. We sent a
            confirmation to your email. Thank you for being part of
            Regret Exchange.
        </p>
        <div class="da-actions">
            <a href="index.php" class="da-btn soft">Go to Home</a>
        </div>

    <?php elseif ($isAdmin): ?>

        <h1>Delete Account</h1>
        <p>Admin accounts cannot be deleted from here. Please ask another admin to change your role first.</p>
        <div class="da-actions">
            <a href="edit_profile.php" class="da-btn soft">Back to Edit Profile</a>
        </div>

    <?php else: ?>

        <h1>Delete your account</h1>
        <p>
            You are about to delete the account of
            <strong><?= htmlspecialchars($user["email"]) ?></strong>.
            This <strong>cannot be undone</strong>. These will be deleted for ever:
        </p>

        <ul class="da-list">
            <li>Your profile, photo and bio</li>
            <li>All your stories, with their comments and votes</li>
            <li>Your comments, votes and reports on other stories</li>
            <li>Your feed posts, photos, likes and saves</li>
            <li>Your notifications</li>
        </ul>

        <?php if ($error !== ""): ?>
            <div class="da-msg" style="margin-top:20px;"><?= htmlspecialchars($error) ?></div>
        <?php endif; ?>

        <form method="POST" action="delete_account.php" id="deleteForm" autocomplete="off">
            <?= csrf_field() ?>

            <label class="da-label" for="current_password">
                Enter your current password
            </label>
            <input class="da-input" type="password" id="current_password" name="current_password"
                   placeholder="Current password" autocomplete="current-password" required>
            <small style="display:block;margin-top:6px;color:#6b6785;">Signed up with Google and have no password yet? Use <a href="forgot_password.php" style="color:#6d28d9;">Forgot password?</a> to set one first.</small>

            <label class="da-label" for="confirm_text">
                Type <strong>DELETE</strong> to confirm
            </label>
            <input class="da-input" type="text" id="confirm_text" name="confirm_text"
                   placeholder="DELETE" autocomplete="off" required>

            <label class="da-check">
                <input type="checkbox" name="understand" id="understand" value="1">
                <span>I understand that my account and all my data will be deleted for ever.</span>
            </label>

            <div class="da-actions">
                <button type="submit" class="da-btn danger" id="deleteBtn" disabled>
                    Delete my account
                </button>
                <a href="edit_profile.php" class="da-btn soft">Cancel</a>
            </div>
        </form>

        <script>
        // The button wakes up only when both steps are done.
        // The server checks everything again, so this is just for comfort.
        (function () {
            var pwd  = document.getElementById("current_password");
            var text = document.getElementById("confirm_text");
            var box  = document.getElementById("understand");
            var btn  = document.getElementById("deleteBtn");

            function check() {
                btn.disabled = !(pwd.value.length > 0 && text.value.trim() === "DELETE" && box.checked);
            }

            pwd.addEventListener("input", check);
            text.addEventListener("input", check);
            box.addEventListener("change", check);
            check();
        })();
        </script>

    <?php endif; ?>

    </div>
</main>

<footer class="footer">
    <p>Learn from mistakes. Grow from experiences.</p>
    <p>&copy; <?= date("Y") ?> Regret Exchange</p>
</footer>

</body>
</html>
<?php
$conn->close();