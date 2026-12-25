<?php
// Email (SMTP) and security secrets template.
// Copy to includes/mail_config.php (which is gitignored) and fill in real values.
//
// Gmail example:
//   1. Turn on 2-Step Verification in your Google account.
//   2. Google Account > Security > App passwords > create one.
//   3. Paste the 16-letter app password below (NOT your normal password).
//
// IMPORTANT: never commit real passwords or secrets to Git.

define("MAIL_HOST", getenv("MAIL_HOST") ?: "smtp.gmail.com");
define("MAIL_PORT", (int) (getenv("MAIL_PORT") ?: 587));
define("MAIL_USERNAME", getenv("MAIL_USERNAME") ?: "");
define("MAIL_PASSWORD", getenv("MAIL_PASSWORD") ?: "");
define("MAIL_FROM_NAME", getenv("MAIL_FROM_NAME") ?: "Regret Exchange Platform");

// Strong random secret used to HMAC password-reset and email-verification codes.
// Generate one with: php -r "echo bin2hex(random_bytes(32));"
define("APP_SECRET", getenv("APP_SECRET") ?: "CHANGE_ME_TO_A_64_CHAR_RANDOM_HEX_SECRET");
