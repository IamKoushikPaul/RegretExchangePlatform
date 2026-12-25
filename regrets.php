<?php
require_once __DIR__ . "/includes/session.php";
start_secure_session();
require_once __DIR__ . "/includes/database.php";
require_once __DIR__ . "/includes/helpers.php";

// Categories for the filter chips
$categoryList = [];
$result = $conn->query(
    "SELECT category_id, category_name
     FROM categories
     ORDER BY category_name ASC"
);

while ($result && $row = $result->fetch_assoc()) {
    $categoryList[] = $row;
}

// Selected category from the URL
$categoryId = filter_input(INPUT_GET, "category", FILTER_VALIDATE_INT);

if ($categoryId === false || ($categoryId !== null && $categoryId < 1)) {
    $categoryId = null;
}

// Search words from the URL (max 100 characters)
$search = mb_substr(trim($_GET["q"] ?? ""), 0, 100);

// Pagination
$perPage = 12;
$currentPageNum = max(1, (int) (filter_input(INPUT_GET, "page", FILTER_VALIDATE_INT) ?: 1));

// Build the WHERE clause step by step
$whereSql = " FROM regrets r
              JOIN categories c ON r.category_id = c.category_id
              JOIN users u ON r.user_id = u.user_id
              WHERE r.status = 'published'";

$types = "";
$params = [];

if ($categoryId !== null) {
    $whereSql .= " AND r.category_id = ?";
    $types .= "i";
    $params[] = $categoryId;
}

if ($search !== "") {
    // Escape % and _ so they are searched as normal characters
    $like = "%" . addcslashes($search, "%_\\") . "%";

    $whereSql .= " AND (r.title LIKE ?
                    OR r.lesson LIKE ?
                    OR r.what_happened LIKE ?
                    OR r.advice LIKE ?)";
    $types .= "ssss";
    array_push($params, $like, $like, $like, $like);
}

// Total matching stories for pagination
$countStmt = $conn->prepare("SELECT COUNT(*)" . $whereSql);
if ($params) {
    $countStmt->bind_param($types, ...$params);
}
$countStmt->execute();
$resultCount = (int) $countStmt->get_result()->fetch_row()[0];
$countStmt->close();

$totalPages = max(1, (int) ceil($resultCount / $perPage));
if ($currentPageNum > $totalPages) {
    $currentPageNum = $totalPages;
}
$offset = ($currentPageNum - 1) * $perPage;

$sql = "SELECT
            r.regret_id,
            r.title,
            r.lesson,
            r.created_at,
            c.category_name,
            u.name AS author_name,
            (SELECT COUNT(*) FROM supports s
              WHERE s.regret_id = r.regret_id) AS support_count,
            (SELECT COUNT(*) FROM comments cm
              WHERE cm.regret_id = r.regret_id
                AND cm.status = 'visible') AS comment_count"
     . $whereSql
     . " ORDER BY r.created_at DESC LIMIT ? OFFSET ?";

$pageTypes = $types . "ii";
$pageParams = array_merge($params, [$perPage, $offset]);

$stmt = $conn->prepare($sql);
$stmt->bind_param($pageTypes, ...$pageParams);
$stmt->execute();
$regrets = $stmt->get_result();

// Safe text with searched words highlighted (matches raw text BEFORE HTML escaping
// so entities like &amp;, &quot;, &lt; are never corrupted by <mark> tags).
function highlight(string $text, string $term): string
{
    if ($term === "") {
        return htmlspecialchars($text);
    }

    $pattern = "/(" . preg_quote($term, "/") . ")/iu";
    $parts = preg_split($pattern, $text, -1, PREG_SPLIT_DELIM_CAPTURE);

    if ($parts === false) {
        return htmlspecialchars($text);
    }

    $out = "";
    foreach ($parts as $i => $part) {
        $safe = htmlspecialchars($part);
        $out .= ($i % 2 === 1) ? "<mark>" . $safe . "</mark>" : $safe;
    }

    return $out;
}

