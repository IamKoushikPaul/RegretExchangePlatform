<?php
require_once __DIR__ . "/mail_config.php";
require_once __DIR__ . "/PHPMailer/Exception.php";
require_once __DIR__ . "/PHPMailer/PHPMailer.php";
require_once __DIR__ . "/PHPMailer/SMTP.php";

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

/**
 * Send a plain text email. Returns true on success, false on failure
 * (including when the email settings are not filled in yet).
 */
function send_email(string $to, string $subject, string $body): bool
{
    if (MAIL_USERNAME === "" || MAIL_PASSWORD === "") {
        return false;
    }

    try {
        $mail = new PHPMailer(true);

        $mail->isSMTP();
        $mail->Host       = MAIL_HOST;
        $mail->SMTPAuth   = true;
        $mail->Username   = MAIL_USERNAME;
        $mail->Password   = MAIL_PASSWORD;
        $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
        $mail->Port       = MAIL_PORT;
        $mail->CharSet    = "UTF-8";
        $mail->Timeout    = 15; // do not make the page wait for minutes

        $mail->setFrom(MAIL_USERNAME, MAIL_FROM_NAME);
        $mail->addAddress($to);
        $mail->addReplyTo(MAIL_USERNAME, MAIL_FROM_NAME);

        $mail->Subject = $subject;
        $mail->Body    = $body;

        $mail->send();
        return true;
    } catch (Exception $e) {
        // The reason is written to the Apache error log
        error_log("Mail error: " . $e->getMessage());
        return false;
    }
}

/**
 * Tell a new member that the account was created.
 * Failure here must never stop the sign-up, so the result can be ignored.
 */
function send_welcome_email(string $to, string $name): bool
{
    return send_email(
        $to,
        "Welcome to Regret Exchange",
        "Hello " . $name . ",\n\n"
        . "Your Regret Exchange account has been created successfully.\n\n"
        . "Your account email: " . $to . "\n\n"
        . "You can now log in, share your regrets and read other people's stories.\n\n"
        . "If you did not create this account, please ignore this email "
        . "or contact our support team.\n\n"
        . "Regret Exchange Team"
    );
}