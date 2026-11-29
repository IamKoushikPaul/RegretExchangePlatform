<?php
session_start();

require_once __DIR__ . "/includes/database.php";
require_once __DIR__ . "/includes/csrf.php";

if (!isset($_SESSION["user_id"])) {
    header("Location: login.php");
    exit;
}

$userId = (int) $_SESSION["user_id"];

// Which stories to show: all, published or hidden
$filter = $_GET["status"] ?? "all";
if (!in_array($filter, ["all", "published", "hidden"], true)) {
    $filter = "all";
}

$messages = [
    "updated" => "Your regret was updated successfully.",
    "deleted" => "Your regret was deleted.",
    "error"   => "Something went wrong. Please try again.",
];
$msgKey = $_GET["msg"] ?? "";
$message = $messages[$msgKey] ?? "";
$messageIsError = $msgKey === "error";

// Numbers for the tabs and the cards
$stmt = $conn->prepare("
    SELECT COUNT(*) AS total,
           COALESCE(SUM(status = 'published'), 0) AS published,
           COALESCE(SUM(status = 'hidden'), 0) AS hidden
    FROM regrets
    WHERE user_id = ?
");
$stmt->bind_param("i", $userId);
$stmt->execute();
$counts = $stmt->get_result()->fetch_assoc();
$stmt->close();

$stmt = $conn->prepare("
    SELECT COUNT(*)
    FROM supports s
    JOIN regrets r ON s.regret_id = r.regret_id
    WHERE r.user_id = ?
");
$stmt->bind_param("i", $userId);
$stmt->execute();
$helpfulTotal = (int) $stmt->get_result()->fetch_row()[0];
$stmt->close();

// The stories
$sql = "SELECT r.regret_id, r.title, r.lesson, r.status, r.created_at,
               c.category_name,
               (SELECT COUNT(*) FROM supports s
                 WHERE s.regret_id = r.regret_id) AS support_count,
               (SELECT COUNT(*) FROM comments cm
                 WHERE cm.regret_id = r.regret_id
                   AND cm.status = 'visible') AS comment_count
        FROM regrets r
        JOIN categories c ON r.category_id = c.category_id
        WHERE r.user_id = ?";

if ($filter !== "all") {
    $sql .= " AND r.status = ?";
}

$sql .= " ORDER BY r.created_at DESC";

$stmt = $conn->prepare($sql);

if ($filter !== "all") {
    $stmt->bind_param("is", $userId, $filter);
} else {
    $stmt->bind_param("i", $userId);
}

$stmt->execute();
$regrets = $stmt->get_result();

$tabs = [
    "all"       => ["All", (int) $counts["total"]],
    "published" => ["Published", (int) $counts["published"]],
    "hidden"    => ["Hidden", (int) $counts["hidden"]],
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Regrets | Regret Exchange</title>
    <link rel="stylesheet" href="css/style.css">

    <style>
        .mine-top {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 14px;
            margin-bottom: 22px;
        }

        .mine-tabs {
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
        }

        .mine-tabs a {
            padding: 8px 18px;
            border: 1px solid #dbe2f0;
            border-radius: 999px;
            background: #ffffff;
            color: #334155;
            font-size: 14px;
            font-weight: 600;
            text-decoration: none;
            transition: all 0.2s ease;
        }

        .mine-tabs a:hover {
            border-color: #6366f1;
            color: #4f46e5;
            transform: translateY(-2px);
        }

        .mine-tabs a.active {
            border-color: transparent;
            background: linear-gradient(135deg, #6366f1, #8b5cf6);
            color: #ffffff;
            box-shadow: 0 6px 14px rgba(99, 102, 241, 0.3);
        }

        .mine-tabs .count {
            margin-left: 6px;
            padding: 1px 8px;
            border-radius: 20px;
            background: rgba(100, 116, 139, 0.15);
            font-size: 12px;
        }

        .mine-tabs a.active .count {
            background: rgba(255, 255, 255, 0.25);
        }

        .hero-numbers {
            display: flex;
            flex-wrap: wrap;
            gap: 14px;
            margin-top: 22px;
        }

        .hero-numbers div {
            min-width: 110px;
            padding: 12px 18px;
            border-radius: 14px;
            background: rgba(255, 255, 255, 0.16);
        }

        .hero-numbers strong {
            display: block;
            font-size: 26px;
            line-height: 1.1;
        }

        .hero-numbers span {
            font-size: 13px;
            opacity: 0.9;
        }

        .mine-list {
            display: grid;
            gap: 18px;
        }

        .mine-card {
            display: flex;
            flex-direction: column;
            gap: 4px;
            border-left: 6px solid #6366f1;
        }

        .mine-card.hidden-story {
            border-left-color: #ef4444;
            background: linear-gradient(90deg, #fef2f2, #ffffff 55%);
        }

        .mine-head {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            margin-bottom: 8px;
        }

        .mine-head .left {
            display: flex;
            flex-wrap: wrap;
            gap: 8px;
        }

        .mine-date {
            color: #94a3b8;
            font-size: 13px;
        }

        .mine-card h2 {
            margin: 0 0 8px;
            font-size: 21px;
            line-height: 1.3;
        }

        .mine-card h2 a {
            color: #1e293b;
            text-decoration: none;
        }

        .mine-card h2 a:hover {
            color: #4f46e5;
        }

        .mine-card p.excerpt {
            margin: 0 0 14px;
            color: #64748b;
        }

        .hidden-note {
            margin: 0 0 14px;
            color: #b91c1c;
            font-size: 14px;
        }

        .mine-foot {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            padding-top: 14px;
            border-top: 1px solid #eef2f7;
        }

        .mine-stats {
            display: flex;
            gap: 16px;
            color: #64748b;
            font-size: 14px;
        }

        .mine-actions {
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
        }

        .mine-actions form {
            margin: 0;
        }

        .empty-box {
            padding: 55px 20px;
            text-align: center;
        }

        .empty-box h2 {
            margin-bottom: 8px;
        }

        .empty-box p {
            margin: 0 0 20px;
            color: #64748b;
        }
    </style>
</head>
<body>

<?php require __DIR__ . "/includes/page_bg.php"; ?>
<?php require __DIR__ . "/includes/navbar.php"; ?>

<main class="ui-page">

    <a href="dashboard.php" class="back-link">
        <span class="back-arrow" aria-hidden="true"></span>
        <span>Back to Dashboard</span>
    </a>

    <section class="page-hero">
        <span class="hero-eyebrow">Your stories</span>
        <h1>My Regrets</h1>
        <p>Every story you have shared. View, edit or delete them any time.</p>

        <div class="hero-numbers">
            <div>
                <strong data-count="<?= (int) $counts["total"] ?>"><?= (int) $counts["total"] ?></strong>
                <span>Stories</span>
            </div>
            <div>
                <strong data-count="<?= (int) $counts["published"] ?>"><?= (int) $counts["published"] ?></strong>
                <span>Published</span>
            </div>
            <div>
                <strong data-count="<?= $helpfulTotal ?>"><?= $helpfulTotal ?></strong>
                <span>Helpful votes</span>
            </div>
        </div>
    </section>

    <?php if ($message !== ""): ?>
        <div class="alert <?= $messageIsError ? "alert-error" : "alert-success" ?>">
            <div class="alert-text"><?= htmlspecialchars($message) ?></div>
        </div>
    <?php endif; ?>

    <div class="mine-top ui-in" style="--d: 0.1s;">
        <nav class="mine-tabs">
            <?php foreach ($tabs as $key => [$label, $count]): ?>
                <a
                    href="my_regrets.php?status=<?= $key ?>"
                    class="<?= $filter === $key ? "active" : "" ?>"
                ><?= $label ?> <span class="count"><?= $count ?></span></a>
            <?php endforeach; ?>
        </nav>

        <a href="create_regret.php" class="ui-btn primary">+ Share a new regret</a>
    </div>

    <?php if ($regrets->num_rows > 0): ?>

        <section class="mine-list">
            <?php $i = 0; ?>
            <?php while ($regret = $regrets->fetch_assoc()): ?>
                <?php
                    $isPublished = $regret["status"] === "published";
                    $storyUrl = "regret.php?id=" . (int) $regret["regret_id"];
                ?>
                <article
                    class="ui-card hover mine-card <?= $isPublished ? "" : "hidden-story" ?> ui-in"
                    style="--d: <?= min($i, 8) * 0.06 + 0.15 ?>s;"
                >
                    <div class="mine-head">
                        <div class="left">
                            <span class="ui-tag"><?= htmlspecialchars($regret["category_name"]) ?></span>
                            <span class="ui-tag <?= $isPublished ? "green" : "red" ?>">
                                <?= htmlspecialchars(ucfirst($regret["status"])) ?>
                            </span>
                        </div>
                        <span class="mine-date">
                            <?= htmlspecialchars(date("d M Y", strtotime($regret["created_at"]))) ?>
                        </span>
                    </div>

                    <h2>
                        <?php if ($isPublished): ?>
                            <a href="<?= $storyUrl ?>"><?= htmlspecialchars($regret["title"]) ?></a>
                        <?php else: ?>
                            <?= htmlspecialchars($regret["title"]) ?>
                        <?php endif; ?>
                    </h2>

                    <p class="excerpt">
                        <?= htmlspecialchars(mb_strimwidth($regret["lesson"], 0, 150, "...")) ?>
                    </p>

                    <?php if (!$isPublished): ?>
                        <p class="hidden-note">
                            An admin has hidden this story. Only you can see it here.
                        </p>
                    <?php endif; ?>

                    <div class="mine-foot">
                        <div class="mine-stats">
                            <span><?= (int) $regret["support_count"] ?> helpful</span>
                            <span>
                                <?= (int) $regret["comment_count"] ?>
                                <?= (int) $regret["comment_count"] === 1 ? "comment" : "comments" ?>
                            </span>
                        </div>

                        <div class="mine-actions">
                            <?php if ($isPublished): ?>
                                <a href="<?= $storyUrl ?>" class="ui-btn outline small">View</a>
                            <?php endif; ?>

                            <a
                                href="edit_regret.php?id=<?= (int) $regret["regret_id"] ?>"
                                class="ui-btn outline small"
                            >Edit</a>

                            <form
                                method="POST"
                                action="delete_regret.php"
                                onsubmit="return confirm('Delete this regret permanently? Its comments and helpful votes will also be deleted.');"
                            >
                                <?= csrf_field() ?>
                                <input
                                    type="hidden"
                                    name="regret_id"
                                    value="<?= (int) $regret["regret_id"] ?>"
                                >
                                <button type="submit" class="ui-btn danger small">Delete</button>
                            </form>
                        </div>
                    </div>
                </article>
                <?php $i++; ?>
            <?php endwhile; ?>
        </section>

    <?php else: ?>

        <section class="ui-card empty-box ui-in" style="--d: 0.15s;">
            <?php if ($filter === "all"): ?>
                <h2>You have not shared any regrets yet</h2>
                <p>Start with one experience and the lesson you learned from it.</p>
                <a href="create_regret.php" class="ui-btn primary">Share Your First Regret</a>
            <?php else: ?>
                <h2>No <?= htmlspecialchars($filter) ?> stories</h2>
                <p>Nothing to show in this tab.</p>
                <a href="my_regrets.php" class="ui-btn primary">See all my stories</a>
            <?php endif; ?>
        </section>

    <?php endif; ?>

</main>

<footer class="footer">
    <p>Learn from mistakes. Grow from experiences.</p>
    <p>&copy; <?= date("Y") ?> Regret Exchange</p>
</footer>

<script src="js/ui.js"></script>
</body>
</html>
<?php
$stmt->close();
$conn->close();
?>