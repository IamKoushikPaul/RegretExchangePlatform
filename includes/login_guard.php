<?php
// Protection against password guessing:
// after 5 wrong passwords, the account waits 10 minutes.

const LOGIN_MAX_FAILS    = 5;
const LOGIN_LOCK_MINUTES = 10;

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