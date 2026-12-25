<?php
require_once __DIR__ . "/includes/session.php";
start_secure_session();

// Logged-in users go straight to their dashboard
if (isset($_SESSION["user_id"])) {
    header("Location: dashboard.php");
    exit;
}

require_once __DIR__ . "/includes/database.php";

// ---------- Optional photos ----------
// Put your own photos in the "images" folder. If a photo is missing,
// the page still looks good with the animated design.
//   images/hero.jpg                       (big background of the top section)
//   images/about.jpg                      (photo next to the About text)
//   images/categories/education.jpg       (one per category, lower case name)
function photo_url(string $path): ?string
{
    return file_exists(__DIR__ . "/" . $path) ? $path : null;
}

$heroPhoto  = photo_url("images/hero.jpg");
$aboutPhoto = photo_url("images/about.jpg");

// ---------- People shown in the "About" area ----------
// Change the names and details here. Put each photo in the "images" folder
// with the same file name as written below. If a photo is missing, the
// first letter of the name is shown instead.
$teamMembers = [
    [
        "name"       => "Koushik Paul",
        "department" => "CSE",
        "id"         => "41240202205",
        "email"      => "koushik2005paul@gmail.com",
        "photo"      => "images/team/member1.jpg",
        "profile"    => "https://www.linkedin.com/in/imkoushikpaul2005/",   // optional: link to this person's profile (https://...)
    ],
    [
        "name"       => "Mustasim Fuad",
        "department" => "CSE",
        "id"         => "41240202317",
        "email"      => "mustasimfuad14@example.com",
        "photo"      => "images/team/member2.jpg",
        "profile"    => "https://www.linkedin.com/in/mustasimfuad2005/",   // optional: link to this person's profile (https://...)
    ],
];

$advisors = [
    [
        "name"  => "Md. Delwar Shahadat Deepu LECTURER",
        "email" => "deepu@nub.ac.bd",
        "photo" => "images/advisors/advisor1.jpg",
        // Put the advisor's profile link here (university page, LinkedIn, ...).
        // While it is empty, no button is shown.
        "profile" => "https://nub.ac.bd/academics/faculty/2f9fee77-e1db-4baa-a4c9-85f47693c6c9",
    ],
];

// Draws one person card: photo (or first letter), name, and the details
// that exist for that person (department, ID, email)
function person_card(array $person, int $index, string $badge): string
{
    $name  = htmlspecialchars($person["name"]);
    $delay = ($index % 4) * 0.1;
    $photo = photo_url($person["photo"]);

    if ($photo) {
        $avatar = '<img class="person-photo" src="' . htmlspecialchars($photo)
            . '" alt="' . $name . '">';
    } else {
        $initial = htmlspecialchars(
            mb_strtoupper(mb_substr($person["name"], 0, 1))
        );
        $avatar = '<span class="person-photo person-initial">' . $initial . '</span>';
    }

    $rows = "";

    if (!empty($person["department"])) {
        $rows .= '<li><strong>Department</strong>'
            . htmlspecialchars($person["department"]) . '</li>';
    }

    if (!empty($person["id"])) {
        $rows .= '<li><strong>ID</strong>'
            . htmlspecialchars($person["id"]) . '</li>';
    }

    if (!empty($person["email"])) {
        $email = htmlspecialchars($person["email"]);
        $rows .= '<li><strong>Email</strong>'
            . '<a href="mailto:' . $email . '">' . $email . '</a></li>';
    }

    // Optional profile link (only normal http / https links are allowed)
    $profileButton = "";
    $profile = trim($person["profile"] ?? "");

    if ($profile !== "" && preg_match('~^https?://~i', $profile)) {
        $profileButton = '<a class="person-profile" href="' . htmlspecialchars($profile)
            . '" target="_blank" rel="noopener noreferrer">View profile &rarr;</a>';
    }

    return '<article class="person-card reveal" style="--d: ' . $delay . 's;">'
        . '<div class="person-avatar">' . $avatar . '</div>'
        . '<h3>' . $name . '</h3>'
        . '<span class="person-role">' . htmlspecialchars($badge) . '</span>'
        . '<ul class="person-info">' . $rows . '</ul>'
        . $profileButton
        . '</article>';
}

