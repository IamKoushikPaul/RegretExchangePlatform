<?php
require_once __DIR__ . "/send_mail.php";

/**
 * Make a new 6-digit reset code for this email and send it.
 *
 * Nothing is returned on purpose: the page must look the same whether or
 * not the account exists, so nobody can use it to find out who is a member.
 * A code is sent only to active accounts, and not more than once a minute.
 */
function send_reset_code(mysqli $conn, string $email): void
{
    unset($_SESSION["dev_code"]);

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

    if (!$user || $user["status"] !== "active" || $user["recently_sent"]) {
        return;
    }

    $code = str_pad((string) random_int(0, 999999), 6, "0", STR_PAD_LEFT);
    $userId = (int) $user["user_id"];

    // Only a hash of the code is stored in the database.
    // A new code replaces the old one, so the old code stops working.
    $codeHash = hash_hmac("sha256", $code, (string) $userId);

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