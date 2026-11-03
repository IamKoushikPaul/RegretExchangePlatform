<?php
session_start();

require_once __DIR__ . "/includes/database.php";
require_once __DIR__ . "/includes/csrf.php";

// JavaScript sends this header. Then we answer with JSON, not a redirect.
$isAjax = ($_SERVER["HTTP_X_REQUESTED_WITH"] ?? "") === "XMLHttpRequest";

function finish(bool $isAjax, array $data, string $redirect, int $status = 200): void
{
    if ($isAjax) {
        http_response_code($status);
        header("Content-Type: application/json");
        echo json_encode($data);
        exit;
    }

    header("Location: " . $redirect);
    exit;
}

// User must be logged in
if (!isset($_SESSION["user_id"])) {
    finish($isAjax, ["ok" => false, "login" => true], "login.php", 401);
}

// Only the Helpful button (a POST form) may change supports
if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    finish($isAjax, ["ok" => false], "regrets.php", 405);
}

$regret_id = filter_input(INPUT_POST, "id", FILTER_VALIDATE_INT);

if (!$regret_id || $regret_id < 1) {
    finish($isAjax, ["ok" => false, "message" => "Invalid story."], "regrets.php", 400);
}

if (!csrf_valid()) {
    finish(
        $isAjax,
        ["ok" => false, "message" => "Your session expired. Please refresh the page."],
        "regret.php?id=" . $regret_id,
        400
    );
}

$user_id = (int) $_SESSION["user_id"];

// Check whether this story is published
$stmt = $conn->prepare("
    SELECT user_id
    FROM regrets
    WHERE regret_id = ? AND status = 'published'
");
$stmt->bind_param("i", $regret_id);
$stmt->execute();
$owner = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$owner) {
    $conn->close();
    finish($isAjax, ["ok" => false, "message" => "Story not found."], "regrets.php", 404);
}

// Check whether this user already supported the story
$stmt = $conn->prepare("
    SELECT support_id
    FROM supports
    WHERE regret_id = ? AND user_id = ?
");
$stmt->bind_param("ii", $regret_id, $user_id);
$stmt->execute();
$already_supported = $stmt->get_result()->num_rows > 0;
$stmt->close();

if ($already_supported) {

    // Remove support
    $stmt = $conn->prepare("
        DELETE FROM supports
        WHERE regret_id = ? AND user_id = ?
    ");
    $stmt->bind_param("ii", $regret_id, $user_id);
    $stmt->execute();
    $stmt->close();

    $now_supported = false;

} else {

    // Add support
    try {
        $stmt = $conn->prepare("
            INSERT INTO supports (regret_id, user_id)
            VALUES (?, ?)
        ");
        $stmt->bind_param("ii", $regret_id, $user_id);
        $stmt->execute();
        $stmt->close();

        // Notify the owner, but not the same user
        if ((int) $owner["user_id"] !== $user_id) {
            $supporter_name = $_SESSION["user_name"] ?? "Someone";
            $notification_message =
                $supporter_name . " found your regret story helpful.";

            $notify_stmt = $conn->prepare("
                INSERT INTO notifications (user_id, message)
                VALUES (?, ?)
            ");
            $notify_stmt->bind_param(
                "is",
                $owner["user_id"],
                $notification_message
            );
            $notify_stmt->execute();
            $notify_stmt->close();
        }
    } catch (mysqli_sql_exception $e) {
        // Double click: the support already exists, that is fine
    }

    $now_supported = true;
}

// Current number of supports for this story
$stmt = $conn->prepare("SELECT COUNT(*) FROM supports WHERE regret_id = ?");
$stmt->bind_param("i", $regret_id);
$stmt->execute();
$count = (int) $stmt->get_result()->fetch_row()[0];
$stmt->close();

$conn->close();

finish(
    $isAjax,
    ["ok" => true, "supported" => $now_supported, "count" => $count],
    "regret.php?id=" . $regret_id
);