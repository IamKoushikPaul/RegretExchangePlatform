<?php
require_once __DIR__ . "/send_mail.php";
require_once __DIR__ . "/helpers.php";

/**
 * Compute HMAC of a 6-digit reset code using the server-side APP_SECRET
 * bound to the user ID (never using user_id alone as the key).
 */
function reset_code_hash(string $code, int $userId): string
{
    return hash_hmac("sha256", $userId . ":" . $code, app_hmac_secret());
}

/**
 * Make a new 6-digit reset code for this email and send it.
 *
 * Nothing is returned on purpose: the page must look the same whether or
 * not the account exists, so nobody can use it to find out who is a member.
 * A minimum response delay reduces timing side-channels.
 */
function send_reset_code(mysqli $conn, string $email): void
{
    unset($_SESSION["dev_code"]);
    $startedAt = microtime(true);

    // IP-based limit: at most 5 reset requests per 10 minutes
    if (!rate_limit_allow("reset_ip", 5, 600)) {
        usleep(random_int(250000, 400000));
        return;
    }

    $stmt = $conn->prepare("
        SELECT user_id, name, status,
               (reset_token_hash IS NOT NULL
                AND reset_expires > DATE_ADD(NOW(), INTERVAL 9 MINUTE))
                   AS recently_sent
        FROM users
        WHERE email = ?
        LIMIT 1
    ");
    $stmt->bind_param("s", $email);
    $stmt->execute();
    $user = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if ($user && $user["status"] === "active" && !$user["recently_sent"]) {
        $code = str_pad((string) random_int(0, 999999), 6, "0", STR_PAD_LEFT);
        $userId = (int) $user["user_id"];
        $codeHash = reset_code_hash($code, $userId);

        $stmt = $conn->prepare("
            UPDATE users
            SET reset_token_hash = ?,
                reset_expires = DATE_ADD(NOW(), INTERVAL 10 MINUTE),
                reset_attempts = 0
            WHERE user_id = ?
        ");
        $stmt->bind_param("si", $codeHash, $userId);
        $stmt->execute();
        $stmt->close();

        $sent = send_email(
            $email,
            "Your Regret Exchange password reset code",
            "Hello " . $user["name"] . ",\n\n"
            . "We received a request to reset the password of your "
            . "Regret Exchange account.\n\n"
            . "Your verification code is: " . $code . "\n\n"
            . "This code works for 10 minutes. Please do not share it "
            . "with anyone.\n\n"
            . "If you did not make this request, you can safely ignore "
            . "this email. Your password will not change.\n\n"
            . "Regret Exchange Team"
        );

        // On your own computer, show the code if email is not set up
        $isLocal = in_array(
            $_SERVER["REMOTE_ADDR"] ?? "",
            ["127.0.0.1", "::1"],
            true
        );

        if (!$sent && $isLocal) {
            $_SESSION["dev_code"] = $code;
        }
    }

    // Pad fast responses to reduce timing-based email enumeration
    $elapsedUs = (int) ((microtime(true) - $startedAt) * 1_000_000);
    $minUs = 450_000;
    if ($elapsedUs < $minUs) {
        usleep($minUs - $elapsedUs + random_int(0, 50_000));
    }
}