// Link for a category chip (keeps the search words)
function chip_link(?int $id, string $search): string
{
    $query = [];

    if ($id !== null) {
        $query["category"] = $id;
    }

    if ($search !== "") {
        $query["q"] = $search;
    }

    return "regrets.php" . ($query ? "?" . http_build_query($query) : "");
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Explore Regrets | Regret Exchange</title>
    <?php require __DIR__ . "/includes/social_meta.php"; ?>
    <link rel="stylesheet" href="css/style.css">

    <style>
        /* Search bar inside the banner */
        .hero-search {
            display: flex;
            gap: 10px;
            max-width: 640px;
            margin-top: 22px;
            padding: 8px;
            border-radius: 14px;
            background: rgba(255, 255, 255, 0.95);
            box-shadow: 0 12px 28px rgba(0, 0, 0, 0.2);
        }

        .hero-search input[type="search"] {
            flex: 1;
            min-width: 0;
            padding: 12px 14px;
            border: none;
            border-radius: 10px;
            background: transparent;
            color: #1e293b;
            font: inherit;
            outline: none;
        }

        .hero-search button {
            border: none;
            white-space: nowrap;
        }

        /* Category chips */
        .chips {
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
            margin-bottom: 22px;
        }

        .chip {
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

        .chip:hover {
            border-color: #7c3aed;
            color: #6d28d9;
            transform: translateY(-2px);
        }

        .chip.active {
            border-color: transparent;
            background: linear-gradient(135deg, #7c3aed, #a855f7);
            color: #ffffff;
            box-shadow: 0 6px 14px rgba(124, 58, 237, 0.3);
        }

        .results-line {
            margin: 0 0 18px;
            color: #64748b;
        }

        .results-line a {
            margin-left: 8px;
            color: #6d28d9;
            font-weight: 600;
        }

        /* Story cards */
        .stories-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(310px, 1fr));
            gap: 22px;
        }

        .story {
            display: flex;
            flex-direction: column;
        }

        .story-top {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            margin-bottom: 14px;
        }

        .story-date {
            color: #94a3b8;
            font-size: 13px;
        }

        .story h2 {
            margin: 0 0 10px;
            font-size: 20px;
            line-height: 1.3;
        }

        .story h2 a {
            color: #1e293b;
            text-decoration: none;
        }

        .story h2 a:hover {
            color: #6d28d9;
        }

        .story p {
            flex: 1;
            margin: 0 0 18px;
            color: #64748b;
            font-size: 15px;
        }

        .story mark {
            padding: 0 3px;
            border-radius: 4px;
            background: #fef08a;
            color: inherit;
        }

        .story-bottom {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            padding-top: 14px;
            border-top: 1px solid #eef2f7;
        }

        .author {
            display: flex;
            align-items: center;
            gap: 10px;
            min-width: 0;
            font-size: 14px;
            color: #334155;
        }

        .author span:last-child {
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
        }

        .author-dot {
            display: flex;
            flex-shrink: 0;
            align-items: center;
            justify-content: center;
            width: 32px;
            height: 32px;
            border-radius: 50%;
            background: linear-gradient(135deg, #7c3aed, #c084fc);
            color: #ffffff;
            font-size: 14px;
            font-weight: 700;
        }

        .story-stats {
            display: flex;
            gap: 12px;
            flex-shrink: 0;
            color: #94a3b8;
            font-size: 13px;
        }

        .story-read {
            display: inline-block;
            margin-top: 14px;
            color: #6d28d9;
            font-weight: 700;
            text-decoration: none;
        }

        .story-read span {
            display: inline-block;
            transition: transform 0.25s ease;
        }

        .story:hover .story-read span {
            transform: translateX(5px);
        }

        .empty-box {
            padding: 50px 20px;
            text-align: center;
        }

        .empty-box h2 {
            margin-bottom: 8px;
        }

        .empty-box p {
            margin-bottom: 20px;
            color: #64748b;
        }

        @media (max-width: 600px) {
            .hero-search {
                flex-direction: column;
            }
        }
    </style>
</head>
<body>

<?php require __DIR__ . "/includes/page_bg.php"; ?>
<?php require __DIR__ . "/includes/navbar.php"; ?>

<main class="ui-page">

    <section class="page-hero">
        <span class="hero-eyebrow">Real experiences</span>
        <h1>Explore Regrets</h1>
        <p>
            Discover real experiences, learn valuable lessons,
            and make better decisions.
        </p>

        <form method="GET" action="regrets.php" class="hero-search">
            <?php if ($categoryId !== null): ?>
                <input type="hidden" name="category" value="<?= $categoryId ?>">
            <?php endif; ?>

            <input
                type="search"
                name="q"
                placeholder="Search by title, lesson or advice..."
                maxlength="100"
                value="<?= htmlspecialchars($search) ?>"
                aria-label="Search stories"
            >
            <button type="submit" class="ui-btn primary">Search</button>
        </form>
    </section>

    <nav class="chips ui-in" style="--d: 0.15s;" aria-label="Categories">
        <a
            href="<?= htmlspecialchars(chip_link(null, $search)) ?>"
            class="chip <?= $categoryId === null ? "active" : "" ?>"
        >All</a>

        <?php foreach ($categoryList as $category): ?>
            <a
                href="<?= htmlspecialchars(chip_link((int) $category["category_id"], $search)) ?>"
                class="chip <?= $categoryId === (int) $category["category_id"] ? "active" : "" ?>"
            ><?= htmlspecialchars($category["category_name"]) ?></a>
        <?php endforeach; ?>
    </nav>

    <?php if ($search !== "" || $categoryId !== null): ?>
        <p class="results-line">
            <strong><?= $resultCount ?></strong>
            <?= $resultCount === 1 ? "story" : "stories" ?> found<?php
            if ($search !== ""): ?>
                for &ldquo;<?= htmlspecialchars($search) ?>&rdquo;<?php
            endif; ?>
            <a href="regrets.php">Clear filters</a>
        </p>
    <?php endif; ?>

    <?php if ($resultCount > 0): ?>

        <section class="stories-grid">

            <?php $i = 0; ?>
            <?php while ($regret = $regrets->fetch_assoc()): ?>
                <?php
                    $storyUrl = "regret.php?id=" . (int) $regret["regret_id"];
                    $initial = mb_strtoupper(mb_substr($regret["author_name"], 0, 1));
                ?>
                <article
                    class="ui-card hover story ui-in"
                    style="--d: <?= min($i, 9) * 0.06 ?>s;"
                >
                    <div class="story-top">
                        <span class="ui-tag">
                            <?= htmlspecialchars($regret["category_name"]) ?>
                        </span>
                        <span class="story-date">
                            <?= htmlspecialchars(date(
                                "d M Y",
                                strtotime($regret["created_at"])
                            )) ?>
                        </span>
                    </div>

                    <h2>
                        <a href="<?= $storyUrl ?>">
                            <?= highlight($regret["title"], $search) ?>
                        </a>
                    </h2>

                    <p>
                        <?= highlight(
                            mb_strimwidth($regret["lesson"], 0, 140, "..."),
                            $search
                        ) ?>
                    </p>

                    <div class="story-bottom">
                        <div class="author">
                            <span class="author-dot"><?= htmlspecialchars($initial) ?></span>
                            <span><?= htmlspecialchars($regret["author_name"]) ?></span>
                        </div>

                        <div class="story-stats">
                            <span title="Helpful votes">
                                &hearts; <?= (int) $regret["support_count"] ?>
                            </span>
                            <span title="Comments">
                                <?= (int) $regret["comment_count"] ?>
                                <?= (int) $regret["comment_count"] === 1 ? "comment" : "comments" ?>
                            </span>
                        </div>
                    </div>

                    <a href="<?= $storyUrl ?>" class="story-read">
                        Read story <span>&rarr;</span>
                    </a>
                </article>
                <?php $i++; ?>
            <?php endwhile; ?>

        </section>

        <?php if ($totalPages > 1): ?>
            <?php
                $pgParams = [];
                if ($categoryId !== null) { $pgParams["category"] = $categoryId; }
                if ($search !== "") { $pgParams["q"] = $search; }
            ?>
            <nav class="chips" style="justify-content:center;margin-top:26px;" aria-label="Pagination">
                <?php if ($currentPageNum > 1): ?>
                    <a class="chip" href="<?= htmlspecialchars(page_url("regrets.php", $pgParams, $currentPageNum - 1)) ?>">&larr; Prev</a>
                <?php endif; ?>
                <?php for ($p = max(1, $currentPageNum - 2); $p <= min($totalPages, $currentPageNum + 2); $p++): ?>
                    <a class="chip <?= $p === $currentPageNum ? "active" : "" ?>" href="<?= htmlspecialchars(page_url("regrets.php", $pgParams, $p)) ?>"><?= $p ?></a>
                <?php endfor; ?>
                <?php if ($currentPageNum < $totalPages): ?>
                    <a class="chip" href="<?= htmlspecialchars(page_url("regrets.php", $pgParams, $currentPageNum + 1)) ?>">Next &rarr;</a>
                <?php endif; ?>
            </nav>
        <?php endif; ?>

    <?php else: ?>

        <section class="ui-card empty-box ui-in">
            <h2>No stories found</h2>
            <p>
                No stories match your search. Try different words,
                another category, or check back later.
            </p>
            <a href="regrets.php" class="ui-btn primary">View all stories</a>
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