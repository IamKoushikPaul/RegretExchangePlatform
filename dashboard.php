<?php
require_once __DIR__ . "/includes/session.php";
start_secure_session();
require_once __DIR__ . "/includes/database.php";

// Check whether the user is logged in
if (!isset($_SESSION["user_id"])) {
    header("Location: login.php");
    exit;
}

$userId = (int) $_SESSION["user_id"];
$userName = $_SESSION["user_name"] ?? "User";
$isAdmin = ($_SESSION["user_role"] ?? "") === "admin";

// Small helper: run a query with one number as the result
function count_for_user(mysqli $conn, string $sql, int $userId): int
{
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("i", $userId);
    $stmt->execute();
    $count = (int) $stmt->get_result()->fetch_row()[0];
    $stmt->close();

    return $count;
}

// Profile picture
$stmt = $conn->prepare("SELECT profile_picture FROM users WHERE user_id = ?");
$stmt->bind_param("i", $userId);
$stmt->execute();
$profileRow = $stmt->get_result()->fetch_assoc();
$stmt->close();

$pictureFile = $profileRow["profile_picture"] ?? "";
$avatarUrl = preg_match('/^[a-f0-9]{32}\.(jpg|png|webp)$/', $pictureFile)
    ? "uploads/avatars/" . $pictureFile
    : null;
$initial = mb_strtoupper(mb_substr($userName, 0, 1)) ?: "U";

// Numbers for the cards
$publishedCount = count_for_user(
    $conn,
    "SELECT COUNT(*) FROM regrets WHERE user_id = ? AND status = 'published'",
    $userId
);

$totalCount = count_for_user(
    $conn,
    "SELECT COUNT(*) FROM regrets WHERE user_id = ?",
    $userId
);

$supportCount = count_for_user(
    $conn,
    "SELECT COUNT(*)
     FROM supports s
     JOIN regrets r ON s.regret_id = r.regret_id
     WHERE r.user_id = ?",
    $userId
);

$unreadCount = count_for_user(
    $conn,
    "SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0",
    $userId
);

