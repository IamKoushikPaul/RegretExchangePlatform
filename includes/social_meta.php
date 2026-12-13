<?php
/*
 * Link preview (WhatsApp, Messenger, Facebook, X ...): shows the site logo
 * card instead of a random photo from the page.
 *
 * How to use: inside the head of a page, right after the title tag, add one
 * line that does require of includes/social_meta.php (see index.php).
 *
 * Optional, set before that line to change the text for one page:
 *   $socialTitle and $socialDescription
 */

$socialHost = $_SERVER["HTTP_HOST"] ?? "localhost";

// Keep only a safe host name (letters, digits, dot, dash, colon)
if (!preg_match('/^[A-Za-z0-9.\-:]+$/', $socialHost)) {
    $socialHost = "localhost";
}

$socialHttps = (!empty($_SERVER["HTTPS"]) && $_SERVER["HTTPS"] !== "off")
    || (($_SERVER["HTTP_X_FORWARDED_PROTO"] ?? "") === "https");

$socialDir = rtrim(str_replace("\\", "/", dirname($_SERVER["SCRIPT_NAME"] ?? "/")), "/");
$socialBase = ($socialHttps ? "https://" : "http://") . $socialHost . $socialDir;

$socialTitle = $socialTitle ?? "Regret Exchange | Learn and Grow";
$socialDescription = $socialDescription
    ?? "Share your regrets, learn from other people's experiences and grow together.";
$socialImage = $socialBase . "/images/og-image.png";
?>
    <meta name="description" content="<?= htmlspecialchars($socialDescription) ?>">

    <meta property="og:type" content="website">
    <meta property="og:site_name" content="Regret Exchange">
    <meta property="og:title" content="<?= htmlspecialchars($socialTitle) ?>">
    <meta property="og:description" content="<?= htmlspecialchars($socialDescription) ?>">
    <meta property="og:image" content="<?= htmlspecialchars($socialImage) ?>">
    <meta property="og:image:type" content="image/png">
    <meta property="og:image:width" content="1200">
    <meta property="og:image:height" content="630">
    <meta property="og:image:alt" content="Regret Exchange logo">

    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="<?= htmlspecialchars($socialTitle) ?>">
    <meta name="twitter:description" content="<?= htmlspecialchars($socialDescription) ?>">
    <meta name="twitter:image" content="<?= htmlspecialchars($socialImage) ?>">