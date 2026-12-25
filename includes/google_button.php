<?php
// The "Continue with Google" button (with the Google logo).
// Put this under a form:  require __DIR__ . "/includes/google_button.php";
// Optional before it:  $googleText = "signup_with";   (or "signin_with", "continue_with")

require_once __DIR__ . "/google_config.php";
require_once __DIR__ . "/csrf.php";

$googleText = $googleText ?? "continue_with";
$googleReady = GOOGLE_CLIENT_ID !== "";

// Generate a per-session nonce to prevent Google ID token replay
if ($googleReady && empty($_SESSION["google_nonce"])) {
    $_SESSION["google_nonce"] = bin2hex(random_bytes(16));
}
$googleNonce = $_SESSION["google_nonce"] ?? "";

// Same words that Google puts on its own button, so nothing changes later
$googleLabels = [
    "signup_with"   => "Sign up with Google",
    "signin_with"   => "Sign in with Google",
    "continue_with" => "Continue with Google",
];
$googleLabel = $googleLabels[$googleText] ?? "Continue with Google";
?>
<link
    rel="stylesheet"
    href="css/google-button.css?v=<?= @filemtime(__DIR__ . "/../css/google-button.css") ?: 1 ?>"
>

<div class="google-block">

    <div class="or-divider"><span>or</span></div>

    <?php if ($googleReady): ?>

        <div
            id="google-button"
            data-client-id="<?= htmlspecialchars(GOOGLE_CLIENT_ID) ?>"
            data-csrf="<?= htmlspecialchars(csrf_token()) ?>"
            data-nonce="<?= htmlspecialchars($googleNonce) ?>"
            data-text="<?= htmlspecialchars($googleText) ?>"
        >
            <!-- Shown at once, so the page never jumps while Google loads -->
            <div class="google-placeholder" aria-hidden="true">
                <svg viewBox="0 0 48 48" aria-hidden="true">
                    <path fill="#EA4335" d="M24 9.5c3.54 0 6.71 1.22 9.21 3.6l6.85-6.85C35.9 2.38 30.47 0 24 0 14.62 0 6.51 5.38 2.56 13.22l7.98 6.19C12.43 13.72 17.74 9.5 24 9.5z"/>
                    <path fill="#4285F4" d="M46.98 24.55c0-1.57-.15-3.09-.38-4.55H24v9.02h12.94c-.58 2.96-2.26 5.48-4.78 7.18l7.73 6c4.51-4.18 7.09-10.36 7.09-17.65z"/>
                    <path fill="#FBBC05" d="M10.53 28.59c-.48-1.45-.76-2.99-.76-4.59s.27-3.14.76-4.59l-7.98-6.19C.92 16.46 0 20.12 0 24c0 3.88.92 7.54 2.56 10.78l7.97-6.19z"/>
                    <path fill="#34A853" d="M24 48c6.48 0 11.93-2.13 15.89-5.81l-7.73-6c-2.15 1.45-4.92 2.3-8.16 2.3-6.26 0-11.57-4.22-13.47-9.91l-7.98 6.19C6.51 42.62 14.62 48 24 48z"/>
                </svg>
                <span><?= htmlspecialchars($googleLabel) ?></span>
            </div>
            <!-- Google draws its real button here, hidden until it is ready -->
            <div id="google-real"></div>
        </div>

        <p class="google-note" id="google-note" hidden>
            Google sign-in could not load. Check your internet and refresh the page.
        </p>

        <link rel="preconnect" href="https://accounts.google.com">
        <script src="https://accounts.google.com/gsi/client" async defer></script>
        <script src="js/google.js?v=<?= @filemtime(__DIR__ . "/../js/google.js") ?: 1 ?>"></script>

    <?php else: ?>

        <!-- Google is not set up yet: the button is shown but explains it -->
        <button type="button" class="google-fallback" id="google-fallback">
            <svg viewBox="0 0 48 48" aria-hidden="true">
                <path fill="#EA4335" d="M24 9.5c3.54 0 6.71 1.22 9.21 3.6l6.85-6.85C35.9 2.38 30.47 0 24 0 14.62 0 6.51 5.38 2.56 13.22l7.98 6.19C12.43 13.72 17.74 9.5 24 9.5z"/>
                <path fill="#4285F4" d="M46.98 24.55c0-1.57-.15-3.09-.38-4.55H24v9.02h12.94c-.58 2.96-2.26 5.48-4.78 7.18l7.73 6c4.51-4.18 7.09-10.36 7.09-17.65z"/>
                <path fill="#FBBC05" d="M10.53 28.59c-.48-1.45-.76-2.99-.76-4.59s.27-3.14.76-4.59l-7.98-6.19C.92 16.46 0 20.12 0 24c0 3.88.92 7.54 2.56 10.78l7.97-6.19z"/>
                <path fill="#34A853" d="M24 48c6.48 0 11.93-2.13 15.89-5.81l-7.73-6c-2.15 1.45-4.92 2.3-8.16 2.3-6.26 0-11.57-4.22-13.47-9.91l-7.98 6.19C6.51 42.62 14.62 48 24 48z"/>
            </svg>
            <span>Continue with Google</span>
        </button>

        <p class="google-note" id="google-note" hidden>
            Google sign-in is not set up yet. The site owner must add the
            Google Client ID in includes/google_config.php.
        </p>

        <script>
            document.getElementById("google-fallback").addEventListener("click", function () {
                document.getElementById("google-note").hidden = false;
            });
        </script>

    <?php endif; ?>

</div>