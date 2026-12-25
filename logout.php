<?php
require_once __DIR__ . "/includes/session.php";
start_secure_session();
require_once __DIR__ . "/includes/csrf.php";

// Logout must be performed via POST with a valid CSRF token
if ($_SERVER["REQUEST_METHOD"] !== "POST" || !csrf_valid()) {
    header("Location: " . (isset($_SESSION["user_id"]) ? "dashboard.php" : "index.php"));
    exit;
}

destroy_session_and_cookie();

header("Location: index.php");
exit;
