<?php
// Include this at the top of every admin page, AFTER session_start() and database.php.
// 1. Only active logged-in admins may enter (role is synced live from DB by database.php).
// 2. After 30 minutes without any click, the admin is logged out.

require_once __DIR__ . "/session.php";

const ADMIN_IDLE_SECONDS = 1800; // 30 minutes

if (
    !isset($_SESSION["user_id"]) ||
    ($_SESSION["user_role"] ?? "") !== "admin"
) {
    header("Location: login.php");
    exit;
}

if (
    isset($_SESSION["admin_last_activity"]) &&
    time() - (int) $_SESSION["admin_last_activity"] > ADMIN_IDLE_SECONDS
) {
    destroy_session_and_cookie();

    header("Location: login.php?timeout=1");
    exit;
}

$_SESSION["admin_last_activity"] = time();

$adminId = (int) $_SESSION["user_id"];