// ---------- Data ----------
$categories = $conn->query("
    SELECT category_id, category_name
    FROM categories
    ORDER BY category_id ASC
");

$regrets = $conn->query("
    SELECT r.regret_id, r.title, r.lesson, c.category_name
    FROM regrets r
    JOIN categories c ON r.category_id = c.category_id
    WHERE r.status = 'published'
    ORDER BY r.created_at DESC
    LIMIT 6
");

// Numbers for the counter strip
$statStories = (int) $conn->query(
    "SELECT COUNT(*) AS c FROM regrets WHERE status = 'published'"
)->fetch_assoc()["c"];

$statMembers = (int) $conn->query(
    "SELECT COUNT(*) AS c FROM users WHERE status = 'active'"
)->fetch_assoc()["c"];

$statSupports = (int) $conn->query(
    "SELECT COUNT(*) AS c FROM supports"
)->fetch_assoc()["c"];

// Where the "Share Your Regret" buttons should go (guests only; logged-in users redirect above)
$shareLink = "register.php";
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Regret Exchange | Learn and Grow</title>
    <?php require __DIR__ . "/includes/social_meta.php"; ?>
    <link rel="stylesheet" href="css/style.css">

    <!-- Turn on scroll animations only when JavaScript works -->
    <script>document.documentElement.classList.add("js");</script>

    <style>
        /* =========================================================
           1. HERO: live animated background (+ optional photo)
           ========================================================= */
        .hero {
            position: relative;
            background: transparent;
        }

        /* Optional photo behind the hero text, slowly zooming */
        .hero.has-photo {
            overflow: hidden;
            isolation: isolate;
        }

        .hero.has-photo::before {
            content: "";
            position: absolute;
            inset: 0;
            z-index: 0;
            background:
                linear-gradient(rgba(238, 242, 255, 0.82), rgba(248, 250, 252, 0.88)),
                var(--hero-photo) center / cover no-repeat;
            animation: heroZoom 24s ease-in-out infinite alternate;
        }

        .hero > * {
            position: relative;
            z-index: 1;
        }

        /* ---------- Full-page live background (stays while you scroll) ---------- */
        .page-bg {
            position: fixed;
            inset: 0;
            z-index: -1;
            overflow: hidden;
            pointer-events: none;
            background: linear-gradient(
                120deg, #f5f3ff, #ede9fe, #f5f3ff, #e0f2fe, #f5f3ff
            );
            background-size: 300% 300%;
            animation: heroGradient 16s ease infinite;
        }

        .page-bg .blob {
            position: absolute;
            border-radius: 50%;
            filter: blur(70px);
            opacity: 0.75;
        }

        .page-bg .b1 {
            width: 40vw; height: 40vw; max-width: 520px; max-height: 520px;
            top: -8%; left: -8%;
            background: rgba(124, 58, 237, 0.40);
            animation: blobFloat1 18s ease-in-out infinite alternate;
        }

        .page-bg .b2 {
            width: 34vw; height: 34vw; max-width: 450px; max-height: 450px;
            top: 30%; right: -8%;
            background: rgba(236, 72, 153, 0.22);
            animation: blobFloat2 22s ease-in-out infinite alternate;
        }

        .page-bg .b3 {
            width: 36vw; height: 36vw; max-width: 480px; max-height: 480px;
            bottom: -12%; left: 25%;
            background: rgba(192, 132, 252, 0.32);
            animation: blobFloat3 20s ease-in-out infinite alternate;
        }

        .page-bg .b4 {
            width: 28vw; height: 28vw; max-width: 380px; max-height: 380px;
            top: 55%; left: -6%;
            background: rgba(167, 139, 250, 0.30);
            animation: blobFloat2 26s ease-in-out infinite alternate-reverse;
        }

        .page-bg .dot {
            position: absolute;
            bottom: -20px;
            border-radius: 50%;
            background: rgba(124, 58, 237, 0.35);
            animation: dotRise linear infinite;
        }

        /* Let the live background show through the page sections */
        .recent-section {
            background: rgba(241, 245, 249, 0.55);
        }

        .about-section {
            background: rgba(255, 255, 255, 0.55);
        }

        @keyframes heroGradient {
            0%   { background-position: 0% 50%; }
            50%  { background-position: 100% 50%; }
            100% { background-position: 0% 50%; }
        }

        @keyframes heroZoom {
            from { transform: scale(1); }
            to   { transform: scale(1.12); }
        }

        @keyframes blobFloat1 {
            from { transform: translate(0, 0) scale(1); }
            to   { transform: translate(140px, 90px) scale(1.2); }
        }

        @keyframes blobFloat2 {
            from { transform: translate(0, 0) scale(1.1); }
            to   { transform: translate(-150px, 70px) scale(0.9); }
        }

        @keyframes blobFloat3 {
            from { transform: translate(0, 0) scale(1); }
            to   { transform: translate(-120px, -80px) scale(1.25); }
        }

        @keyframes dotRise {
            0%   { transform: translateY(0) scale(0.6); opacity: 0; }
            15%  { opacity: 0.8; }
            100% { transform: translateY(-115vh) scale(1.2); opacity: 0; }
        }

        @keyframes heroTextIn {
            from { opacity: 0; transform: translateY(28px); }
            to   { opacity: 1; transform: translateY(0); }
        }

        .hero .eyebrow      { animation: heroTextIn 0.7s ease 0.10s backwards; }
        .hero h1            { animation: heroTextIn 0.7s ease 0.30s backwards; }
        .hero .hero-text    { animation: heroTextIn 0.7s ease 0.50s backwards; }
        .hero .hero-buttons { animation: heroTextIn 0.7s ease 0.70s backwards; }

        .hero .button {
            transition: transform 0.2s ease, box-shadow 0.2s ease;
        }

        .hero .button:hover {
            transform: translateY(-3px);
            box-shadow: 0 10px 22px rgba(109, 40, 217, 0.25);
        }

        /* =========================================================
           2. SCROLL REVEAL: things fade in when you scroll to them
           ========================================================= */
        .js .reveal {
            opacity: 0;
            transform: translateY(34px);
            transition: opacity 0.7s ease, transform 0.7s ease;
            transition-delay: var(--d, 0s);
        }

        .js .reveal.visible {
            opacity: 1;
            transform: translateY(0);
        }

        /* =========================================================
           3. COUNTER STRIP
           ========================================================= */
        .stats-strip {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 20px;
            max-width: 900px;
            margin: -45px auto 0;
            padding: 0 20px;
            position: relative;
            z-index: 2;
        }

        .stat-box {
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 14px;
            padding: 22px 16px;
            text-align: center;
            box-shadow: 0 10px 30px rgba(15, 23, 42, 0.08);
        }

        .stat-box strong {
            display: block;
            font-size: 34px;
            color: #6d28d9;
            line-height: 1.2;
        }

        .stat-box span {
            color: #64748b;
            font-size: 14px;
        }

        /* =========================================================
           4. HOW IT WORKS
           ========================================================= */
        .steps-grid {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 22px;
        }

        .step-card {
            position: relative;
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 16px;
            padding: 34px 24px 28px;
            text-align: center;
            transition: transform 0.2s, box-shadow 0.2s;
        }

        .step-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 14px 30px rgba(15, 23, 42, 0.1);
        }

        .step-number {
            position: absolute;
            top: -16px;
            left: 50%;
            transform: translateX(-50%);
            width: 34px;
            height: 34px;
            line-height: 34px;
            border-radius: 50%;
            background: #7c3aed;
            color: #ffffff;
            font-weight: 800;
            box-shadow: 0 6px 14px rgba(124, 58, 237, 0.4);
        }

        .step-icon {
            display: inline-block;
            font-size: 44px;
            margin-bottom: 12px;
            animation: bob 3.2s ease-in-out infinite;
        }

        .step-card:nth-child(2) .step-icon { animation-delay: 0.4s; }
        .step-card:nth-child(3) .step-icon { animation-delay: 0.8s; }

        @keyframes bob {
            0%, 100% { transform: translateY(0); }
            50%      { transform: translateY(-8px); }
        }

        .step-card h3 {
            margin-bottom: 8px;
        }

        .step-card p {
            color: #64748b;
            font-size: 15px;
        }

        /* =========================================================
           5. CATEGORY CARDS (icon + optional photo)
           ========================================================= */
        .category-card {
            position: relative;
            overflow: hidden;
        }

        .category-card .cat-photo {
            height: 110px;
            margin: -24px -24px 16px;
            background-size: cover;
            background-position: center;
            transition: transform 0.5s ease;
        }

        .category-card:hover .cat-photo {
            transform: scale(1.1);
        }

        /* Coloured line that grows across the top when you hover */
        .category-card::before {
            content: "";
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 4px;
            background: linear-gradient(90deg, #7c3aed, #c084fc);
            transform: scaleX(0);
            transform-origin: left;
            transition: transform 0.35s ease;
        }

        .category-card:hover::before {
            transform: scaleX(1);
        }

        /* =========================================================
           6. ABOUT (text + optional photo)
           ========================================================= */
        .about-section {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 50px;
            align-items: center;
            text-align: left;
            padding: 80px 7%;
        }

        .about-section > p:last-child,
        .about-text > p:last-child {
            margin: 0;
            max-width: none;
            color: #64748b;
        }

        .about-visual {
            position: relative;
            min-height: 300px;
            border-radius: 20px;
            overflow: hidden;
            background: linear-gradient(135deg, #7c3aed, #a855f7, #c084fc);
            background-size: 200% 200%;
            animation: heroGradient 10s ease infinite;
            box-shadow: 0 20px 40px rgba(124, 58, 237, 0.25);
        }

        .about-visual img {
            position: absolute;
            inset: 0;
            width: 100%;
            height: 100%;
            object-fit: cover;
        }

        .about-visual .about-emoji {
            position: absolute;
            inset: 0;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 96px;
            animation: bob 4s ease-in-out infinite;
        }

        .about-visual .float-badge {
            position: absolute;
            padding: 8px 14px;
            border-radius: 30px;
            background: rgba(255, 255, 255, 0.92);
            color: #5b21b6;
            font-size: 13px;
            font-weight: 700;
            box-shadow: 0 6px 16px rgba(15, 23, 42, 0.15);
            animation: bob 3.5s ease-in-out infinite;
        }

        .about-visual .fb1 { top: 18px; left: 18px; }
        .about-visual .fb2 { bottom: 24px; right: 18px; animation-delay: 1s; }

        /* ---- 6a. About: animated background, nicer text, illustrated scene ---- */
        .about-section {
            position: relative;
            overflow: hidden;
            isolation: isolate;
        }

        /* soft colour clouds that drift slowly behind everything */
        .about-bg {
            position: absolute;
            inset: 0;
            z-index: -1;
            pointer-events: none;
        }

        .about-bg .orb {
            position: absolute;
            border-radius: 50%;
            filter: blur(60px);
            opacity: 0.55;
        }

        .about-bg .o1 { width: 360px; height: 360px; left: -90px;  top: -80px;    background: #c4b5fd; animation: aboutDrift1 16s ease-in-out infinite; }
        .about-bg .o2 { width: 320px; height: 320px; right: 8%;     bottom: -110px; background: #f0abfc; animation: aboutDrift2 19s ease-in-out infinite; }
        .about-bg .o3 { width: 240px; height: 240px; left: 42%;     top: 30%;       background: #a5b4fc; opacity: 0.4; animation: aboutDrift3 22s ease-in-out infinite; }

        /* tiny dots floating upward */
        .about-bg .spark {
            position: absolute;
            bottom: -20px;
            width: 8px;
            height: 8px;
            border-radius: 50%;
            background: rgba(124, 58, 237, 0.35);
            animation: aboutRise 12s linear infinite;
        }

        .about-bg .s1 { left: 6%;  animation-duration: 13s; }
        .about-bg .s2 { left: 20%; width: 5px; height: 5px; animation-duration: 10s; animation-delay: 3s; }
        .about-bg .s3 { left: 38%; animation-duration: 15s; animation-delay: 6s; }
        .about-bg .s4 { left: 55%; width: 6px; height: 6px; animation-duration: 11s; animation-delay: 1s; }
        .about-bg .s5 { left: 72%; animation-duration: 14s; animation-delay: 4s; }
        .about-bg .s6 { left: 90%; width: 5px; height: 5px; animation-duration: 12s; animation-delay: 7s; }

        @keyframes aboutDrift1 { 0%,100% { transform: translate(0,0); }      50% { transform: translate(70px, 50px); } }
        @keyframes aboutDrift2 { 0%,100% { transform: translate(0,0); }      50% { transform: translate(-80px,-40px); } }
        @keyframes aboutDrift3 { 0%,100% { transform: translate(0,0) scale(1); } 50% { transform: translate(-50px, 40px) scale(1.2); } }
        @keyframes aboutRise {
            0%   { transform: translateY(0);       opacity: 0; }
            15%  { opacity: 1; }
            100% { transform: translateY(-460px);  opacity: 0; }
        }

        /* text */
        .about-text h2 {
            font-size: clamp(30px, 4vw, 44px);
            line-height: 1.15;
            margin: 6px 0 18px;
        }

        .about-text h2 .grad {
            background: linear-gradient(90deg, #7c3aed, #c026d3, #7c3aed);
            background-size: 200% 100%;
            -webkit-background-clip: text;
            background-clip: text;
            -webkit-text-fill-color: transparent;
            color: transparent;
            animation: aboutShine 6s linear infinite;
        }

        @keyframes aboutShine {
            from { background-position: 0% 0; }
            to   { background-position: 200% 0; }
        }

        .about-text .about-lead {
            font-size: 17px;
            line-height: 1.8;
            color: #475569;
            max-width: 540px;
        }

        .about-points {
            list-style: none;
            display: grid;
            gap: 14px;
            margin-top: 26px;
            max-width: 540px;
        }

        .about-points li {
            display: flex;
            align-items: flex-start;
            gap: 14px;
            padding: 14px 16px;
            border-radius: 16px;
            background: rgba(255, 255, 255, 0.65);
            border: 1px solid rgba(124, 58, 237, 0.14);
            box-shadow: 0 6px 18px rgba(124, 58, 237, 0.08);
            transition: transform 0.25s ease, box-shadow 0.25s ease;
        }

        .about-points li:hover {
            transform: translateX(6px);
            box-shadow: 0 10px 24px rgba(124, 58, 237, 0.16);
        }

        .about-points .pt-icon {
            flex: none;
            display: grid;
            place-items: center;
            width: 40px;
            height: 40px;
            border-radius: 12px;
            background: linear-gradient(135deg, #7c3aed, #c026d3);
            font-size: 19px;
        }

        .about-points strong {
            display: block;
            font-size: 15px;
            color: #1e1b3a;
        }

        .about-points span.pt-text {
            display: block;
            font-size: 14px;
            line-height: 1.55;
            color: #64748b;
        }

        /* illustrated scene (used when images/about.jpg is missing) */
        .about-scene {
            position: absolute;
            inset: 0;
            width: 100%;
            height: 100%;
        }

        .about-visual { min-height: 380px; }

        .scene-sun-glow { transform-origin: 470px 120px; animation: sceneGlow 5s ease-in-out infinite; }
        .scene-cloud-a  { animation: sceneCloud 26s linear infinite; }
        .scene-cloud-b  { animation: sceneCloud 38s linear infinite; animation-delay: -16s; }
        .scene-stem     { stroke-dasharray: 150; stroke-dashoffset: 150; animation: sceneGrow 2.2s ease-out 0.4s forwards; }
        .scene-plant    { transform-origin: 300px 330px; animation: sceneSway 6s ease-in-out 2.6s infinite; }
        .scene-leaf-l   { transform-origin: 300px 262px; transform: scale(0); animation: sceneLeaf 1s cubic-bezier(.3,1.5,.5,1) 2s forwards; }
        .scene-leaf-r   { transform-origin: 300px 250px; transform: scale(0); animation: sceneLeaf 1s cubic-bezier(.3,1.5,.5,1) 2.4s forwards; }
        .scene-leaf-t   { transform-origin: 300px 232px; transform: scale(0); animation: sceneLeaf 1s cubic-bezier(.3,1.5,.5,1) 2.8s forwards; }
        .scene-fly      { animation: sceneFly 9s ease-in-out infinite; }
        .scene-fly.f2   { animation-duration: 11s; animation-delay: -4s; }
        .scene-fly.f3   { animation-duration: 13s; animation-delay: -7s; }
        .scene-twinkle  { animation: sceneTwinkle 3s ease-in-out infinite; }
        .scene-twinkle.t2 { animation-delay: 1s; }
        .scene-twinkle.t3 { animation-delay: 2s; }

        @keyframes sceneGlow    { 0%,100% { transform: scale(1);   opacity: 0.55; } 50% { transform: scale(1.18); opacity: 0.85; } }
        @keyframes sceneCloud   { from { transform: translateX(-160px); } to { transform: translateX(700px); } }
        @keyframes sceneGrow    { to { stroke-dashoffset: 0; } }
        @keyframes sceneLeaf    { to { transform: scale(1); } }
        @keyframes sceneSway    { 0%,100% { transform: rotate(-2deg); } 50% { transform: rotate(2deg); } }
        @keyframes sceneFly     { 0%,100% { transform: translate(0,0); opacity: 0.4; } 50% { transform: translate(24px,-34px); opacity: 1; } }
        @keyframes sceneTwinkle { 0%,100% { opacity: 0.15; } 50% { opacity: 1; } }

        html[data-theme="dark"] .about-bg .orb { opacity: 0.22; }
        html[data-theme="dark"] .about-text .about-lead { color: #a097b4; }
        html[data-theme="dark"] .about-points li { background: rgba(27, 23, 36, 0.7); border-color: #3b334d; }
        html[data-theme="dark"] .about-points strong { color: #ece8f7; }
        html[data-theme="dark"] .about-points span.pt-text { color: #a097b4; }

        @media (max-width: 800px) {
            .about-visual { min-height: 300px; }
        }

        @media (prefers-reduced-motion: reduce) {
            .about-bg .orb, .about-bg .spark, .about-text h2 .grad,
            .about-scene * { animation: none !important; }
            .about-bg .spark { display: none; }
            .scene-stem { stroke-dashoffset: 0; }
            .scene-leaf-l, .scene-leaf-r, .scene-leaf-t { transform: scale(1); }
        }

        /* =========================================================
           6b. PEOPLE: team and advisors (name, role, details, photo)
           ========================================================= */
        .people-section {
            padding: 20px 7% 70px;
        }

        .people-group + .people-group {
            margin-top: 55px;
        }

        .people-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(240px, 340px));
            justify-content: center;
            gap: 22px;
            max-width: 1000px;
            margin: 0 auto;
        }

        .person-card {
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 18px;
            padding: 30px 22px 26px;
            text-align: center;
            transition: transform 0.25s ease, box-shadow 0.25s ease;
        }

        .person-card:hover {
            transform: translateY(-6px);
            box-shadow: 0 16px 34px rgba(15, 23, 42, 0.12);
        }

        .person-avatar {
            position: relative;
            width: 128px;
            height: 128px;
            margin: 0 auto 18px;
            border-radius: 50%;
            padding: 4px;
            background: linear-gradient(135deg, #7c3aed, #a855f7, #c084fc);
            background-size: 200% 200%;
            animation: heroGradient 6s ease infinite;
        }

        .person-photo {
            display: block;
            width: 100%;
            height: 100%;
            border-radius: 50%;
            object-fit: cover;
            border: 4px solid #ffffff;
            background: #ffffff;
            transition: transform 0.4s ease;
        }

        .person-card:hover .person-photo {
            transform: scale(1.06);
        }

        .person-initial {
            display: flex;
            align-items: center;
            justify-content: center;
            background: #f5f3ff;
            color: #6d28d9;
            font-size: 44px;
            font-weight: 800;
        }

        .person-card h3 {
            margin-bottom: 6px;
        }

        .person-role {
            display: inline-block;
            margin-bottom: 12px;
            padding: 4px 12px;
            border-radius: 20px;
            background: #f5f3ff;
            color: #6d28d9;
            font-size: 12px;
            font-weight: 700;
        }

        .person-info {
            list-style: none;
            margin: 0;
            padding: 0;
            text-align: left;
        }

        .person-info li {
            padding: 9px 0;
            border-top: 1px solid #eef2f7;
            color: #334155;
            font-size: 14px;
            overflow-wrap: anywhere;
        }

        .person-info li strong {
            display: block;
            color: #94a3b8;
            font-size: 11px;
            font-weight: 700;
            letter-spacing: 1px;
            text-transform: uppercase;
        }

        .person-info a {
            color: #6d28d9;
        }

        .person-info a:hover {
            text-decoration: underline;
        }

        /* "View profile" button under the details */
        .person-profile {
            display: inline-block;
            margin-top: 16px;
            padding: 10px 24px;
            border-radius: 999px;
            background: linear-gradient(135deg, #7c3aed, #a855f7);
            color: #ffffff;
            font-size: 14px;
            font-weight: 600;
            text-decoration: none;
            box-shadow: 0 8px 18px rgba(124, 58, 237, 0.3);
            transition: transform 0.25s ease, box-shadow 0.25s ease;
        }

        .person-profile:hover {
            transform: translateY(-3px);
            box-shadow: 0 14px 26px rgba(124, 58, 237, 0.42);
        }

        /* =========================================================
           7. CALL TO ACTION BANNER
           ========================================================= */
        .cta-section {
            position: relative;
            overflow: hidden;
            isolation: isolate;
            margin: 0 7% 75px;
            padding: 80px 25px;
            text-align: center;
            border-radius: 28px;
            color: #ffffff;
            background: linear-gradient(120deg, #4c1d95, #7c3aed, #c026d3, #6d28d9);
            background-size: 300% 300%;
            animation: heroGradient 12s ease infinite;
            box-shadow: 0 30px 60px rgba(91, 33, 182, 0.35);
        }

        /* slowly turning beam of light behind the content */
        .cta-section::before {
            content: "";
            position: absolute;
            left: 50%;
            top: 50%;
            width: 900px;
            height: 900px;
            margin: -450px 0 0 -450px;
            z-index: -2;
            background: conic-gradient(from 0deg,
                transparent 0deg, rgba(255, 255, 255, 0.18) 40deg, transparent 90deg,
                transparent 180deg, rgba(255, 192, 255, 0.18) 220deg, transparent 270deg);
            animation: ctaSpin 22s linear infinite;
        }

        /* thin glowing frame */
        .cta-section::after {
            content: "";
            position: absolute;
            inset: 10px;
            z-index: -1;
            border-radius: 20px;
            border: 1px solid rgba(255, 255, 255, 0.28);
            pointer-events: none;
        }

        .cta-bg { position: absolute; inset: 0; z-index: -1; pointer-events: none; }

        .cta-bg .glow {
            position: absolute;
            border-radius: 50%;
            filter: blur(50px);
        }

        .cta-bg .g1 { width: 280px; height: 280px; left: -60px;  top: -70px;    background: rgba(244, 114, 182, 0.55); animation: aboutDrift1 14s ease-in-out infinite; }
        .cta-bg .g2 { width: 300px; height: 300px; right: -70px; bottom: -90px; background: rgba(129, 140, 248, 0.55); animation: aboutDrift2 17s ease-in-out infinite; }

        /* outlined rings that breathe */
        .cta-bg .ring {
            position: absolute;
            border-radius: 50%;
            border: 2px solid rgba(255, 255, 255, 0.35);
            animation: ctaRing 6s ease-in-out infinite;
        }

        .cta-bg .r1 { width: 90px;  height: 90px;  left: 8%;  bottom: 18%; }
        .cta-bg .r2 { width: 60px;  height: 60px;  right: 11%; top: 16%;   animation-delay: 2s; }
        .cta-bg .r3 { width: 130px; height: 130px; right: 20%; bottom: -40px; animation-delay: 4s; border-width: 1px; }

        /* four-point twinkling stars */
        .cta-bg .star {
            position: absolute;
            width: 18px;
            height: 18px;
            background: #ffffff;
            clip-path: polygon(50% 0, 62% 38%, 100% 50%, 62% 62%, 50% 100%, 38% 62%, 0 50%, 38% 38%);
            animation: ctaTwinkle 3.2s ease-in-out infinite;
        }

        .cta-bg .st1 { left: 14%;  top: 22%; }
        .cta-bg .st2 { left: 30%;  top: 70%; width: 12px; height: 12px; animation-delay: 1s; }
        .cta-bg .st3 { right: 26%; top: 24%; width: 14px; height: 14px; animation-delay: 1.8s; }
        .cta-bg .st4 { right: 9%;  top: 56%; animation-delay: 0.6s; }
        .cta-bg .st5 { left: 6%;   top: 56%; width: 10px; height: 10px; animation-delay: 2.4s; }

        /* confetti dots rising */
        .cta-bg .dot {
            position: absolute;
            bottom: -16px;
            width: 7px;
            height: 7px;
            border-radius: 50%;
            background: rgba(255, 255, 255, 0.7);
            animation: aboutRise 9s linear infinite;
        }

        .cta-bg .d1 { left: 12%; animation-duration: 10s; }
        .cta-bg .d2 { left: 27%; width: 5px; height: 5px; animation-duration: 8s;  animation-delay: 2s; }
        .cta-bg .d3 { left: 44%; animation-duration: 11s; animation-delay: 4s; }
        .cta-bg .d4 { left: 61%; width: 5px; height: 5px; animation-duration: 9s;  animation-delay: 1s; }
        .cta-bg .d5 { left: 78%; animation-duration: 12s; animation-delay: 5s; }
        .cta-bg .d6 { left: 92%; width: 6px; height: 6px; animation-duration: 10s; animation-delay: 3s; }

        .cta-section .cta-eyebrow {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            margin: 0 0 18px;
            padding: 7px 16px;
            border-radius: 999px;
            background: rgba(255, 255, 255, 0.16);
            border: 1px solid rgba(255, 255, 255, 0.32);
            -webkit-backdrop-filter: blur(6px);
            backdrop-filter: blur(6px);
            font-size: 12px;
            font-weight: 700;
            letter-spacing: 0.16em;
            opacity: 1;
        }

        .cta-section h2 {
            font-size: clamp(30px, 4.6vw, 50px);
            line-height: 1.12;
            margin-bottom: 14px;
            text-shadow: 0 6px 24px rgba(40, 10, 90, 0.35);
        }

        .cta-section h2 .hl {
            background: linear-gradient(90deg, #fde68a, #fbcfe8, #fde68a);
            background-size: 200% 100%;
            -webkit-background-clip: text;
            background-clip: text;
            -webkit-text-fill-color: transparent;
            color: transparent;
            text-shadow: none;
            animation: aboutShine 5s linear infinite;
        }

        .cta-section p {
            max-width: 560px;
            margin: 0 auto 32px;
            font-size: 18px;
            line-height: 1.7;
            opacity: 0.94;
        }

        .cta-section .button {
            position: relative;
            overflow: hidden;
            display: inline-flex;
            align-items: center;
            gap: 12px;
            padding: 16px 34px;
            border-radius: 999px;
            background: #ffffff;
            color: #5b21b6;
            font-size: 17px;
            font-weight: 700;
            animation: ctaPulse 2.6s ease-out infinite;
            transition: transform 0.25s ease, box-shadow 0.25s ease;
        }

        /* light that sweeps across the button */
        .cta-section .button::before {
            content: "";
            position: absolute;
            top: 0;
            left: -80%;
            width: 50%;
            height: 100%;
            background: linear-gradient(100deg, transparent, rgba(167, 139, 250, 0.45), transparent);
            transform: skewX(-20deg);
            animation: ctaSweep 3.4s ease-in-out infinite;
        }

        .cta-section .button .arrow {
            display: inline-block;
            transition: transform 0.25s ease;
            animation: ctaNudge 1.6s ease-in-out infinite;
        }

        .cta-section .button:hover {
            transform: translateY(-4px) scale(1.04);
            box-shadow: 0 16px 34px rgba(30, 10, 80, 0.4);
        }

        .cta-section .button:hover .arrow { animation: none; transform: translateX(6px); }

        .cta-section .cta-note {
            margin: 22px auto 0;
            font-size: 14px;
            opacity: 0.8;
        }

        @keyframes ctaSpin    { to { transform: rotate(360deg); } }
        @keyframes ctaRing    { 0%,100% { transform: scale(1); opacity: 0.5; } 50% { transform: scale(1.35); opacity: 1; } }
        @keyframes ctaTwinkle { 0%,100% { transform: scale(0.4) rotate(0deg); opacity: 0.25; } 50% { transform: scale(1.1) rotate(45deg); opacity: 1; } }
        @keyframes ctaPulse   { 0% { box-shadow: 0 0 0 0 rgba(255, 255, 255, 0.55); } 70%,100% { box-shadow: 0 0 0 22px rgba(255, 255, 255, 0); } }
        @keyframes ctaSweep   { 0%,55% { left: -80%; } 100% { left: 140%; } }
        @keyframes ctaNudge   { 0%,100% { transform: translateX(0); } 50% { transform: translateX(5px); } }

        @media (max-width: 600px) {
            .cta-section { padding: 60px 20px; }
            .cta-bg .r3 { display: none; }
        }

        @media (prefers-reduced-motion: reduce) {
            .cta-section::before,
            .cta-bg *,
            .cta-section h2 .hl,
            .cta-section .button,
            .cta-section .button::before,
            .cta-section .button .arrow { animation: none !important; }
            .cta-bg .dot { display: none; }
        }

        /* =========================================================
           Small screens
           ========================================================= */
        @media (max-width: 900px) {
            .steps-grid,
            .stats-strip {
                grid-template-columns: 1fr;
            }

            .stats-strip {
                margin-top: -30px;
            }

            .about-section {
                grid-template-columns: 1fr;
                gap: 30px;
            }
        }

        /* Respect people who turn animations off in their device */
        @media (prefers-reduced-motion: reduce) {
            .page-bg,
            .hero.has-photo::before,
            .page-bg .blob,
            .page-bg .dot,
            .hero .eyebrow,
            .hero h1,
            .hero .hero-text,
            .hero .hero-buttons,
            .step-icon,
            .about-visual,
            .about-visual .about-emoji,
            .about-visual .float-badge,
            .person-avatar,
            .cta-section {
                animation: none;
            }

            .page-bg .dot {
                display: none;
            }

            .js .reveal {
                opacity: 1;
                transform: none;
                transition: none;
            }
        }
    </style>
</head>
<body>

<div class="page-bg" aria-hidden="true">
    <span class="blob b1"></span>
    <span class="blob b2"></span>
    <span class="blob b3"></span>
    <span class="blob b4"></span>
</div>

<?php $showAbout = true; require __DIR__ . "/includes/navbar.php"; ?>

<main>

    <!-- ===================== HERO ===================== -->
    <section
        class="hero <?= $heroPhoto ? "has-photo" : "" ?>"
        <?php if ($heroPhoto): ?>
            style="--hero-photo: url('<?= htmlspecialchars($heroPhoto) ?>');"
        <?php endif; ?>
    >

        <p class="eyebrow">YOUR EXPERIENCE CAN HELP SOMEONE</p>

        <h1>Learn From Mistakes.<br>
            <span>Grow From Experiences.</span>
        </h1>

        <p class="hero-text">
            Share your regrets, discover valuable lessons,
            and help others avoid the same mistakes.
        </p>

        <div class="hero-buttons">
            <a href="<?= $shareLink ?>" class="button primary">
                Share Your Regret
            </a>
            <a href="regrets.php" class="button secondary">Explore Stories</a>
        </div>
    </section>

    <!-- ===================== COUNTERS ===================== -->
    <div class="stats-strip">
        <div class="stat-box reveal">
            <strong data-count="<?= $statStories ?>">0</strong>
            <span>Stories shared</span>
        </div>
        <div class="stat-box reveal" style="--d: 0.1s;">
            <strong data-count="<?= $statMembers ?>">0</strong>
            <span>Community members</span>
        </div>
        <div class="stat-box reveal" style="--d: 0.2s;">
            <strong data-count="<?= $statSupports ?>">0</strong>
            <span>Times people felt helped</span>
        </div>
    </div>

    <!-- ===================== HOW IT WORKS ===================== -->
    <section class="section" id="how">
        <div class="section-heading reveal">
            <p class="eyebrow">SIMPLE AND SAFE</p>
            <h2>How It Works</h2>
            <p>Three easy steps to turn a regret into a lesson.</p>
        </div>

        <div class="steps-grid">
            <div class="step-card reveal">
                <span class="step-number">1</span>
                <span class="step-icon">✍️</span>
                <h3>Share</h3>
                <p>Write what happened, what you regret and what you learned.</p>
            </div>

            <div class="step-card reveal" style="--d: 0.15s;">
                <span class="step-number">2</span>
                <span class="step-icon">📖</span>
                <h3>Learn</h3>
                <p>Read real stories from others and avoid the same mistakes.</p>
            </div>

            <div class="step-card reveal" style="--d: 0.3s;">
                <span class="step-number">3</span>
                <span class="step-icon">💜</span>
                <h3>Support</h3>
                <p>Comment and show support to stories that helped you.</p>
            </div>
        </div>
    </section>

    <!-- ===================== CATEGORIES ===================== -->
    <section class="section" id="categories" style="padding-top: 20px;">
        <div class="section-heading reveal">
            <p class="eyebrow">DISCOVER</p>
            <h2>Explore Categories</h2>
            <p>Find experiences related to your interests.</p>
        </div>

        <div class="category-grid">
            <?php if ($categories && $categories->num_rows > 0): ?>
                <?php $i = 0; ?>
                <?php while ($category = $categories->fetch_assoc()): ?>
                    <?php
                        $key = strtolower(trim($category["category_name"]));
                        $slug = preg_replace("/[^a-z0-9]+/", "-", $key);
                        $catPhoto = photo_url("images/categories/" . $slug . ".jpg");
                        $delay = ($i % 4) * 0.08;
                        $i++;
                    ?>
                    <a class="category-card reveal"
                       style="--d: <?= $delay ?>s;"
                       href="regrets.php?category=<?= (int) $category["category_id"] ?>">

                        <?php if ($catPhoto): ?>
                            <div
                                class="cat-photo"
                                style="background-image: url('<?= htmlspecialchars($catPhoto) ?>');"
                            ></div>
                        <?php endif; ?>

                        <h3><?= htmlspecialchars($category["category_name"]) ?></h3>
                        <span>Explore stories &rarr;</span>
                    </a>
                <?php endwhile; ?>
            <?php else: ?>
                <p>No categories available.</p>
            <?php endif; ?>
        </div>
    </section>

    <!-- ===================== RECENT REGRETS ===================== -->
    <section class="section recent-section" id="recent">
        <div class="section-heading reveal">
            <p class="eyebrow">COMMUNITY STORIES</p>
            <h2>Recent Regrets</h2>
            <p>Lessons shared by people in our community.</p>
        </div>

        <div class="regret-grid">
            <?php if ($regrets && $regrets->num_rows > 0): ?>
                <?php $j = 0; ?>
                <?php while ($regret = $regrets->fetch_assoc()): ?>
                    <article class="regret-card reveal"
                             style="--d: <?= ($j % 3) * 0.12 ?>s;">
                        <span class="category-label">
                            <?= htmlspecialchars($regret["category_name"]) ?>
                        </span>

                        <h3><?= htmlspecialchars($regret["title"]) ?></h3>

                        <p>
                            <?= htmlspecialchars(
                                mb_strimwidth($regret["lesson"], 0, 150, "...")
                            ) ?>
                        </p>

                        <a href="regret.php?id=<?= (int) $regret["regret_id"] ?>">
                            Read Story &rarr;
                        </a>
                    </article>
                    <?php $j++; ?>
                <?php endwhile; ?>
            <?php else: ?>
                <div class="empty-state reveal">
                    <h3>Our story collection is just beginning.</h3>
                    <p>Be among the first to share a lesson from your experience.</p>
                </div>
            <?php endif; ?>
        </div>
    </section>

    <!-- ===================== ABOUT ===================== -->
    <section class="about-section" id="about">
        <!-- animated background -->
        <div class="about-bg" aria-hidden="true">
            <span class="orb o1"></span>
            <span class="orb o2"></span>
            <span class="orb o3"></span>
            <span class="spark s1"></span>
            <span class="spark s2"></span>
            <span class="spark s3"></span>
            <span class="spark s4"></span>
            <span class="spark s5"></span>
            <span class="spark s6"></span>
        </div>

        <div class="about-text reveal">
            <p class="eyebrow">WHY REGRET EXCHANGE?</p>
            <h2>Turn Regret Into <span class="grad">Wisdom</span></h2>
            <p class="about-lead">
                Everyone carries a few “I wish I had known” moments.
                Here, those moments become lessons. Share what life taught you
                the hard way, and help someone else make a better choice.
            </p>

            <ul class="about-points">
                <li>
                    <span class="pt-icon" aria-hidden="true">✍️</span>
                    <div>
                        <strong>Share your story</strong>
                        <span class="pt-text">Write what happened and what you learned, in your own words.</span>
                    </div>
                </li>
                <li>
                    <span class="pt-icon" aria-hidden="true">💡</span>
                    <div>
                        <strong>Learn from others</strong>
                        <span class="pt-text">Read real experiences before you face the same decision.</span>
                    </div>
                </li>
                <li>
                    <span class="pt-icon" aria-hidden="true">🌱</span>
                    <div>
                        <strong>Grow together</strong>
                        <span class="pt-text">Support each other and turn every mistake into progress.</span>
                    </div>
                </li>
            </ul>
        </div>

        <div class="about-visual reveal" style="--d: 0.15s;">
            <?php if ($aboutPhoto): ?>
                <img
                    src="<?= htmlspecialchars($aboutPhoto) ?>"
                    alt="People sharing their experiences"
                >
            <?php else: ?>
                <svg class="about-scene" viewBox="0 0 600 420" preserveAspectRatio="xMidYMid slice" role="img" aria-label="A small plant growing on a hill at sunrise">
                    <defs>
                        <linearGradient id="scSky" x1="0" y1="0" x2="0" y2="1">
                            <stop offset="0"   stop-color="#6d28d9"/>
                            <stop offset="0.5" stop-color="#c084fc"/>
                            <stop offset="1"   stop-color="#fbcfe8"/>
                        </linearGradient>
                        <radialGradient id="scSun" cx="0.5" cy="0.5" r="0.5">
                            <stop offset="0"   stop-color="#fff7d6"/>
                            <stop offset="0.5" stop-color="#fde68a" stop-opacity="0.8"/>
                            <stop offset="1"   stop-color="#fde68a" stop-opacity="0"/>
                        </radialGradient>
                        <linearGradient id="scHill1" x1="0" y1="0" x2="0" y2="1">
                            <stop offset="0" stop-color="#8b5cf6"/>
                            <stop offset="1" stop-color="#6d28d9"/>
                        </linearGradient>
                        <linearGradient id="scHill2" x1="0" y1="0" x2="0" y2="1">
                            <stop offset="0" stop-color="#34d399"/>
                            <stop offset="1" stop-color="#059669"/>
                        </linearGradient>
                        <linearGradient id="scHill3" x1="0" y1="0" x2="0" y2="1">
                            <stop offset="0" stop-color="#22c55e"/>
                            <stop offset="1" stop-color="#15803d"/>
                        </linearGradient>
                        <linearGradient id="scLeaf" x1="0" y1="0" x2="1" y2="1">
                            <stop offset="0" stop-color="#bef264"/>
                            <stop offset="1" stop-color="#4ade80"/>
                        </linearGradient>
                    </defs>

                    <rect width="600" height="420" fill="url(#scSky)"/>

                    <!-- sun -->
                    <g class="scene-sun-glow"><circle cx="470" cy="120" r="110" fill="url(#scSun)"/></g>
                    <circle cx="470" cy="120" r="34" fill="#fff7d6"/>

                    <!-- stars -->
                    <g fill="#ffffff">
                        <circle class="scene-twinkle"    cx="90"  cy="60"  r="2.4"/>
                        <circle class="scene-twinkle t2" cx="200" cy="110" r="1.8"/>
                        <circle class="scene-twinkle t3" cx="330" cy="50"  r="2.2"/>
                        <circle class="scene-twinkle t2" cx="140" cy="170" r="1.6"/>
                    </g>

                    <!-- clouds -->
                    <g class="scene-cloud-a" fill="#ffffff" opacity="0.75">
                        <ellipse cx="0" cy="90" rx="46" ry="14"/><ellipse cx="22" cy="80" rx="28" ry="14"/><ellipse cx="-20" cy="82" rx="22" ry="11"/>
                    </g>
                    <g class="scene-cloud-b" fill="#ffffff" opacity="0.55">
                        <ellipse cx="0" cy="150" rx="38" ry="11"/><ellipse cx="18" cy="141" rx="22" ry="11"/>
                    </g>

                    <!-- hills -->
                    <path d="M0 290 Q120 215 250 270 T 600 245 V420 H0Z" fill="url(#scHill1)" opacity="0.9"/>
                    <path d="M0 330 Q150 270 300 315 T 600 295 V420 H0Z" fill="url(#scHill2)"/>
                    <path d="M0 372 Q160 322 320 352 T 600 340 V420 H0Z" fill="url(#scHill3)"/>

                    <!-- plant -->
                    <g class="scene-plant">
                        <ellipse cx="300" cy="334" rx="46" ry="9" fill="#14532d" opacity="0.35"/>
                        <path class="scene-stem" d="M300 334 C 300 300, 301 270, 300 236" fill="none" stroke="#65a30d" stroke-width="7" stroke-linecap="round"/>
                        <path class="scene-leaf-l" d="M299 266 C 262 270, 240 246, 236 224 C 268 220, 296 238, 299 266Z" fill="url(#scLeaf)"/>
                        <path class="scene-leaf-r" d="M301 252 C 338 256, 362 232, 366 208 C 332 206, 304 224, 301 252Z" fill="url(#scLeaf)"/>
                        <path class="scene-leaf-t" d="M300 236 C 288 214, 292 192, 300 176 C 310 192, 312 214, 300 236Z" fill="url(#scLeaf)"/>
                    </g>

                    <!-- fireflies -->
                    <g fill="#fef08a">
                        <circle class="scene-fly"    cx="180" cy="300" r="3.4"/>
                        <circle class="scene-fly f2" cx="420" cy="290" r="3"/>
                        <circle class="scene-fly f3" cx="360" cy="330" r="2.6"/>
                        <circle class="scene-fly f2" cx="120" cy="340" r="2.4"/>
                    </g>
                </svg>
            <?php endif; ?>

            <span class="float-badge fb1">Learn</span>
            <span class="float-badge fb2">Grow</span>
        </div>
    </section>

    <!-- ===================== PEOPLE ===================== -->
    <section class="people-section" id="team">

        <div class="people-group">
            <div class="section-heading reveal">
                <p class="eyebrow">THE PEOPLE BEHIND IT</p>
                <h2>Meet the Team</h2>
                <p>The people who created Regret Exchange.</p>
            </div>

            <div class="people-grid">
                <?php foreach ($teamMembers as $index => $person): ?>
                    <?= person_card($person, $index, "Team Member") ?>
                <?php endforeach; ?>
            </div>
        </div>

        <div class="people-group">
            <div class="section-heading reveal">
                <p class="eyebrow">GUIDANCE AND SUPPORT</p>
                <h2>Our Advisor</h2>
                <p>Thank you for the advice and guidance that helped us improve.</p>
            </div>

            <div class="people-grid">
                <?php foreach ($advisors as $index => $person): ?>
                    <?= person_card($person, $index, "Advisor") ?>
                <?php endforeach; ?>
            </div>
        </div>

    </section>

    <!-- ===================== CALL TO ACTION ===================== -->
    <section class="cta-section reveal">
        <div class="cta-bg" aria-hidden="true">
            <span class="glow g1"></span>
            <span class="glow g2"></span>
            <span class="ring r1"></span>
            <span class="ring r2"></span>
            <span class="ring r3"></span>
            <span class="star st1"></span>
            <span class="star st2"></span>
            <span class="star st3"></span>
            <span class="star st4"></span>
            <span class="star st5"></span>
            <span class="dot d1"></span>
            <span class="dot d2"></span>
            <span class="dot d3"></span>
            <span class="dot d4"></span>
            <span class="dot d5"></span>
            <span class="dot d6"></span>
        </div>

        <p class="cta-eyebrow">✨ YOUR TURN</p>
        <h2>Got a lesson <span class="hl">to share?</span></h2>
        <p>Your story could save someone from the same mistake.</p>
        <a href="<?= $shareLink ?>" class="button">
            Share Your Regret <span class="arrow" aria-hidden="true">→</span>
        </a>
        <p class="cta-note">One honest story can change someone’s next decision.</p>
    </section>

</main>

<footer class="footer">
    <a class="logo" href="index.php">Regret<span>Exchange</span></a>
    <p>Learn from mistakes. Grow from experiences.</p>
    <p>&copy; <?= date("Y") ?> Regret Exchange</p>
</footer>

<script>
    (function () {
        var reduced = window.matchMedia("(prefers-reduced-motion: reduce)").matches;

        // ---------- Floating bubbles in the hero ----------
        var bg = document.querySelector(".page-bg");

        if (bg && !reduced) {
            for (var i = 0; i < 34; i++) {
                var dot = document.createElement("span");
                var size = 6 + Math.random() * 14;

                dot.className = "dot";
                dot.style.width = size + "px";
                dot.style.height = size + "px";
                dot.style.left = Math.random() * 100 + "%";
                dot.style.animationDuration = 9 + Math.random() * 10 + "s";
                dot.style.animationDelay = "-" + Math.random() * 14 + "s";

                bg.appendChild(dot);
            }
        }

        // ---------- Count numbers up from 0 ----------
        function countUp(el) {
            var target = parseInt(el.dataset.count, 10) || 0;

            if (reduced || target <= 0) {
                el.textContent = target;
                return;
            }

            var duration = 1200;
            var start = null;

            function step(time) {
                if (start === null) {
                    start = time;
                }

                var progress = Math.min((time - start) / duration, 1);
                var eased = 1 - Math.pow(1 - progress, 3);

                el.textContent = Math.round(target * eased);

                if (progress < 1) {
                    requestAnimationFrame(step);
                }
            }

            requestAnimationFrame(step);
        }

        // ---------- Reveal things when they scroll into view ----------
        var items = document.querySelectorAll(".reveal");

        if (!("IntersectionObserver" in window) || reduced) {
            items.forEach(function (el) {
                el.classList.add("visible");
                el.querySelectorAll("[data-count]").forEach(countUp);
            });
            return;
        }

        var observer = new IntersectionObserver(function (entries) {
            entries.forEach(function (entry) {
                if (!entry.isIntersecting) {
                    return;
                }

                var el = entry.target;
                el.classList.add("visible");
                el.querySelectorAll("[data-count]").forEach(countUp);
                observer.unobserve(el);

                // After the fade-in, hand control back to the normal
                // hover effects of the cards
                setTimeout(function () {
                    el.classList.remove("reveal", "visible");
                }, 1800);
            });
        }, { threshold: 0.15 });

        items.forEach(function (el) {
            observer.observe(el);
        });
    })();
</script>

</body>
</html>
<?php
$conn->close();
?>