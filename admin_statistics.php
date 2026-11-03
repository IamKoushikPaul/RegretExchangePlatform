<?php
session_start();

require_once __DIR__ . "/includes/database.php";

// Only admin can access this page
if (
    !isset($_SESSION["user_id"]) ||
    ($_SESSION["user_role"] ?? "") !== "admin"
) {
    header("Location: admin_login.php");
    exit;
}

// Small helper: run a query that returns one number
function count_of(mysqli $conn, string $sql): int
{
    $result = $conn->query($sql);
    $row = $result ? $result->fetch_row() : null;

    return (int) ($row[0] ?? 0);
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

$result = $conn->query("
    SELECT DATE(created_at) AS d, COUNT(*) AS total
    FROM regrets
    WHERE created_at >= DATE_SUB(CURDATE(), INTERVAL 6 DAY)
    GROUP BY DATE(created_at)
");
while ($result && $row = $result->fetch_assoc()) {
    if (isset($days[$row["d"]])) {
        $days[$row["d"]]["stories"] = (int) $row["total"];
    }
}

$result = $conn->query("
    SELECT DATE(created_at) AS d, COUNT(*) AS total
    FROM users
    WHERE created_at >= DATE_SUB(CURDATE(), INTERVAL 6 DAY)
    GROUP BY DATE(created_at)
");
while ($result && $row = $result->fetch_assoc()) {
    if (isset($days[$row["d"]])) {
        $days[$row["d"]]["users"] = (int) $row["total"];
    }
}

$maxDay = 1;
foreach ($days as $day) {
    $maxDay = max($maxDay, $day["stories"], $day["users"]);
}

// ---------- Most supported stories ----------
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

// Cards at the top
$cards = [
    ["Total Users",        $users["total"],     "Active: {$users["active"]} · Blocked: {$users["blocked"]} · Admins: {$users["admins"]}"],
    ["Total Stories",      $stories["total"],   "Published: {$stories["published"]} · Hidden: {$stories["hidden"]}"],
    ["Total Comments",     $comments["total"],  "Hidden: {$comments["hidden"]}"],
    ["Total Supports",     $supportsTotal,      "Times people felt helped"],
    ["Total Reports",      $reportsTotal,       "Waiting for review: {$reportsPending}"],
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Statistics | Regret Exchange</title>
    <link rel="stylesheet" href="css/style.css">

    <style>
        .stats-page {
            max-width: 1100px;
            margin: 40px auto;
            padding: 0 20px;
        }

        .admin-links a {
            margin-right: 14px;
        }

        .stats-cards {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 18px;
            margin: 25px 0 30px;
        }

        .stats-card {
            background: #fff;
            border: 1px solid #e2e8f0;
            border-radius: 14px;
            padding: 22px;
            animation: statsFadeUp 0.6s ease backwards;
        }

        .stats-card:nth-child(2) { animation-delay: 0.08s; }
        .stats-card:nth-child(3) { animation-delay: 0.16s; }
        .stats-card:nth-child(4) { animation-delay: 0.24s; }
        .stats-card:nth-child(5) { animation-delay: 0.32s; }

        .stats-card p {
            color: #64748b;
            font-size: 14px;
        }

        .stats-card h2 {
            margin: 8px 0;
            font-size: 36px;
            color: #4f46e5;
        }

        .stats-card small {
            color: #94a3b8;
        }

        .stats-panels {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 20px;
            margin-bottom: 20px;
        }

        .panel {
            background: #fff;
            border: 1px solid #e2e8f0;
            border-radius: 14px;
            padding: 24px;
            animation: statsFadeUp 0.6s ease 0.4s backwards;
        }

        .panel h3 {
            margin-bottom: 18px;
        }

        .panel-wide {
            grid-column: 1 / -1;
        }

        /* Horizontal bars: stories in each category */
        .bar-row {
            display: grid;
            grid-template-columns: 110px 1fr 36px;
            align-items: center;
            gap: 12px;
            margin-bottom: 12px;
            font-size: 14px;
        }

        .bar-track {
            height: 12px;
            border-radius: 20px;
            background: #eef2ff;
            overflow: hidden;
        }

        .bar-fill {
            height: 100%;
            border-radius: 20px;
            background: linear-gradient(90deg, #6366f1, #38bdf8);
            transform-origin: left;
            animation: barGrow 1s ease 0.6s backwards;
        }

        /* Vertical bars: last 7 days */
        .week-chart {
            display: flex;
            align-items: flex-end;
            gap: 10px;
            height: 190px;
        }

        .week-day {
            flex: 1;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: flex-end;
            height: 100%;
            font-size: 12px;
            color: #64748b;
        }

        .week-bars {
            display: flex;
            align-items: flex-end;
            gap: 4px;
            height: 150px;
            width: 100%;
            justify-content: center;
        }

        .week-bar {
            width: 40%;
            max-width: 22px;
            min-height: 3px;
            border-radius: 6px 6px 0 0;
            transform-origin: bottom;
            animation: barRise 0.9s ease 0.6s backwards;
        }

        .week-bar.stories { background: #6366f1; }
        .week-bar.users   { background: #38bdf8; }

        .legend {
            display: flex;
            gap: 18px;
            margin-top: 12px;
            font-size: 13px;
            color: #64748b;
        }

        .legend span::before {
            content: "";
            display: inline-block;
            width: 10px;
            height: 10px;
            margin-right: 6px;
            border-radius: 3px;
            background: #6366f1;
        }

        .legend span.users::before {
            background: #38bdf8;
        }

        .top-list {
            list-style: none;
            margin: 0;
            padding: 0;
        }

        .top-list li {
            display: flex;
            justify-content: space-between;
            gap: 14px;
            padding: 12px 0;
            border-bottom: 1px solid #eef2f7;
        }

        .top-list li:last-child {
            border-bottom: none;
        }

        .top-list small {
            display: block;
            color: #94a3b8;
        }

        .top-list .count {
            flex-shrink: 0;
            color: #4f46e5;
            font-weight: 700;
        }

        .empty-note {
            color: #94a3b8;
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
            .stats-panels {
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
            .week-bar {
                animation: none;
            }
        }
    </style>
</head>
<body>

<?php require __DIR__ . "/includes/navbar.php"; ?>

<main class="stats-page">

    <h1>Admin: Statistics</h1>

    <p class="admin-links">
        <a href="admin_stories.php">Manage Stories</a>
        <a href="admin_comments.php">Manage Comments</a>
        <a href="admin_users.php">Manage Users</a>
        <a href="admin_reports.php">Manage Reports</a>
        <a href="dashboard.php">Dashboard</a>
    </p>

    <section class="stats-cards">
        <?php foreach ($cards as [$label, $value, $note]): ?>
            <div class="stats-card">
                <p><?= htmlspecialchars($label) ?></p>
                <h2 data-count="<?= (int) $value ?>"><?= (int) $value ?></h2>
                <small><?= htmlspecialchars($note) ?></small>
            </div>
        <?php endforeach; ?>
    </section>

    <section class="stats-panels">

        <div class="panel">
            <h3>Published Stories by Category</h3>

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
            <h3>Most Supported Stories</h3>

            <?php if ($topStories && $topStories->num_rows > 0): ?>
                <ul class="top-list">
                    <?php while ($story = $topStories->fetch_assoc()): ?>
                        <li>
                            <div>
                                <a href="regret.php?id=<?= (int) $story["regret_id"] ?>">
                                    <?= htmlspecialchars($story["title"]) ?>
                                </a>
                                <small>by <?= htmlspecialchars($story["author"]) ?></small>
                            </div>
                            <span class="count"><?= (int) $story["supports"] ?> supports</span>
                        </li>
                    <?php endwhile; ?>
                </ul>
            <?php else: ?>
                <p class="empty-note">No supported stories yet.</p>
            <?php endif; ?>
        </div>

        <div class="panel panel-wide">
            <h3>Last 7 Days</h3>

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

    </section>
</main>

<footer class="footer">
    <p>Learn from mistakes. Grow from experiences.</p>
    <p>&copy; 2026 Regret Exchange</p>
</footer>

<script>
    // Count the card numbers up from 0
    (function () {
        if (window.matchMedia("(prefers-reduced-motion: reduce)").matches) {
            return;
        }

        document.querySelectorAll("[data-count]").forEach(function (el) {
            var target = parseInt(el.dataset.count, 10) || 0;

            if (target <= 0) {
                return;
            }

            var start = null;
            el.textContent = "0";

            function step(time) {
                if (start === null) {
                    start = time;
                }

                var progress = Math.min((time - start) / 1000, 1);
                el.textContent = Math.round(target * (1 - Math.pow(1 - progress, 3)));

                if (progress < 1) {
                    requestAnimationFrame(step);
                }
            }

            requestAnimationFrame(step);
        });
    })();
</script>

</body>
</html>
<?php
$conn->close();
?>