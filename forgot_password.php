<?php
require_once __DIR__ . "/includes/session.php";
start_secure_session();

// Already logged in? No need to reset a password
if (isset($_SESSION["user_id"])) {
    header("Location: dashboard.php");
    exit;
}

require_once __DIR__ . "/includes/database.php";
require_once __DIR__ . "/includes/csrf.php";
require_once __DIR__ . "/includes/reset_code.php";

$email = "";
$error = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $email = strtolower(trim($_POST["email"] ?? ""));

    if (!csrf_valid()) {
        $error = "Your session expired. Please try again.";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = "Please enter a valid email address.";
    } else {
        send_reset_code($conn, $email);

        // Same result whether or not the email exists
        $_SESSION["reset_email"] = $email;
        $_SESSION["reset_email_at"] = time();

        $conn->close();
        header("Location: verify_code.php");
        exit;
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Forgot Password | Regret Exchange</title>
    <?php require __DIR__ . "/includes/social_meta.php"; ?>
    <link rel="stylesheet" href="css/style.css">

    <style>
        .login-container {
            max-width: 430px;
            margin: 50px auto;
            padding: 30px;
            background: #fff;
            border-radius: 12px;
            box-shadow: 0 4px 20px rgba(0, 0, 0, 0.08);
        }

        .login-container h1 {
            text-align: center;
            margin-bottom: 10px;
        }

        .login-container .subtitle {
            text-align: center;
            color: #64748b;
            margin-bottom: 25px;
            overflow-wrap: anywhere;
        }

        .login-container label {
            display: block;
            margin: 15px 0 7px;
            font-weight: 600;
        }

        .login-container input {
            width: 100%;
            padding: 12px;
            border: 1px solid #cbd5e1;
            border-radius: 6px;
            box-sizing: border-box;
        }

        .login-container input.code-input {
            text-align: center;
            font-size: 28px;
            letter-spacing: 10px;
            font-weight: 700;
        }

        .login-container button {
            width: 100%;
            margin-top: 22px;
            border: none;
            cursor: pointer;
        }

        .message {
            padding: 12px;
            margin-bottom: 15px;
            border-radius: 6px;
            overflow-wrap: anywhere;
        }

        .error {
            background: #fee2e2;
            color: #991b1b;
        }

        .dev-box {
            background: #fef9c3;
            color: #854d0e;
        }

        .login-footer {
            text-align: center;
            margin-top: 20px;
        }
    </style>
</head>
<body>

<?php $authKind = "forgot"; require __DIR__ . "/includes/auth_side.php"; ?>

<main class="login-container">
    <h1>Forgot Password?</h1>
    <p class="subtitle">
        Enter your email and we will send you a 6-digit verification code.
    </p>

    <?php if ($error !== ""): ?>
        <div class="message error"><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>

    <form method="POST" action="forgot_password.php">
        <?= csrf_field() ?>

        <label for="email">Email Address</label>
        <input
            type="email"
            id="email"
            name="email"
            value="<?= htmlspecialchars($email) ?>"
            required
        >

        <button type="submit" class="button primary">
            Send Code
        </button>
    </form>

    <p class="login-footer">
        <a href="login.php" class="back-link">
        <span class="back-arrow" aria-hidden="true"></span>
        <span>Back to Login</span>
    </a>
    </p>
</main>

</div>
<script src="js/auth.js"></script>

</body>
</html>
<?php
if (isset($conn)) {
    $conn->close();
}
?>