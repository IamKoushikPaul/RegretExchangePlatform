<?php
// Confirms a user's email address from the link sent during registration.
require_once __DIR__ . "/includes/session.php";
start_secure_session();
require_once __DIR__ . "/includes/database.php";
require_once __DIR__ . "/includes/helpers.php";

$token = trim($_GET["token"] ?? "");
$ok = false;
$message = "This verification link is invalid or has expired.";

if (
    preg_match('/^[a-f0-9]{64}$/', $token)
    && db_has_column($conn, "users", "email_verified")
    && db_has_column($conn, "users", "email_verify_token_hash")
    && db_has_column($conn, "users", "email_verify_expires")
) {
    $hash = hash_hmac("sha256", $token, app_hmac_secret());
    $stmt = $conn->prepare(
        "UPDATE users
         SET email_verified = 1,
             email_verify_token_hash = NULL,
             email_verify_expires = NULL
         WHERE email_verify_token_hash = ?
           AND email_verify_expires > NOW()
           AND status = 'active'"
    );
    $stmt->bind_param("s", $hash);
    $stmt->execute();
    if ($stmt->affected_rows === 1) {
        $ok = true;
        $message = "Your email address has been verified! You can now log in.";
    }
    $stmt->close();
}

$conn->close();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Verify Email | Regret Exchange</title>
    <?php require __DIR__ . "/includes/social_meta.php"; ?>
    <link rel="stylesheet" href="css/style.css">
    <style>
        .login-container { max-width: 430px; margin: 50px auto; padding: 30px; background: #fff; border-radius: 12px; box-shadow: 0 4px 20px rgba(0,0,0,.08); text-align: center; }
        .message { padding: 12px; margin: 18px 0; border-radius: 6px; }
        .success { background: #dcfce7; color: #166534; }
        .error   { background: #fee2e2; color: #991b1b; }
    </style>
</head>
<body>
<?php $authKind = "verify"; require __DIR__ . "/includes/auth_side.php"; ?>
<main class="login-container">
    <h1>Email Verification</h1>
    <div class="message <?= $ok ? "success" : "error" ?>"><?= htmlspecialchars($message) ?></div>
    <p><a href="login.php" class="button primary" style="display:inline-block;">Go to Login</a></p>
</main>
</div>
</body>
</html>
