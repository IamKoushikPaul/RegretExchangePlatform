<?php
// Include this at the top of every admin page, AFTER session_start().
// 1. Only logged-in admins may enter.
// 2. After 30 minutes without any click, the admin is logged out.

const ADMIN_IDLE_SECONDS = 1800; // 30 minutes

if (
    !isset($_SESSION["user_id"]) ||
    ($_SESSION["user_role"] ?? "") !== "admin"
) {
    header("Location: admin_login.php");
    exit;
}

if (
    isset($_SESSION["admin_last_activity"]) &&
    time() - (int) $_SESSION["admin_last_activity"] > ADMIN_IDLE_SECONDS
) {
    $_SESSION = [];
    session_destroy();

    header("Location: admin_login.php?timeout=1");
    exit;
}

$_SESSION["admin_last_activity"] = time();

$adminId = (int) $_SESSION["user_id"];