// Recent regrets of this user
$stmt = $conn->prepare("
    SELECT regret_id, title, status, created_at
    FROM regrets
    WHERE user_id = ?
    ORDER BY created_at DESC
    LIMIT 5
");
$stmt->bind_param("i", $userId);
$stmt->execute();
$myRegrets = $stmt->get_result();
$stmt->close();

// The four number cards
$statCards = [
    ["Published Regrets", $publishedCount, "Visible to other users", "my_regrets.php"],
    ["Total Regrets",     $totalCount,     "All your stories",       "my_regrets.php"],
    ["Helpful Votes",     $supportCount,   "People you helped",      "my_regrets.php"],
    ["Unread Alerts",     $unreadCount,    "New notifications",      "notifications.php"],
];

// Shortcut tiles
$tiles = [
    ["Community Feed",  "Photos, thoughts, likes and comments", "feed.php"],
    ["Explore Stories", "Read what others learned",       "regrets.php"],
    ["My Regrets",      "Edit or delete your stories",    "my_regrets.php"],
    ["My Profile",      "See your account details",       "profile.php"],
    ["Edit Profile",    "Change photo, name and bio",     "edit_profile.php"],
    ["Notifications",   "Support and comments on stories", "notifications.php"],
];

$adminTiles = [
    ["Stories",    "Publish or hide stories",   "admin_stories.php"],
    ["Comments",   "Hide or delete comments",   "admin_comments.php"],
    ["Users",      "Block or unblock users",    "admin_users.php"],
    ["Reports",    "Review reported stories",   "admin_reports.php"],
    ["Statistics", "Numbers and charts",        "admin_statistics.php"],
    ["Categories",    "Add, rename or remove topics",   "admin_categories.php"],
    ["Announcements", "Send a message to all users",    "admin_announcements.php"],
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard | Regret Exchange</title>
    <?php require __DIR__ . "/includes/social_meta.php"; ?>
    <link rel="stylesheet" href="css/style.css">

    <style>
        .welcome {
            display: flex;
            align-items: center;
            gap: 24px;
        }

        .welcome-avatar {
            flex-shrink: 0;
            width: 104px;
            height: 104px;
            border-radius: 50%;
            object-fit: cover;
            border: 4px solid rgba(255, 255, 255, 0.9);
            box-shadow: 0 8px 22px rgba(0, 0, 0, 0.25);
            animation: avatarPop 0.7s cubic-bezier(0.34, 1.56, 0.64, 1) 0.2s backwards;
        }

        .welcome-initial {
            display: flex;
            align-items: center;
            justify-content: center;
            background: rgba(255, 255, 255, 0.2);
            color: #ffffff;
            font-size: 42px;
            font-weight: 800;
        }

        @keyframes avatarPop {
            from { opacity: 0; transform: scale(0.5); }
            to   { opacity: 1; transform: scale(1); }
        }

        .stat-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(210px, 1fr));
            gap: 18px;
            margin-bottom: 30px;
        }

        .stat-tile {
            display: block;
            position: relative;
            overflow: hidden;
            text-decoration: none;
            color: inherit;
        }

        .stat-tile::after {
            content: "";
            position: absolute;
            right: -30px;
            bottom: -30px;
            width: 110px;
            height: 110px;
            border-radius: 50%;
            background: rgba(124, 58, 237, 0.08);
            transition: transform 0.4s ease;
        }

        .stat-tile:hover::after {
            transform: scale(1.5);
        }

        .stat-tile p {
            margin: 0;
            color: #64748b;
            font-size: 14px;
        }

        .stat-tile h2 {
            margin: 6px 0;
            font-size: 40px;
            color: #6d28d9;
            line-height: 1.1;
        }

        .stat-tile small {
            color: #94a3b8;
        }

        .stat-tile.alert-tile h2 {
            color: #dc2626;
        }

        .section-heading-row {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin: 6px 0 16px;
        }

        .section-heading-row h2 {
            margin: 0;
            font-size: 21px;
        }

        .tile-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(210px, 1fr));
            gap: 16px;
            margin-bottom: 34px;
        }

        .link-tile {
            display: block;
            padding: 20px;
            border-left: 5px solid #7c3aed;
            text-decoration: none;
            color: inherit;
        }

        .link-tile strong {
            display: flex;
            align-items: center;
            justify-content: space-between;
            color: #1e293b;
            font-size: 16px;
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
            margin-top: 6px;
            color: #64748b;
        }

        .link-tile.admin {
            border-left-color: #0f172a;
        }

        .badge-count {
            display: inline-block;
            min-width: 20px;
            margin-left: 8px;
            padding: 1px 7px;
            border-radius: 20px;
            background: #ef4444;
            color: #ffffff;
            font-size: 12px;
            line-height: 18px;
            text-align: center;
        }

        .regret-list {
            list-style: none;
            margin: 0;
            padding: 0;
        }

        .regret-list li {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 16px;
            padding: 16px 0;
            border-bottom: 1px solid #eef2f7;
        }

        .regret-list li:last-child {
            border-bottom: none;
        }

        .regret-list a.title {
            color: #1e293b;
            font-weight: 700;
            text-decoration: none;
        }

        .regret-list a.title:hover {
            color: #6d28d9;
        }

        .regret-list small {
            display: block;
            margin-top: 4px;
            color: #94a3b8;
        }

        .regret-actions {
            display: flex;
            flex-shrink: 0;
            align-items: center;
            gap: 10px;
        }

        .empty-recent {
            padding: 18px 0;
            text-align: center;
            color: #64748b;
        }

        @media (max-width: 700px) {
            .welcome {
                flex-direction: column;
                text-align: center;
            }

            .regret-list li {
                flex-direction: column;
                align-items: flex-start;
            }
        }

        @media (prefers-reduced-motion: reduce) {
            .welcome-avatar {
                animation: none;
            }
        }
    </style>
</head>
<body>

<?php require __DIR__ . "/includes/page_bg.php"; ?>
<?php require __DIR__ . "/includes/navbar.php"; ?>

