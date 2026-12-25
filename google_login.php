<?php
// Receives the answer from "Continue with Google".
// 1. Checks the answer with Google.
// 2. Finds the user with that email, or creates a new account.
// 3. Logs the user in.
// Admin accounts can NOT use Google: they sign in with email and password.

require_once __DIR__ . "/includes/session.php";
start_secure_session();

require_once __DIR__ . "/includes/database.php";
require_once __DIR__ . "/includes/csrf.php";
require_once __DIR__ . "/includes/google_config.php";
require_once __DIR__ . "/includes/login_guard.php";
require_once __DIR__ . "/includes/helpers.php";
require_once __DIR__ . "/includes/send_mail.php";

function google_fail(string $code): void
{
    header("Location: login.php?google=" . $code);
    exit;
}

// Download a web address and read the JSON answer. Returns null on a problem.
function fetch_json(string $url): ?array
{
    if (function_exists("curl_init")) {
        $curl = curl_init($url);
        curl_setopt_array($curl, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 10,
        ]);
        $body = curl_exec($curl);

        if ($body === false) {
            error_log("Google sign-in (curl): " . curl_error($curl));
        }

        curl_close($curl);

        if ($body !== false) {
            $data = json_decode($body, true);

            return is_array($data) ? $data : null;
        }
    }

    // Second try without curl
    $body = @file_get_contents($url, false, stream_context_create([
        "http" => ["timeout" => 10, "ignore_errors" => true],
    ]));

    if ($body === false) {
        error_log("Google sign-in (file_get_contents) could not reach Google");

        return null;
    }

    $data = json_decode($body, true);

    return is_array($data) ? $data : null;
}

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    header("Location: login.php");
    exit;
}

if (GOOGLE_CLIENT_ID === "") {
    google_fail("setup");
}

if (!csrf_valid()) {
    google_fail("csrf");
}

if (!rate_limit_allow("google_ip", 20, 600)) {
    google_fail("failed");
}

$expectedNonce = $_SESSION["google_nonce"] ?? "";
unset($_SESSION["google_nonce"]);

$credential = trim($_POST["credential"] ?? "");

if ($credential === "" || strlen($credential) > 4096) {
    google_fail("failed");
}

// ---------- Ask Google if this answer is real ----------
$info = fetch_json(
    "https://oauth2.googleapis.com/tokeninfo?id_token=" . urlencode($credential)
);

if (!$info) {
    google_fail("failed");
}

$issuerOk = in_array(
    $info["iss"] ?? "",
    ["accounts.google.com", "https://accounts.google.com"],
    true
);
$verified = in_array($info["email_verified"] ?? false, [true, "true"], true);
$nonceOk = $expectedNonce === ""
    || (isset($info["nonce"]) && is_string($info["nonce"]) && hash_equals($expectedNonce, $info["nonce"]));

if (
    ($info["aud"] ?? "") !== GOOGLE_CLIENT_ID ||   // made for our website
    !$issuerOk ||
    !$nonceOk ||
    (int) ($info["exp"] ?? 0) < time() ||          // not expired
    !$verified ||                                  // Google checked the email
    empty($info["email"])
) {
    google_fail("failed");
}

$email = strtolower(trim($info["email"]));
$name = trim($info["name"] ?? "");

if ($name === "") {
    $name = strstr($email, "@", true) ?: "User";
}

$name = mb_substr($name, 0, 100);

// ---------- Find the user, or create a new account ----------
$hasVerifyCol = db_has_column($conn, "users", "email_verified");

function find_user(mysqli $conn, string $email, bool $hasVerifyCol): ?array
{
    $cols = "user_id, name, email, role, status" . ($hasVerifyCol ? ", email_verified" : "");
    $stmt = $conn->prepare("
        SELECT $cols
        FROM users
        WHERE email = ?
        LIMIT 1
    ");
    $stmt->bind_param("s", $email);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    return $row ?: null;
}

$user = find_user($conn, $email, $hasVerifyCol);

if (!$user) {
    // New person: create the account. The password is a long random one
    // nobody knows (they can set their own with "Forgot password?").
    $randomPassword = password_hash(bin2hex(random_bytes(32)), PASSWORD_DEFAULT);
    $newAccount = false;

    try {
        if ($hasVerifyCol) {
            $stmt = $conn->prepare("
                INSERT INTO users (name, email, password, email_verified)
                VALUES (?, ?, ?, 1)
            ");
        } else {
            $stmt = $conn->prepare("
                INSERT INTO users (name, email, password)
                VALUES (?, ?, ?)
            ");
        }
        $stmt->bind_param("sss", $name, $email, $randomPassword);
        $stmt->execute();
        $stmt->close();
        $newAccount = true;
    } catch (mysqli_sql_exception $e) {
        // Someone created the same account a moment ago: just use it
        if ($e->getCode() !== 1062) {
            error_log("Google sign-in: could not create user: " . $e->getMessage());
            google_fail("failed");
        }
    }

    // Welcome email for a brand-new account (a failure here is ignored)
    if ($newAccount) {
        send_welcome_email($email, $name);
    }

    $user = find_user($conn, $email, $hasVerifyCol);
}

if (!$user) {
    google_fail("failed");
}

if ($user["status"] !== "active") {
    header("Location: login.php?blocked=1");
    exit;
}

// Admins must use their email and password
if ($user["role"] === "admin") {
    google_fail("admin");
}

// Prevent account pre-hijacking: if an attacker pre-registered this email
// without verifying it, replace the unverified password and mark verified.
if ($hasVerifyCol && (int) ($user["email_verified"] ?? 0) === 0) {
    $randomPassword = password_hash(bin2hex(random_bytes(32)), PASSWORD_DEFAULT);
    $uid = (int) $user["user_id"];
    if (db_has_column($conn, "users", "password_changed_at")) {
        $stmt = $conn->prepare(
            "UPDATE users
             SET password = ?, email_verified = 1,
                 email_verify_token_hash = NULL, email_verify_expires = NULL,
                 password_changed_at = NOW()
             WHERE user_id = ? AND role = 'user'"
        );
    } else {
        $stmt = $conn->prepare(
            "UPDATE users SET password = ?, email_verified = 1 WHERE user_id = ? AND role = 'user'"
        );
    }
    $stmt->bind_param("si", $randomPassword, $uid);
    $stmt->execute();
    $stmt->close();
}

// ---------- Log in ----------
login_clear_failures($conn, (int) $user["user_id"]);
session_regenerate_id(true);
csrf_rotate();

$_SESSION["user_id"] = $user["user_id"];
$_SESSION["user_name"] = $user["name"];
$_SESSION["user_email"] = $user["email"];
$_SESSION["user_role"] = $user["role"];
$_SESSION["login_at"] = time();

session_write_close();
$conn->close();

header("Location: dashboard.php");
exit;