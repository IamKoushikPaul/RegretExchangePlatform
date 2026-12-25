<?php
// Database connection template.
// Copy to includes/database.php (which is gitignored) and configure values,
// or set DB_HOST / DB_USERNAME / DB_PASSWORD / DB_DATABASE environment variables.

require_once __DIR__ . "/session.php";

// Load .env for local/dev setups where environment variables aren't configured.
$envPath = dirname(__DIR__) . "/.env";
if (is_readable($envPath)) {
    $lines = file($envPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if ($lines !== false) {
        foreach ($lines as $line) {
            $line = trim($line);
            if ($line === "" || str_starts_with($line, "#") || strpos($line, "=") === false) {
                continue;
            }
            [$key, $value] = explode("=", $line, 2);
            $key = trim($key);
            $value = trim($value);
            if ($value !== "" && strlen($value) >= 2) {
                $first = $value[0];
                $last = substr($value, -1);
                if (($first === '"' && $last === '"') || ($first === "'" && $last === "'")) {
                    $value = substr($value, 1, -1);
                }
            }
            if ($key !== "" && getenv($key) === false && !isset($_ENV[$key])) {
                putenv($key . "=" . $value);
                $_ENV[$key] = $value;
                $_SERVER[$key] = $value;
            }
        }
    }
}

$host     = getenv("DB_HOST")     ?: "localhost";
$username = getenv("DB_USERNAME") ?: "root";
$password = getenv("DB_PASSWORD") ?: "";
$database = getenv("DB_DATABASE") ?: "regret_exchange";

try {
    $conn = new mysqli($host, $username, $password, $database);
} catch (mysqli_sql_exception $e) {
    error_log("Database connection failed: " . $e->getMessage());
    if (function_exists("is_ajax_request") && is_ajax_request()) {
        http_response_code(503);
        header("Content-Type: application/json; charset=utf-8");
        echo json_encode(["ok" => false, "message" => "Service temporarily unavailable."]);
        exit;
    }
    die("Database connection failed.");
}

if ($conn->connect_error) {
    error_log("Database connection failed: " . $conn->connect_error);
    if (function_exists("is_ajax_request") && is_ajax_request()) {
        http_response_code(503);
        header("Content-Type: application/json; charset=utf-8");
        echo json_encode(["ok" => false, "message" => "Service temporarily unavailable."]);
        exit;
    }
    die("Database connection failed.");
}

$conn->set_charset("utf8mb4");

// Real-time account status, role, and password-change enforcement
if (session_status() === PHP_SESSION_ACTIVE && isset($_SESSION["user_id"])) {
    $checkUserId = (int) $_SESSION["user_id"];
    $checkRow = null;

    try {
        $checkStmt = $conn->prepare(
            "SELECT status, role, UNIX_TIMESTAMP(password_changed_at) AS pwd_ts
             FROM users WHERE user_id = ?"
        );
        $checkStmt->bind_param("i", $checkUserId);
        $checkStmt->execute();
        $checkRow = $checkStmt->get_result()->fetch_assoc();
        $checkStmt->close();
    } catch (Throwable $e) {
        // Fallback for older databases without password_changed_at column
        $checkStmt = $conn->prepare("SELECT status, role FROM users WHERE user_id = ?");
        $checkStmt->bind_param("i", $checkUserId);
        $checkStmt->execute();
        $checkRow = $checkStmt->get_result()->fetch_assoc();
        $checkStmt->close();
    }

    $pwdInvalidated = $checkRow
        && isset($checkRow["pwd_ts"])
        && $checkRow["pwd_ts"] !== null
        && isset($_SESSION["login_at"])
        && (int) $checkRow["pwd_ts"] > (int) $_SESSION["login_at"];

    if (!$checkRow || $checkRow["status"] !== "active" || $pwdInvalidated) {
        destroy_session_and_cookie();

        if (function_exists("is_ajax_request") && is_ajax_request()) {
            http_response_code(401);
            header("Content-Type: application/json; charset=utf-8");
            echo json_encode([
                "ok"      => false,
                "login"   => true,
                "message" => $pwdInvalidated
                    ? "Your password was changed. Please log in again."
                    : "Your account is unavailable. Please log in again.",
            ]);
            exit;
        }

        header("Location: login.php?" . ($pwdInvalidated ? "reset=1" : "blocked=1"));
        exit;
    }

    // Keep session role synced with DB so demoted admins lose privileges immediately
    $_SESSION["user_role"] = $checkRow["role"];
}
