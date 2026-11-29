<?php
session_start();

require_once __DIR__ . "/includes/database.php";
require_once __DIR__ . "/includes/admin_guard.php";

// Small helper: run a query that returns one number
function count_of(mysqli $conn, string $sql): int
{
    $result = $conn->query($sql);
    $row = $result ? $result->fetch_row() : null;

    return (int) ($row[0] ?? 0);
}

// "5 minutes ago", "2 days ago" ...
function time_ago(int $seconds): string
{
    if ($seconds < 60) {
        return "Just now";
    }

    foreach ([[31536000, "year"], [2592000, "month"], [86400, "day"],
              [3600, "hour"], [60, "minute"]] as [$length, $name]) {
        if ($seconds >= $length) {
            $value = intdiv($seconds, $length);

            return $value . " " . $name . ($value === 1 ? "" : "s") . " ago";
        }
    }

    return "Just now";
}

// Round photo or the first letter of the name
function mini_avatar(string $name, ?string $file): string
{
    if ($file && preg_match('/^[a-f0-9]{32}\.(jpg|png|webp)$/', $file)) {
        return '<img class="mini-avatar" src="uploads/avatars/'
            . htmlspecialchars($file) . '" alt="">';
    }

    return '<span class="mini-avatar">'
        . htmlspecialchars(mb_strtoupper(mb_substr($name, 0, 1))) . '</span>';
}

// ---------- Main numbers ----------
$users = [
    "total"   => count_of($conn, "SELECT COUNT(*) FROM users"),
    "active"  => count_of($conn, "SELECT COUNT(*) FROM users WHERE status = 'active'"),
    "blocked" => count_of($conn, "SELECT COUNT(*) FROM users WHERE status = 'blocked'"),
    "admins"  => count_of($conn, "SELECT COUNT(*) FROM users WHERE role = 'admin'"),
];

$stories = [
    "total"     => count_of($conn, "SELECT COUNT(*) FROM regrets"),
    "published" => count_of($conn, "SELECT COUNT(*) FROM regrets WHERE status = 'published'"),
    "hidden"    => count_of($conn, "SELECT COUNT(*) FROM regrets WHERE status = 'hidden'"),
];

$comments = [
    "total"  => count_of($conn, "SELECT COUNT(*) FROM comments"),
    "hidden" => count_of($conn, "SELECT COUNT(*) FROM comments WHERE status = 'hidden'"),
];

$supportsTotal  = count_of($conn, "SELECT COUNT(*) FROM supports");
$reportsTotal   = count_of($conn, "SELECT COUNT(*) FROM reports");
$reportsPending = count_of($conn, "SELECT COUNT(*) FROM reports WHERE status = 'pending'");
$lockedAccounts = count_of($conn, "SELECT COUNT(*) FROM users WHERE locked_until IS NOT NULL AND locked_until > NOW()");

