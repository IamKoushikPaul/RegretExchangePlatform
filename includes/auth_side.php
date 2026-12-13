<?php
// Left panel + start of the split screen for the login / register /
// password pages. Set $authKind before including this file, and close
// the page with </div> after the form (</main>).

$authKind = $authKind ?? "login";

$authPanels = [
    "login" => [
        "Welcome back",
        "Log in to read real stories, share your own and help others learn.",
        ["Read real experiences", "Share what you learned", "Support others with a Helpful vote"],
    ],
    "register" => [
        "Join the community",
        "Create a free account and turn your regrets into lessons for others.",
        ["It takes less than a minute", "Share your story safely", "Your photo is optional"],
    ],
    "admin" => [
        "Admin area",
        "Manage stories, comments, users and reports from one place.",
        ["Review reported stories", "Manage users and categories", "Send announcements to everyone"],
    ],
    "forgot" => [
        "Forgot your password?",
        "No problem. We will send a 6-digit code to your email so you can choose a new one.",
        ["Enter your email", "Type the code we send", "Choose a new password"],
    ],
    "verify" => [
        "Check your email",
        "We sent a 6-digit code. It works for 10 minutes.",
        ["Look in your inbox", "Check Spam if you cannot find it", "You can ask for a new code"],
    ],
    "reset" => [
        "Almost done",
        "Your code is verified. Choose a strong new password for your account.",
        ["At least 8 characters", "Mix letters and numbers", "Do not share it with anyone"],
    ],
];

[$authTitle, $authText, $authPoints] = $authPanels[$authKind] ?? $authPanels["login"];
$authIsAdmin = $authKind === "admin";
?>
<?php require_once __DIR__ . "/dark_mode.php"; ?>
<?php
if (is_file(__DIR__ . "/lang_switch.php")) {
    require_once __DIR__ . "/lang_switch.php";
}
?>
<link
    rel="stylesheet"
    href="css/inner-pages.css?v=<?= @filemtime(__DIR__ . "/../css/inner-pages.css") ?: 1 ?>"
>
<link
    rel="stylesheet"
    href="css/auth.css?v=<?= @filemtime(__DIR__ . "/../css/auth.css") ?: 1 ?>"
>
<link
    rel="stylesheet"
    href="css/theme.css?v=<?= @filemtime(__DIR__ . "/../css/theme.css") ?: 1 ?>"
>

<div class="auth-page">
<?php require_once __DIR__ . "/bg_effects.php"; render_auth_bg(); ?>

    <aside class="auth-side <?= $authIsAdmin ? "admin" : "" ?>">

        <div class="auth-art" aria-hidden="true">
            <span class="blob b1"></span>
            <span class="blob b2"></span>
            <span class="blob b3"></span>
            <span class="dot"></span><span class="dot"></span><span class="dot"></span>
            <span class="dot"></span><span class="dot"></span><span class="dot"></span>
            <span class="dot"></span>
        </div>

        <div class="auth-floaters" aria-hidden="true">
            <div class="float-card fc1">
                <strong>Lesson learned</strong>
                Time is the one thing you cannot buy back.
            </div>
            <div class="float-card fc2">
                <strong>My advice</strong>
                Start today, not tomorrow.
            </div>
            <div class="float-card fc3">
                <strong>Helpful</strong>
                124 people felt this story helped them.
            </div>
        </div>

        <a class="auth-brand" href="index.php">Regret<span>Exchange</span></a>

        <div class="auth-copy">
            <h2><?= htmlspecialchars($authTitle) ?></h2>
            <p><?= htmlspecialchars($authText) ?></p>

            <ul>
                <?php foreach ($authPoints as $point): ?>
                    <li><?= htmlspecialchars($point) ?></li>
                <?php endforeach; ?>
            </ul>
        </div>

        <div>
            <div class="auth-quotes" aria-hidden="true">
                <blockquote>Every regret holds a lesson, if we share it.</blockquote>
                <blockquote>Share one mistake, save someone from making it.</blockquote>
                <blockquote>Learning is not about being perfect. It is about growing.</blockquote>
            </div>

            <a class="auth-back" href="index.php">Back to home</a>
        </div>

    </aside>