<?php
// Protection against password guessing:
// 1. IP-based rate limit (prevents locking out arbitrary user accounts from one IP).
// 2. Per-account lockout after 5 wrong passwords for 10 minutes.

require_once __DIR__ . "/helpers.php";

const LOGIN_MAX_FAILS    = 5;
const LOGIN_LOCK_MINUTES = 10;
const LOGIN_IP_MAX       = 20;   // attempts per IP per 10 minutes
const LOGIN_IP_WINDOW    = 600;

function login_ip_allowed(): bool
{
    return rate_limit_allow("login_ip", LOGIN_IP_MAX, LOGIN_IP_WINDOW);
}

/**
 * Count one more wrong password for this user.
 * Returns true when the account is now locked.
 */
function login_register_failure(mysqli $conn, int $userId, int $currentFails): bool
{
    $fails = $currentFails + 1;

    if ($fails >= LOGIN_MAX_FAILS) {
        $minutes = LOGIN_LOCK_MINUTES;

        $stmt = $conn->prepare("
            UPDATE users
            SET failed_logins = 0,
                locked_until = DATE_ADD(NOW(), INTERVAL ? MINUTE)
            WHERE user_id = ?
        ");
        $stmt->bind_param("ii", $minutes, $userId);
        $stmt->execute();
        $stmt->close();

        return true;
    }

    $stmt = $conn->prepare("UPDATE users SET failed_logins = ? WHERE user_id = ?");
    $stmt->bind_param("ii", $fails, $userId);
    $stmt->execute();
    $stmt->close();

    return false;
}

/** A correct login (or a password reset) clears the counter and the lock. */
function login_clear_failures(mysqli $conn, int $userId): void
{
    $stmt = $conn->prepare("
        UPDATE users
        SET failed_logins = 0, locked_until = NULL
        WHERE user_id = ?
    ");
    $stmt->bind_param("i", $userId);
    $stmt->execute();
    $stmt->close();
}

/** "Too many failed attempts. Please try again in 8 minutes." */
function login_lock_message(int $secondsLeft): string
{
    $minutes = max(1, (int) ceil($secondsLeft / 60));

    return "Too many failed attempts. Please try again in "
        . $minutes . " minute" . ($minutes === 1 ? "" : "s") . ".";
}