// ---------- Published stories in each category ----------
$categoryRows = [];
$result = $conn->query("
    SELECT c.category_name, COUNT(r.regret_id) AS total
    FROM categories c
    LEFT JOIN regrets r
        ON r.category_id = c.category_id AND r.status = 'published'
    GROUP BY c.category_id, c.category_name
    ORDER BY total DESC, c.category_name ASC
");

while ($result && $row = $result->fetch_assoc()) {
    $categoryRows[] = $row;
}

$maxCategory = 1;
foreach ($categoryRows as $row) {
    $maxCategory = max($maxCategory, (int) $row["total"]);
}

// ---------- Last 7 days: new stories and new users ----------
$today = $conn->query("SELECT CURDATE() AS d")->fetch_assoc()["d"];
$days = [];

for ($i = 6; $i >= 0; $i--) {
    $date = (new DateTime($today))->modify("-$i day");
    $days[$date->format("Y-m-d")] = [
        "label"   => $date->format("D"),
        "stories" => 0,
        "users"   => 0,
    ];
}

foreach (["stories" => "regrets", "users" => "users"] as $key => $table) {
    $result = $conn->query("
        SELECT DATE(created_at) AS d, COUNT(*) AS total
        FROM $table
        WHERE created_at >= DATE_SUB(CURDATE(), INTERVAL 6 DAY)
        GROUP BY DATE(created_at)
    ");

    while ($result && $row = $result->fetch_assoc()) {
        if (isset($days[$row["d"]])) {
            $days[$row["d"]][$key] = (int) $row["total"];
        }
    }
}

$maxDay = 1;
foreach ($days as $day) {
    $maxDay = max($maxDay, $day["stories"], $day["users"]);
}

// ---------- Newest things ----------
$newUsers = $conn->query("
    SELECT user_id, name, email, profile_picture,
           TIMESTAMPDIFF(SECOND, created_at, NOW()) AS seconds_ago
    FROM users
    ORDER BY created_at DESC
    LIMIT 5
");

$newStories = $conn->query("
    SELECT r.regret_id, r.title, r.status, u.name AS author,
           TIMESTAMPDIFF(SECOND, r.created_at, NOW()) AS seconds_ago
    FROM regrets r
    JOIN users u ON r.user_id = u.user_id
    ORDER BY r.created_at DESC
    LIMIT 5
");

$newComments = $conn->query("
    SELECT c.comment_text, u.name AS author, r.regret_id, r.title,
           TIMESTAMPDIFF(SECOND, c.created_at, NOW()) AS seconds_ago
    FROM comments c
    JOIN users u ON c.user_id = u.user_id
    JOIN regrets r ON c.regret_id = r.regret_id
    ORDER BY c.created_at DESC
    LIMIT 5
");

$pendingList = $conn->query("
    SELECT rp.reason, u.name AS reporter, r.regret_id, r.title,
           TIMESTAMPDIFF(SECOND, rp.created_at, NOW()) AS seconds_ago
    FROM reports rp
    JOIN users u ON rp.user_id = u.user_id
    JOIN regrets r ON rp.regret_id = r.regret_id
    WHERE rp.status = 'pending'
    ORDER BY rp.created_at DESC
    LIMIT 5
");

$topStories = $conn->query("
    SELECT r.regret_id, r.title, u.name AS author, COUNT(s.support_id) AS supports
    FROM regrets r
    JOIN users u ON r.user_id = u.user_id
    JOIN supports s ON s.regret_id = r.regret_id
    WHERE r.status = 'published'
    GROUP BY r.regret_id, r.title, u.name
    ORDER BY supports DESC, r.created_at DESC
    LIMIT 5
");

// ---------- Cards ----------
$cards = [
    ["Total Users",    $users["total"],    "Active {$users["active"]} · Blocked {$users["blocked"]} · Admins {$users["admins"]}", "admin_users.php",    "#7c3aed"],
    ["Total Stories",  $stories["total"],  "Published {$stories["published"]} · Hidden {$stories["hidden"]}",                      "admin_stories.php",  "#c026d3"],
    ["Total Comments", $comments["total"], "Hidden {$comments["hidden"]}",                                                         "admin_comments.php", "#a855f7"],
    ["Helpful Votes",  $supportsTotal,     "Times people felt helped",                                                             "admin_stories.php",  "#ec4899"],
    ["Total Reports",  $reportsTotal,      "Waiting for review {$reportsPending}",                                                 "admin_reports.php",  "#f59e0b"],
];

// ---------- Things that need the admin's attention ----------
$attention = [
    ["Reports to review", $reportsPending,       "admin_reports.php?status=pending", "red"],
    ["Hidden stories",    $stories["hidden"],    "admin_stories.php?status=hidden",  "amber"],
    ["Hidden comments",   $comments["hidden"],   "admin_comments.php?status=hidden", "amber"],
    ["Blocked users",     $users["blocked"],     "admin_users.php?status=blocked",   "grey"],
    ["Locked logins",     $lockedAccounts,       "admin_users.php",                  "grey"],
];

$hour = (int) date("G");
$greeting = $hour < 12 ? "Good morning" : ($hour < 18 ? "Good afternoon" : "Good evening");
$adminName = $_SESSION["user_name"] ?? "Admin";

$tiles = [
    ["Users",         "See everyone, block or delete",   "admin_users.php"],
    ["Stories",       "Publish, hide or delete",         "admin_stories.php"],
    ["Comments",      "Hide or delete comments",         "admin_comments.php"],
    ["Reports",       "Review reported stories",         "admin_reports.php"],
    ["Categories",    "Add, rename or remove topics",    "admin_categories.php"],
    ["Announcements", "Message every user at once",      "admin_announcements.php"],
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Overview | Regret Exchange</title>
    <link rel="stylesheet" href="css/style.css">

    <style>
        /* Banner */
        .admin-hero {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 18px;
        }

        .admin-hero .page-hero-actions {
            margin-top: 0;
        }

        /* "Needs attention" chips */
        .attention {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(170px, 1fr));
            gap: 12px;
            margin-bottom: 22px;
        }

        .attention a {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            padding: 14px 16px;
            border: 1px solid #e2e8f0;
            border-radius: 12px;
            background: #ffffff;
            color: #334155;
            font-size: 14px;
            font-weight: 600;
            text-decoration: none;
            transition: transform 0.2s ease, box-shadow 0.2s ease;
        }

        .attention a:hover {
            transform: translateY(-3px);
            box-shadow: 0 10px 22px rgba(15, 23, 42, 0.1);
        }

        .attention strong {
            min-width: 30px;
            padding: 3px 10px;
            border-radius: 20px;
            background: #f1f5f9;
            color: #475569;
            text-align: center;
        }

        .attention a.red.has strong   { background: #ef4444; color: #fff; animation: badgePulse 2s ease-in-out infinite; }
        .attention a.amber.has strong { background: #f59e0b; color: #fff; }

        /* Number cards */
        .stats-cards {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 16px;
            margin-bottom: 22px;
        }

        .stats-card {
            position: relative;
            display: block;
            overflow: hidden;
            padding: 20px 20px 18px;
            border: 1px solid #e2e8f0;
            border-radius: 16px;
            background: #ffffff;
            color: inherit;
            text-decoration: none;
            transition: transform 0.25s ease, box-shadow 0.25s ease;
            animation: statsFadeUp 0.6s ease backwards;
        }

        .stats-card::before {
            content: "";
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 5px;
            background: var(--accent);
        }

        .stats-card::after {
            content: "";
            position: absolute;
            right: -28px;
            bottom: -28px;
            width: 100px;
            height: 100px;
            border-radius: 50%;
            background: var(--accent);
            opacity: 0.1;
            transition: transform 0.4s ease;
        }

        .stats-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 16px 34px rgba(15, 23, 42, 0.12);
        }

        .stats-card:hover::after {
            transform: scale(1.6);
        }

        .stats-card p {
            margin: 0;
            color: #64748b;
            font-size: 14px;
        }

        .stats-card h2 {
            margin: 6px 0;
            color: var(--accent);
            font-size: 38px;
            line-height: 1.1;
        }

        .stats-card small {
            color: #94a3b8;
        }

        .stats-card:nth-child(2) { animation-delay: 0.08s; }
        .stats-card:nth-child(3) { animation-delay: 0.16s; }
        .stats-card:nth-child(4) { animation-delay: 0.24s; }
        .stats-card:nth-child(5) { animation-delay: 0.32s; }

        /* Panels */
        .panel-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 18px;
            margin-bottom: 18px;
        }

        .panel {
            padding: 22px;
            border: 1px solid #e2e8f0;
            border-radius: 16px;
            background: #ffffff;
            box-shadow: 0 4px 14px rgba(15, 23, 42, 0.04);
            animation: statsFadeUp 0.6s ease 0.35s backwards;
        }

        .panel-wide {
            grid-column: 1 / -1;
        }

        .panel-head {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 14px;
        }

        .panel-head h3 {
            margin: 0;
            font-size: 17px;
        }

        .panel-head a {
            color: #6d28d9;
            font-size: 14px;
            font-weight: 600;
        }

        /* Bars */
        .bar-row {
            display: grid;
            grid-template-columns: 110px 1fr 36px;
            align-items: center;
            gap: 12px;
            margin-bottom: 11px;
            font-size: 14px;
        }

        .bar-track {
            height: 12px;
            overflow: hidden;
            border-radius: 20px;
            background: #f5f3ff;
        }

        .bar-fill {
            height: 100%;
            border-radius: 20px;
            background: linear-gradient(90deg, #7c3aed, #c084fc);
            transform-origin: left;
            animation: barGrow 1s ease 0.6s backwards;
        }

        .week-chart {
            display: flex;
            align-items: flex-end;
            gap: 10px;
            height: 190px;
        }

        .week-day {
            display: flex;
            flex: 1;
            flex-direction: column;
            align-items: center;
            justify-content: flex-end;
            height: 100%;
            color: #64748b;
            font-size: 12px;
        }

        .week-bars {
            display: flex;
            align-items: flex-end;
            justify-content: center;
            gap: 4px;
            width: 100%;
            height: 150px;
        }

        .week-bar {
            width: 40%;
            max-width: 22px;
            min-height: 3px;
            border-radius: 6px 6px 0 0;
            transform-origin: bottom;
            animation: barRise 0.9s ease 0.6s backwards;
        }

        .week-bar.stories { background: #7c3aed; }
        .week-bar.users   { background: #c084fc; }

        .legend {
            display: flex;
            gap: 18px;
            margin-top: 12px;
            color: #64748b;
            font-size: 13px;
        }

        .legend span::before {
            content: "";
            display: inline-block;
            width: 10px;
            height: 10px;
            margin-right: 6px;
            border-radius: 3px;
            background: #7c3aed;
        }

        .legend span.users::before {
            background: #c084fc;
        }

        /* Lists */
        .feed {
            margin: 0;
            padding: 0;
            list-style: none;
        }

        .feed li {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 11px 0;
            border-top: 1px solid #eef2f7;
        }

        .feed li:first-child {
            border-top: none;
        }

        .feed .grow {
            flex: 1;
            min-width: 0;
        }

        .feed .grow a,
        .feed .grow span.line {
            display: block;
            overflow: hidden;
            color: #1e293b;
            font-weight: 600;
            text-overflow: ellipsis;
            text-decoration: none;
            white-space: nowrap;
        }

        .feed .grow a:hover {
            color: #6d28d9;
        }

        .feed small {
            display: block;
            overflow: hidden;
            color: #94a3b8;
            text-overflow: ellipsis;
            white-space: nowrap;
        }

        .feed .when {
            flex-shrink: 0;
            color: #94a3b8;
            font-size: 12px;
        }

        .mini-avatar {
            display: flex;
            flex-shrink: 0;
            align-items: center;
            justify-content: center;
            width: 36px;
            height: 36px;
            border-radius: 50%;
            object-fit: cover;
            background: linear-gradient(135deg, #7c3aed, #c084fc);
            color: #ffffff;
            font-size: 14px;
            font-weight: 800;
        }

        .empty-note {
            margin: 0;
            color: #94a3b8;
        }

        /* Shortcuts */
        .tile-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 14px;
        }

        .link-tile {
            display: block;
            padding: 18px;
            border-left: 5px solid #7c3aed;
            color: inherit;
            text-decoration: none;
        }

        .link-tile strong {
            display: flex;
            align-items: center;
            justify-content: space-between;
            color: #1e293b;
        }

        .link-tile .link-arrow {
            color: #7c3aed;
            transition: transform 0.25s ease;
        }

        .link-tile:hover .link-arrow {
            transform: translateX(6px);
        }

        .link-tile small {
            display: block;
            margin-top: 5px;
            color: #64748b;
        }

        @keyframes statsFadeUp {
            from { opacity: 0; transform: translateY(22px); }
            to   { opacity: 1; transform: translateY(0); }
        }

        @keyframes barGrow {
            from { transform: scaleX(0); }
            to   { transform: scaleX(1); }
        }

        @keyframes barRise {
            from { transform: scaleY(0); }
            to   { transform: scaleY(1); }
        }

        @media (max-width: 800px) {
            .panel-grid {
                grid-template-columns: 1fr;
            }

            .bar-row {
                grid-template-columns: 90px 1fr 32px;
            }
        }

        @media (prefers-reduced-motion: reduce) {
            .stats-card,
            .panel,
            .bar-fill,
            .week-bar,
            .attention strong {
                animation: none;
            }
        }
    </style>
</head>
<body>

<?php require __DIR__ . "/includes/page_bg.php"; ?>
<?php require __DIR__ . "/includes/navbar.php"; ?>

<div class="admin-shell">
    <?php require __DIR__ . "/includes/admin_sidebar.php"; ?>

    <main class="admin-content">

        <!-- ===== Banner ===== -->
        <section class="page-hero admin-hero">
            <div>
                <span class="hero-eyebrow">Admin Panel</span>
                <h1><?= $greeting ?>, <?= htmlspecialchars($adminName) ?></h1>
                <p>
                    Here is what is happening on Regret Exchange today.
                    <?php if ($reportsPending > 0): ?>
                        <strong><?= $reportsPending ?></strong>
                        <?= $reportsPending === 1 ? "report needs" : "reports need" ?> your review.
                    <?php else: ?>
                        Nothing is waiting for your review.
                    <?php endif; ?>
                </p>
            </div>

            <div class="page-hero-actions">
                <a href="admin_reports.php" class="ui-btn light">Review reports</a>
                <a href="admin_announcements.php" class="ui-btn ghost">Send announcement</a>
            </div>
        </section>

        <!-- ===== Needs attention ===== -->
        <nav class="attention" aria-label="Needs attention">
            <?php foreach ($attention as [$label, $value, $link, $color]): ?>
                <a href="<?= $link ?>" class="<?= $color ?> <?= $value > 0 ? "has" : "" ?>">
                    <span><?= htmlspecialchars($label) ?></span>
                    <strong><?= (int) $value ?></strong>
                </a>
            <?php endforeach; ?>
        </nav>

        <!-- ===== Numbers ===== -->
        <section class="stats-cards">
            <?php foreach ($cards as [$label, $value, $note, $link, $color]): ?>
                <a href="<?= $link ?>" class="stats-card" style="--accent: <?= $color ?>;">
                    <p><?= htmlspecialchars($label) ?></p>
                    <h2 data-count="<?= (int) $value ?>"><?= (int) $value ?></h2>
                    <small><?= htmlspecialchars($note) ?></small>
                </a>
            <?php endforeach; ?>
        </section>

        <!-- ===== Charts and lists ===== -->
        <section class="panel-grid">

            <div class="panel">
                <div class="panel-head">
                    <h3>Stories by Category</h3>
                    <a href="admin_categories.php">Manage</a>
                </div>

                <?php if ($categoryRows): ?>
                    <?php foreach ($categoryRows as $row): ?>
                        <div class="bar-row">
                            <span><?= htmlspecialchars($row["category_name"]) ?></span>
                            <div class="bar-track">
                                <div
                                    class="bar-fill"
                                    style="width: <?= round(((int) $row["total"] / $maxCategory) * 100) ?>%;"
                                ></div>
                            </div>
                            <strong><?= (int) $row["total"] ?></strong>
                        </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <p class="empty-note">No categories yet.</p>
                <?php endif; ?>
            </div>

            <div class="panel">
                <div class="panel-head">
                    <h3>Last 7 Days</h3>
                </div>

                <div class="week-chart">
                    <?php foreach ($days as $day): ?>
                        <div class="week-day">
                            <div class="week-bars">
                                <div
                                    class="week-bar stories"
                                    title="<?= (int) $day["stories"] ?> new stories"
                                    style="height: <?= round(($day["stories"] / $maxDay) * 100) ?>%;"
                                ></div>
                                <div
                                    class="week-bar users"
                                    title="<?= (int) $day["users"] ?> new users"
                                    style="height: <?= round(($day["users"] / $maxDay) * 100) ?>%;"
                                ></div>
                            </div>
                            <span><?= htmlspecialchars($day["label"]) ?></span>
                        </div>
                    <?php endforeach; ?>
                </div>

                <div class="legend">
                    <span>New stories</span>
                    <span class="users">New users</span>
                </div>
            </div>

            <div class="panel">
                <div class="panel-head">
                    <h3>Newest Users</h3>
                    <a href="admin_users.php">View all</a>
                </div>

                <?php if ($newUsers && $newUsers->num_rows > 0): ?>
                    <ul class="feed">
                        <?php while ($person = $newUsers->fetch_assoc()): ?>
                            <li>
                                <?= mini_avatar($person["name"], $person["profile_picture"]) ?>
                                <div class="grow">
                                    <a href="admin_user.php?id=<?= (int) $person["user_id"] ?>">
                                        <?= htmlspecialchars($person["name"]) ?>
                                    </a>
                                    <small><?= htmlspecialchars($person["email"]) ?></small>
                                </div>
                                <span class="when"><?= time_ago((int) $person["seconds_ago"]) ?></span>
                            </li>
                        <?php endwhile; ?>
                    </ul>
                <?php else: ?>
                    <p class="empty-note">No users yet.</p>
                <?php endif; ?>
            </div>

            <div class="panel">
                <div class="panel-head">
                    <h3>Latest Stories</h3>
                    <a href="admin_stories.php">View all</a>
                </div>

                <?php if ($newStories && $newStories->num_rows > 0): ?>
                    <ul class="feed">
                        <?php while ($story = $newStories->fetch_assoc()): ?>
                            <li>
                                <div class="grow">
                                    <a href="regret.php?id=<?= (int) $story["regret_id"] ?>">
                                        <?= htmlspecialchars($story["title"]) ?>
                                    </a>
                                    <small>by <?= htmlspecialchars($story["author"]) ?></small>
                                </div>
                                <span class="ui-tag <?= $story["status"] === "published" ? "green" : "red" ?>">
                                    <?= htmlspecialchars(ucfirst($story["status"])) ?>
                                </span>
                                <span class="when"><?= time_ago((int) $story["seconds_ago"]) ?></span>
                            </li>
                        <?php endwhile; ?>
                    </ul>
                <?php else: ?>
                    <p class="empty-note">No stories yet.</p>
                <?php endif; ?>
            </div>

            <div class="panel">
                <div class="panel-head">
                    <h3>Reports to Review</h3>
                    <a href="admin_reports.php">View all</a>
                </div>

                <?php if ($pendingList && $pendingList->num_rows > 0): ?>
                    <ul class="feed">
                        <?php while ($report = $pendingList->fetch_assoc()): ?>
                            <li>
                                <div class="grow">
                                    <a href="regret.php?id=<?= (int) $report["regret_id"] ?>">
                                        <?= htmlspecialchars($report["title"]) ?>
                                    </a>
                                    <small>
                                        <?= htmlspecialchars($report["reporter"]) ?>:
                                        <?= htmlspecialchars($report["reason"]) ?>
                                    </small>
                                </div>
                                <span class="when"><?= time_ago((int) $report["seconds_ago"]) ?></span>
                            </li>
                        <?php endwhile; ?>
                    </ul>
                <?php else: ?>
                    <p class="empty-note">No reports are waiting. Nice!</p>
                <?php endif; ?>
            </div>

            <div class="panel">
                <div class="panel-head">
                    <h3>Latest Comments</h3>
                    <a href="admin_comments.php">View all</a>
                </div>

                <?php if ($newComments && $newComments->num_rows > 0): ?>
                    <ul class="feed">
                        <?php while ($comment = $newComments->fetch_assoc()): ?>
                            <li>
                                <div class="grow">
                                    <span class="line">
                                        <?= htmlspecialchars(mb_strimwidth($comment["comment_text"], 0, 70, "...")) ?>
                                    </span>
                                    <small>
                                        <?= htmlspecialchars($comment["author"]) ?> on
                                        <?= htmlspecialchars($comment["title"]) ?>
                                    </small>
                                </div>
                                <span class="when"><?= time_ago((int) $comment["seconds_ago"]) ?></span>
                            </li>
                        <?php endwhile; ?>
                    </ul>
                <?php else: ?>
                    <p class="empty-note">No comments yet.</p>
                <?php endif; ?>
            </div>

            <div class="panel panel-wide">
                <div class="panel-head">
                    <h3>Most Helpful Stories</h3>
                </div>

                <?php if ($topStories && $topStories->num_rows > 0): ?>
                    <ul class="feed">
                        <?php while ($story = $topStories->fetch_assoc()): ?>
                            <li>
                                <div class="grow">
                                    <a href="regret.php?id=<?= (int) $story["regret_id"] ?>">
                                        <?= htmlspecialchars($story["title"]) ?>
                                    </a>
                                    <small>by <?= htmlspecialchars($story["author"]) ?></small>
                                </div>
                                <span class="ui-tag"><?= (int) $story["supports"] ?> helpful</span>
                            </li>
                        <?php endwhile; ?>
                    </ul>
                <?php else: ?>
                    <p class="empty-note">No helpful votes yet.</p>
                <?php endif; ?>
            </div>

        </section>

        <!-- ===== Shortcuts ===== -->
        <div class="panel-head" style="margin-top: 6px;">
            <h3>Quick Actions</h3>
        </div>

        <section class="tile-grid">
            <?php foreach ($tiles as [$title, $text, $link]): ?>
                <a href="<?= $link ?>" class="ui-card hover link-tile">
                    <strong>
                        <?= htmlspecialchars($title) ?>
                        <span class="link-arrow">&rarr;</span>
                    </strong>
                    <small><?= htmlspecialchars($text) ?></small>
                </a>
            <?php endforeach; ?>
        </section>

    </main>
</div>

<script src="js/ui.js"></script>
</body>
</html>
<?php
$conn->close();
?>