<main class="ui-page">

    <!-- ===== Welcome banner ===== -->
    <section class="page-hero">
        <div class="welcome">
            <?php if ($avatarUrl): ?>
                <img
                    class="welcome-avatar"
                    src="<?= htmlspecialchars($avatarUrl) ?>"
                    alt="Your profile picture"
                >
            <?php else: ?>
                <div class="welcome-avatar welcome-initial">
                    <?= htmlspecialchars($initial) ?>
                </div>
            <?php endif; ?>

            <div>
                <span class="hero-eyebrow">
                    <?= $isAdmin ? "Admin dashboard" : "Your dashboard" ?>
                </span>
                <h1>Welcome back, <?= htmlspecialchars($userName) ?>!</h1>
                <p>
                    Learn from your experiences and help others
                    learn from yours.
                </p>

                <div class="page-hero-actions">
                    <?php if ($isAdmin): ?>
                        <a href="admin_statistics.php" class="ui-btn light">
                            Open Admin Panel
                        </a>
                    <?php endif; ?>
                    <a href="create_regret.php" class="ui-btn <?= $isAdmin ? "ghost" : "light" ?>">
                        + Share Your Regret
                    </a>
                    <a href="edit_profile.php" class="ui-btn ghost">
                        Edit Profile
                    </a>
                </div>
            </div>
        </div>
    </section>

    <!-- ===== Number cards ===== -->
    <section class="stat-grid">
        <?php foreach ($statCards as $index => [$label, $value, $note, $link]): ?>
            <a
                href="<?= $link ?>"
                class="ui-card hover stat-tile ui-in <?= $label === "Unread Alerts" && $value > 0 ? "alert-tile" : "" ?>"
                style="--d: <?= 0.15 + $index * 0.08 ?>s;"
            >
                <p><?= htmlspecialchars($label) ?></p>
                <h2 data-count="<?= (int) $value ?>"><?= (int) $value ?></h2>
                <small><?= htmlspecialchars($note) ?></small>
            </a>
        <?php endforeach; ?>
    </section>

    <!-- ===== Shortcuts ===== -->
    <div class="section-heading-row ui-in" style="--d: 0.4s;">
        <h2>Quick Actions</h2>
    </div>

    <section class="tile-grid">
        <?php foreach ($tiles as $index => [$title, $text, $link]): ?>
            <a
                href="<?= $link ?>"
                class="ui-card hover link-tile ui-in"
                style="--d: <?= 0.45 + $index * 0.06 ?>s;"
            >
                <strong>
                    <span>
                        <?= htmlspecialchars($title) ?>
                        <?php if ($link === "notifications.php" && $unreadCount > 0): ?>
                            <span class="badge-count"><?= $unreadCount ?></span>
                        <?php endif; ?>
                    </span>
                    <span class="link-arrow">&rarr;</span>
                </strong>
                <small><?= htmlspecialchars($text) ?></small>
            </a>
        <?php endforeach; ?>
    </section>

    <?php if ($isAdmin): ?>
        <div class="section-heading-row ui-in" style="--d: 0.6s;">
            <h2>Admin Tools</h2>
        </div>

        <section class="tile-grid">
            <?php foreach ($adminTiles as $index => [$title, $text, $link]): ?>
                <a
                    href="<?= $link ?>"
                    class="ui-card hover link-tile admin ui-in"
                    style="--d: <?= 0.65 + $index * 0.06 ?>s;"
                >
                    <strong>
                        <span><?= htmlspecialchars($title) ?></span>
                        <span class="link-arrow">&rarr;</span>
                    </strong>
                    <small><?= htmlspecialchars($text) ?></small>
                </a>
            <?php endforeach; ?>
        </section>
    <?php endif; ?>

    <!-- ===== Recent regrets ===== -->
    <section class="ui-card ui-in" style="--d: 0.7s;">
        <div class="section-heading-row" style="margin-top: 0;">
            <h2>My Recent Regrets</h2>
            <a href="my_regrets.php" class="ui-btn outline small">View all</a>
        </div>

        <?php if ($myRegrets->num_rows > 0): ?>

            <ul class="regret-list">
                <?php while ($regret = $myRegrets->fetch_assoc()): ?>
                    <li>
                        <div>
                            <?php if ($regret["status"] === "published"): ?>
                                <a class="title" href="regret.php?id=<?= (int) $regret["regret_id"] ?>">
                                    <?= htmlspecialchars($regret["title"]) ?>
                                </a>
                            <?php else: ?>
                                <span class="title" style="font-weight:700;">
                                    <?= htmlspecialchars($regret["title"]) ?>
                                </span>
                            <?php endif; ?>

                            <small>
                                Created on
                                <?= htmlspecialchars(date(
                                    "d M Y",
                                    strtotime($regret["created_at"])
                                )) ?>
                            </small>
                        </div>

                        <div class="regret-actions">
                            <span class="ui-tag <?= $regret["status"] === "published" ? "green" : "red" ?>">
                                <?= htmlspecialchars(ucfirst($regret["status"])) ?>
                            </span>
                            <a
                                href="edit_regret.php?id=<?= (int) $regret["regret_id"] ?>"
                                class="ui-btn outline small"
                            >Edit</a>
                        </div>
                    </li>
                <?php endwhile; ?>
            </ul>

        <?php else: ?>

            <div class="empty-recent">
                <p>You haven't shared any regrets yet.</p>
                <p>Start by sharing an experience and the lesson you learned.</p>
                <a href="create_regret.php" class="ui-btn primary">Share Your First Regret</a>
            </div>

        <?php endif; ?>
    </section>

</main>

<footer class="footer">
    <p>Learn from mistakes. Grow from experiences.</p>
    <p>&copy; <?= date("Y") ?> Regret Exchange</p>
</footer>

<script src="js/ui.js"></script>
</body>
</html>
<?php
$conn->close();
?>