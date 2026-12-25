<?php
require_once __DIR__ . "/includes/session.php";
start_secure_session();

require_once __DIR__ . "/includes/database.php";
require_once __DIR__ . "/includes/csrf.php";
require_once __DIR__ . "/includes/helpers.php";

if (!isset($_SESSION["user_id"])) {
    header("Location: login.php");
    exit;
}

if (
    !isset($_GET["id"]) ||
    !ctype_digit($_GET["id"]) ||
    (int) $_GET["id"] < 1
) {
    header("Location: regrets.php");
    exit;
}

$regret_id = (int) $_GET["id"];
$user_id = (int) $_SESSION["user_id"];
$message = "";
$messageType = "error";

// Check whether the story exists and is published
$stmt = $conn->prepare("
    SELECT regret_id, user_id
    FROM regrets
    WHERE regret_id = ? AND status = 'published'
");
$stmt->bind_param("i", $regret_id);
$stmt->execute();
$story = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$story) {
    $conn->close();
    header("Location: regrets.php");
    exit;
}

if ((int) $story["user_id"] === $user_id) {
    $conn->close();
    header("Location: regret.php?id=" . $regret_id);
    exit;
}

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $reason = trim($_POST["reason"] ?? "");

    if (!csrf_valid()) {
        $message = "Your session expired. Please refresh the page and try again.";
    } elseif (!rate_limit_allow("report_ip", 10, 3600)) {
        $message = "You have submitted too many reports recently. Please try again later.";
    } elseif ($reason === "") {
        $message = "Please enter a reason for reporting.";
    } elseif (mb_strlen($reason) > 2000) {
        $message = "Reason cannot exceed 2000 characters.";
    } else {
        // Prevent duplicate pending reports by the same user
        $stmt = $conn->prepare("
            SELECT report_id
            FROM reports
            WHERE regret_id = ? AND user_id = ?
              AND status = 'pending'
        ");
        $stmt->bind_param("ii", $regret_id, $user_id);
        $stmt->execute();
        $existing = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if ($existing) {
            $message = "You have already reported this story.";
            $messageType = "info";
        } else {
            $stmt = $conn->prepare("
                INSERT INTO reports (regret_id, user_id, reason)
                VALUES (?, ?, ?)
            ");
            $stmt->bind_param("iis", $regret_id, $user_id, $reason);

            if ($stmt->execute()) {
                $message = "Report submitted successfully. Thank you for helping keep the community safe.";
                $messageType = "success";
            } else {
                $message = "Unable to submit report. Please try again.";
            }

            $stmt->close();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Report Story | Regret Exchange</title>
    <?php require __DIR__ . "/includes/social_meta.php"; ?>
    <link rel="stylesheet" href="css/style.css">
    <link rel="stylesheet" href="css/inner-pages.css">
    <link rel="stylesheet" href="css/theme.css">
    <style>
        .report-container {
            max-width: 640px;
            margin: 40px auto 60px;
            padding: 30px;
            background: #fff;
            border: 1px solid #e2e8f0;
            border-radius: 16px;
            box-shadow: 0 8px 28px rgba(15, 23, 42, 0.08);
        }

        .report-container h1 {
            margin-bottom: 8px;
        }

        .report-container p.subtitle {
            color: #64748b;
            margin-bottom: 20px;
        }

        .report-container label {
            display: block;
            font-weight: 600;
            margin: 14px 0 8px;
        }

        .report-container textarea {
            box-sizing: border-box;
            width: 100%;
            min-height: 140px;
            padding: 13px 14px;
            border: 1.5px solid #cbd5e1;
            border-radius: 10px;
            font: inherit;
            resize: vertical;
        }

        .report-container textarea:focus {
            outline: none;
            border-color: #dc2626;
            box-shadow: 0 0 0 4px rgba(220, 38, 38, 0.14);
        }

        .report-actions {
            display: flex;
            gap: 12px;
            align-items: center;
            margin-top: 18px;
        }
    </style>
</head>
<body>

<?php require __DIR__ . "/includes/page_bg.php"; ?>
<?php require __DIR__ . "/includes/navbar.php"; ?>

<main class="ui-page">
    <div class="report-container">
        <a href="regret.php?id=<?= $regret_id ?>" class="back-link">
            <span class="back-arrow" aria-hidden="true"></span>
            <span>Back to Story</span>
        </a>

        <h1>Report This Story</h1>
        <p class="subtitle">Tell us why this story should be reviewed by an administrator.</p>

        <?php if ($message !== ""): ?>
            <div class="alert alert-<?= $messageType ?>">
                <div class="alert-text"><?= htmlspecialchars($message) ?></div>
            </div>
        <?php endif; ?>

        <form method="POST" action="report.php?id=<?= $regret_id ?>" data-validate>
            <?= csrf_field() ?>

            <label for="reason">Reason for reporting</label>
            <textarea
                id="reason"
                name="reason"
                maxlength="2000"
                data-counter
                required
                placeholder="Explain the reason..."
            ></textarea>

            <div class="report-actions">
                <button type="submit" class="ui-btn danger">Submit Report</button>
                <a href="regret.php?id=<?= $regret_id ?>" class="ui-btn outline">Cancel</a>
            </div>
        </form>
    </div>
</main>

<footer class="footer">
    <p>Learn from mistakes. Grow from experiences.</p>
    <p>&copy; <?= date("Y") ?> Regret Exchange</p>
</footer>

<script src="js/ui.js"></script>
<script src="js/validation.js"></script>
</body>
</html>
<?php
$conn->close();
?>
