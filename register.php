<?php
require_once __DIR__ . "/includes/session.php";
start_secure_session();

// Already logged in? No need to register again
if (isset($_SESSION["user_id"])) {
    header("Location: dashboard.php");
    exit;
}
require_once __DIR__ . "/includes/database.php";
require_once __DIR__ . "/includes/csrf.php";
require_once __DIR__ . "/includes/helpers.php";
require_once __DIR__ . "/includes/send_mail.php";

$name = "";
$email = "";
$error = "";
$success = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $name = trim($_POST["name"] ?? "");
    $email = strtolower(trim($_POST["email"] ?? ""));
    $password = $_POST["password"] ?? "";
    $confirmPassword = $_POST["confirm_password"] ?? "";

    if (!csrf_valid()) {
        $error = "Your session expired. Please try again.";
    } elseif (!rate_limit_allow("register_ip", 10, 3600)) {
        $error = "Too many sign-up attempts. Please try again later.";
    } elseif ($name === "" || $email === "" ||
        $password === "" || $confirmPassword === "") {
        $error = "All fields are required.";
    } elseif (mb_strlen($name) > 100) {
        $error = "Name cannot exceed 100 characters.";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = "Please enter a valid email address.";
    } elseif (strlen($password) < 8) {
        $error = "Password must be at least 8 characters.";
    } elseif (strlen($password) > MAX_PASSWORD_BYTES) {
        $error = "Password cannot exceed " . MAX_PASSWORD_BYTES . " characters.";
    } elseif ($password !== $confirmPassword) {
        $error = "Passwords do not match.";
    } else {
        $checkSql = "SELECT user_id FROM users WHERE email = ?";
        $checkStmt = $conn->prepare($checkSql);
        $checkStmt->bind_param("s", $email);
        $checkStmt->execute();
        $checkStmt->store_result();

        if ($checkStmt->num_rows > 0) {
            $error = "This email is already registered.";
        } else {
            // Optional profile picture (sanitized & re-encoded via GD)
            $profilePicture = save_profile_picture(
                $_FILES["profile_picture"] ?? ["error" => UPLOAD_ERR_NO_FILE],
                $error
            );

            if ($error === "") {
                $hashedPassword = password_hash(
                    $password,
                    PASSWORD_DEFAULT
                );

                $hasVerifyCols = db_has_column($conn, "users", "email_verified")
                    && db_has_column($conn, "users", "email_verify_token_hash")
                    && db_has_column($conn, "users", "email_verify_expires");

                $verifyToken = null;

                if ($hasVerifyCols) {
                    $verifyToken = bin2hex(random_bytes(32));
                    $verifyHash  = hash_hmac("sha256", $verifyToken, app_hmac_secret());
                    $insertStmt = $conn->prepare(
                        "INSERT INTO users
                            (name, email, password, profile_picture, email_verified, email_verify_token_hash, email_verify_expires)
                         VALUES (?, ?, ?, ?, 0, ?, DATE_ADD(NOW(), INTERVAL 24 HOUR))"
                    );
                    $insertStmt->bind_param(
                        "sssss",
                        $name,
                        $email,
                        $hashedPassword,
                        $profilePicture,
                        $verifyHash
                    );
                } else {
                    $insertStmt = $conn->prepare(
                        "INSERT INTO users
                            (name, email, password, profile_picture)
                         VALUES (?, ?, ?, ?)"
                    );
                    $insertStmt->bind_param(
                        "ssss",
                        $name,
                        $email,
                        $hashedPassword,
                        $profilePicture
                    );
                }

                if ($insertStmt->execute()) {
                    $success = $hasVerifyCols
                        ? "Registration successful! Please check your email to verify your address."
                        : "Registration successful! Your account has been created.";

                    if ($verifyToken !== null) {
                        $scheme = is_https_request() ? "https://" : "http://";
                        $host = preg_match('/^[A-Za-z0-9.\-:]+$/', $_SERVER["HTTP_HOST"] ?? "")
                            ? $_SERVER["HTTP_HOST"]
                            : "localhost";
                        $dir = rtrim(str_replace("\\", "/", dirname($_SERVER["SCRIPT_NAME"] ?? "/")), "/");
                        $verifyUrl = $scheme . $host . $dir . "/verify_email.php?token=" . urlencode($verifyToken);

                        send_email(
                            $email,
                            "Verify your Regret Exchange email",
                            "Hello " . $name . ",\n\n"
                            . "Your Regret Exchange account has been created.\n\n"
                            . "Please verify your email address within 24 hours:\n"
                            . $verifyUrl . "\n\n"
                            . "If you did not create this account, please ignore this email.\n\n"
                            . "Regret Exchange Team"
                        );
                    } else {
                        send_welcome_email($email, $name);
                    }

                    $name = "";
                    $email = "";
                } else {
                    // Do not keep an orphan file if the account was not created
                    delete_profile_picture($profilePicture);
                    $error = "Registration failed. Please try again.";
                }

                $insertStmt->close();
            }
        }

        $checkStmt->close();
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Register | Regret Exchange</title>
    <?php require __DIR__ . "/includes/social_meta.php"; ?>
    <link rel="stylesheet" href="css/style.css">

    <style>
        .register-container {
            max-width: 460px;
            margin: 50px auto;
            padding: 30px;
            background: #fff;
            border-radius: 12px;
            box-shadow: 0 4px 20px rgba(0, 0, 0, 0.08);
        }

        .register-container h1 {
            text-align: center;
            margin-bottom: 10px;
        }

        .register-container .subtitle {
            text-align: center;
            color: #64748b;
            margin-bottom: 25px;
        }

        .register-container label {
            display: block;
            margin: 15px 0 7px;
            font-weight: 600;
        }

        .register-container input {
            width: 100%;
            padding: 12px;
            border: 1px solid #cbd5e1;
            border-radius: 6px;
            box-sizing: border-box;
        }

        .register-container button {
            width: 100%;
            margin-top: 22px;
            border: none;
            cursor: pointer;
        }

        .message {
            padding: 12px;
            margin-bottom: 15px;
            border-radius: 6px;
        }

        .error {
            background: #fee2e2;
            color: #991b1b;
        }

        .success {
            background: #dcfce7;
            color: #166534;
        }

        .field-hint {
            display: block;
            margin-top: 6px;
            color: #64748b;
            font-size: 13px;
        }

        .register-footer {
            text-align: center;
            margin-top: 20px;
        }

        .password-wrap {
            position: relative;
        }

        .password-wrap input {
            padding-right: 48px !important;
        }

        .password-wrap .toggle-password {
            position: absolute;
            right: 6px;
            top: 50%;
            transform: translateY(-50%);
            width: auto !important;
            height: auto !important;
            margin: 0 !important;
            padding: 8px !important;
            border: none;
            border-radius: 6px;
            background: transparent !important;
            color: #64748b !important;
            cursor: pointer;
            box-shadow: none !important;
            line-height: 0;
        }

        .password-wrap .toggle-password:hover {
            color: #6d28d9 !important;
        }

        .toggle-password svg {
            width: 20px;
            height: 20px;
            display: block;
        }

        .toggle-password .icon-eye-off {
            display: none;
        }

        .toggle-password.showing .icon-eye {
            display: none;
        }

        .toggle-password.showing .icon-eye-off {
            display: block;
        }
    </style>
</head>
<body>

<?php $authKind = "register"; require __DIR__ . "/includes/auth_side.php"; ?>

<main class="register-container">
    <h1>Create Account</h1>
    <p class="subtitle">Join Regret Exchange and learn from experiences.</p>

    <?php if ($error !== ""): ?>
        <div class="message error">
            <?= htmlspecialchars($error) ?>
        </div>
    <?php endif; ?>

    <?php if ($success !== ""): ?>
        <div class="message success">
            <?= htmlspecialchars($success) ?>
        </div>
    <?php endif; ?>

    <form method="POST" action="register.php" enctype="multipart/form-data" data-validate>
        <?= csrf_field() ?>
        <label for="name">Full Name</label>
        <input
            type="text"
            id="name"
            name="name"
            value="<?= htmlspecialchars($name) ?>"
            maxlength="100"
            required
        >

        <label for="email">Email Address</label>
        <input
            type="email"
            id="email" data-validate-type="email"
            name="email"
            value="<?= htmlspecialchars($email) ?>"
            maxlength="150"
            required
        >

        <label for="password">Password</label>
        <div class="password-wrap">
            <input
            type="password"
            id="password" data-strength
            name="password"
            minlength="8"
            required
        >
            <button type="button" class="toggle-password" data-target="password"
                aria-label="Show password" title="Show password">
                <svg class="icon-eye" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
                <svg class="icon-eye-off" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19m-6.72-1.07a3 3 0 1 1-4.24-4.24"/><line x1="1" y1="1" x2="23" y2="23"/></svg>
            </button>
        </div>

        <label for="confirm_password">Confirm Password</label>
        <div class="password-wrap">
            <input
            type="password"
            id="confirm_password" data-match="password"
            name="confirm_password"
            minlength="8"
            required
        >
            <button type="button" class="toggle-password" data-target="confirm_password"
                aria-label="Show password" title="Show password">
                <svg class="icon-eye" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
                <svg class="icon-eye-off" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19m-6.72-1.07a3 3 0 1 1-4.24-4.24"/><line x1="1" y1="1" x2="23" y2="23"/></svg>
            </button>
        </div>
        <label for="profile_picture">Profile Picture (optional)</label>
        <input
            type="file"
            id="profile_picture" data-preview data-max-mb="2"
            name="profile_picture"
            accept="image/jpeg,image/png,image/webp"
        >
        <small class="field-hint">JPG, PNG or WEBP, up to 2 MB.</small>


        <button type="submit" class="button primary">
            Create Account
        </button>
    </form>

    <?php
        $googleText = "signup_with";
        require __DIR__ . "/includes/google_button.php";
    ?>

    <p class="register-footer">
        Already have an account?
        <a href="login.php">Login</a>
    </p>
</main>

</div>
<script src="js/auth.js"></script>


<script>
    // Show / Hide password
    document.querySelectorAll(".toggle-password").forEach(function (button) {
        button.addEventListener("click", function () {
            var input = document.getElementById(button.dataset.target);
            var show = input.type === "password";

            input.type = show ? "text" : "password";
            button.classList.toggle("showing", show);

            var label = show ? "Hide password" : "Show password";
            button.setAttribute("aria-label", label);
            button.title = label;
        });
    });
</script>

<script src="js/validation.js"></script>
</body>
</html>
<?php
$conn->close();
?>