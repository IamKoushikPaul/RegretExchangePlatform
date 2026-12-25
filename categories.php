<?php
require_once __DIR__ . "/includes/session.php";
start_secure_session();

require_once __DIR__ . "/includes/database.php";

// Every category with the number of published stories in it
$result = $conn->query("
    SELECT c.category_id,
           c.category_name,
           c.description,
           COUNT(r.regret_id) AS story_count
    FROM categories c
    LEFT JOIN regrets r
        ON r.category_id = c.category_id AND r.status = 'published'
    GROUP BY c.category_id, c.category_name, c.description
    ORDER BY c.category_id ASC
");

$categories = [];
$totalStories = 0;

while ($result && $row = $result->fetch_assoc()) {
    $categories[] = $row;
    $totalStories += (int) $row["story_count"];
}

// A colour for each card (the list repeats if there are more categories)
$colors = [
    "#7c3aed", "#c026d3", "#ec4899", "#f59e0b",
    "#10b981", "#a855f7", "#ef4444", "#14b8a6",
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Categories | Regret Exchange</title>
    <?php require __DIR__ . "/includes/social_meta.php"; ?>
    <link rel="stylesheet" href="css/style.css">

    <style>
        .categories-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(250px, 1fr));
            gap: 22px;
        }

        .category-tile {
            position: relative;
            display: flex;
            flex-direction: column;
            overflow: hidden;
            padding: 26px 24px 22px;
            text-decoration: none;
            color: inherit;
        }

        /* Coloured line on top that grows when the mouse is over the card */
        .category-tile::before {
            content: "";
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 5px;
            background: var(--accent);
            transform: scaleX(0.25);
            transform-origin: left;
            transition: transform 0.35s ease;
        }

        .category-tile:hover::before {
            transform: scaleX(1);
        }

        .category-badge {
            display: flex;
            align-items: center;
            justify-content: center;
            width: 52px;
            height: 52px;
            margin-bottom: 16px;
            border-radius: 14px;
            background: var(--accent);
            color: #ffffff;
            font-size: 22px;
            font-weight: 800;
            box-shadow: 0 8px 18px rgba(15, 23, 42, 0.15);
            transition: transform 0.3s ease;
        }

        .category-tile:hover .category-badge {
            transform: rotate(-6deg) scale(1.08);
        }

        .category-tile h2 {
            margin: 0 0 8px;
            font-size: 21px;
            color: #1e293b;
        }

        .category-tile p {
            flex: 1;
            margin: 0 0 18px;
            color: #64748b;
            font-size: 14px;
        }

        .category-footer {
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding-top: 14px;
            border-top: 1px solid #eef2f7;
            font-size: 14px;
        }

        .category-count {
            color: #475569;
            font-weight: 600;
        }

        .category-go {
            color: var(--accent);
            font-weight: 700;
            transition: transform 0.25s ease;
        }

        .category-tile:hover .category-go {
            transform: translateX(5px);
        }
    </style>
</head>
<body>

<?php require __DIR__ . "/includes/page_bg.php"; ?>
<?php require __DIR__ . "/includes/navbar.php"; ?>

<main class="ui-page">

    <section class="page-hero">
        <span class="hero-eyebrow">Browse by topic</span>
        <h1>Explore Categories</h1>
        <p>
            Pick a topic and read stories from people who learned
            the hard way. <?= count($categories) ?> categories,
            <?= $totalStories ?> published
            <?= $totalStories === 1 ? "story" : "stories" ?>.
        </p>
    </section>

    <?php if ($categories): ?>

        <div class="categories-grid">
            <?php foreach ($categories as $index => $category): ?>
                <?php
                    $color = $colors[$index % count($colors)];
                    $count = (int) $category["story_count"];
                    $letter = mb_strtoupper(mb_substr($category["category_name"], 0, 1));
                ?>
                <a
                    class="ui-card hover category-tile ui-in"
                    style="--accent: <?= $color ?>; --d: <?= min($index, 10) * 0.07 ?>s;"
                    href="regrets.php?category=<?= (int) $category["category_id"] ?>"
                >
                    <span class="category-badge"><?= htmlspecialchars($letter) ?></span>

                    <h2><?= htmlspecialchars($category["category_name"]) ?></h2>
                    <p><?= htmlspecialchars($category["description"] ?? "") ?></p>

                    <div class="category-footer">
                        <span class="category-count">
                            <?= $count ?> <?= $count === 1 ? "story" : "stories" ?>
                        </span>
                        <span class="category-go">Browse &rarr;</span>
                    </div>
                </a>
            <?php endforeach; ?>
        </div>

    <?php else: ?>

        <div class="alert alert-info">
            <div class="alert-text">No categories found.</div>
        </div>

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
$conn->close();
?>