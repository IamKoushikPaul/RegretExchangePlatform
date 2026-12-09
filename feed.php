<?php
session_start();

require_once __DIR__ . "/includes/database.php";
require_once __DIR__ . "/includes/csrf.php";
require_once __DIR__ . "/includes/feed_lib.php";

// The feed is for logged-in users only
if (!isset($_SESSION["user_id"])) {
    header("Location: login.php");
    exit;
}

$userId   = (int) $_SESSION["user_id"];
$userName = $_SESSION["user_name"] ?? "User";
$isAdmin  = ($_SESSION["user_role"] ?? "") === "admin";
$firstName = explode(" ", trim($userName))[0] ?: "friend";

// Which tab: all / saved / mine, or one single post (a shared link)
$filter  = $_GET["filter"] ?? "all";
$filter  = in_array($filter, ["all", "saved", "mine"], true) ? $filter : "all";
$onePost = ctype_digit($_GET["post"] ?? "") ? (int) $_GET["post"] : 0;

if ($onePost > 0) {
    $filter = "one";
}

// My picture (for the "write a post" box)
$stmt = $conn->prepare("SELECT profile_picture FROM users WHERE user_id = ?");
$stmt->bind_param("i", $userId);
$stmt->execute();
$me = $stmt->get_result()->fetch_assoc();
$stmt->close();

// First page of posts
$setupNeeded = false;
$page = ["items" => [], "next" => 0];

try {
    $page = feed_fetch($conn, $userId, $filter, 0, $onePost);
} catch (Throwable $e) {
    $setupNeeded = true;
}

$tabs = [
    "all"   => "For you",
    "saved" => "Saved",
    "mine"  => "My posts",
];

$emptyText = [
    "all"   => ["Nothing here yet", "Be the first one to share a thought or a regret story with the community."],
    "saved" => ["Nothing saved yet", "Tap Save on any post and it will wait for you here."],
    "mine"  => ["You haven't posted yet", "Share a short thought to get started."],
    "one"   => ["Post not found", "It may have been deleted."],
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Feed | Regret Exchange</title>
    <link rel="stylesheet" href="css/style.css">
    <link rel="stylesheet" href="css/feed.css?v=<?= @filemtime(__DIR__ . "/css/feed.css") ?: 1 ?>">
</head>
<body>

<?php require __DIR__ . "/includes/page_bg.php"; ?>
<?php require __DIR__ . "/includes/navbar.php"; ?>

<main class="ui-page fd-page">

    <section class="fd-wrap">

        <?php if ($setupNeeded): ?>
            <div class="fd-card fd-empty">
                <div class="fd-empty-icon">🛠️</div>
                <h3>One last step</h3>
                <p>The Feed tables are not in your database yet. Open phpMyAdmin, choose the
                   <b>regret_exchange</b> database, open the <b>SQL</b> tab, paste the content of
                   <b>feed_setup.sql</b> and press <b>Go</b>. Then refresh this page.</p>
            </div>
        <?php else: ?>

        <!-- ================= Write a post ================= -->
        <?php if ($filter !== "one"): ?>
        <form class="fd-card fd-composer" id="fd-composer" enctype="multipart/form-data" autocomplete="off">
            <?= csrf_field() ?>

            <div class="fd-composer-top">
                <?= feed_avatar($userName, $me["profile_picture"] ?? null) ?>
                <textarea name="caption" id="fd-caption" rows="2" maxlength="2000"
                          data-hello="What’s on your mind, <?= htmlspecialchars($firstName) ?>?"
                          placeholder="What’s on your mind, <?= htmlspecialchars($firstName) ?>?"></textarea>
            </div>

            <!-- short thought: feeling + colourful card -->
            <div class="fd-mood-panel" id="fd-mood-panel" hidden>
                <div class="fd-mood-card bg-violet" id="fd-mood-card">
                    <span class="fd-mood-emoji" id="fd-mood-emoji">💭</span>
                    <p id="fd-mood-text">Your short thought will look like this</p>
                </div>

                <div class="fd-chip-row">
                    <span class="fd-chip-label">Feeling</span>
                    <div class="fd-chips" id="fd-mood">
                        <?php foreach (FEED_MOODS as $key => [$emoji, $label]): ?>
                            <button type="button" data-v="<?= $key ?>" data-emoji="<?= $emoji ?>"><?= $emoji ?> <?= htmlspecialchars($label) ?></button>
                        <?php endforeach; ?>
                    </div>
                </div>

                <div class="fd-chip-row">
                    <span class="fd-chip-label">Colour</span>
                    <div class="fd-chips fd-swatches" id="fd-bg">
                        <?php foreach (FEED_BGS as $i => $key): ?>
                            <button type="button" data-v="<?= $key ?>" class="bg-<?= $key ?> <?= $i === 0 ? "on" : "" ?>" aria-label="<?= ucfirst($key) ?>"></button>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>

            <?php if (FEED_ALLOW_PHOTOS): ?>
            <!-- picture + live preview of the text on it -->
            <div class="fd-preview" id="fd-preview" hidden>
                <div class="fd-media">
                    <img id="fd-preview-img" alt="Preview">
                    <div class="fd-overlay pos-center st-shadow" id="fd-preview-overlay"><span></span></div>
                </div>
                <button type="button" class="fd-remove" id="fd-remove" aria-label="Remove photo">&times;</button>

                <div class="fd-tools">
                    <input type="text" id="fd-overlay-text" name="overlay_text" maxlength="140"
                           placeholder="Write on the photo (optional)">

                    <div class="fd-chip-row">
                        <span class="fd-chip-label">Place</span>
                        <div class="fd-chips" id="fd-pos">
                            <button type="button" data-v="top">Top</button>
                            <button type="button" data-v="center" class="on">Middle</button>
                            <button type="button" data-v="bottom">Bottom</button>
                        </div>
                    </div>

                    <div class="fd-chip-row">
                        <span class="fd-chip-label">Style</span>
                        <div class="fd-chips" id="fd-style">
                            <button type="button" data-v="shadow" class="on st-shadow"><span>Aa</span></button>
                            <button type="button" data-v="bold"   class="st-bold"><span>Aa</span></button>
                            <button type="button" data-v="card"   class="st-card"><span>Aa</span></button>
                            <button type="button" data-v="sun"    class="st-sun"><span>Aa</span></button>
                        </div>
                    </div>
                </div>
            </div>

            <input type="hidden" name="overlay_pos" id="fd-pos-input" value="center">
            <input type="hidden" name="overlay_style" id="fd-style-input" value="shadow">
            <input type="file" name="image" id="fd-file" accept="image/jpeg,image/png,image/webp" hidden>
            <?php endif; ?>

            <input type="hidden" name="mood" id="fd-mood-input" value="">
            <input type="hidden" name="bg" id="fd-bg-input" value="">

            <div class="fd-composer-bottom">
                <button type="button" class="fd-photo-btn" id="fd-feeling-btn" aria-pressed="false">
                    <span aria-hidden="true">😊</span> Feeling
                </button>

                <?php if (FEED_ALLOW_PHOTOS): ?>
                <label for="fd-file" class="fd-photo-btn">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="16" rx="3"/><circle cx="9" cy="10" r="2"/><path d="M21 16l-5-5-8 9"/></svg>
                    Photo
                </label>
                <?php endif; ?>

                <span class="fd-count" id="fd-count">0 / 2000</span>
                <button type="submit" class="fd-post-btn" id="fd-submit">Post</button>
            </div>

            <p class="fd-error" id="fd-error" hidden></p>
        </form>

        <!-- ================= Tabs ================= -->
        <nav class="fd-tabs" aria-label="Feed tabs">
            <?php foreach ($tabs as $key => $label): ?>
                <a href="feed.php<?= $key === "all" ? "" : "?filter=" . $key ?>"
                   class="<?= $filter === $key ? "on" : "" ?>"><?= $label ?></a>
            <?php endforeach; ?>
        </nav>
        <?php else: ?>
            <p><a class="fd-back" href="feed.php">&larr; Back to feed</a></p>
        <?php endif; ?>

        <!-- ================= Posts ================= -->
        <div id="fd-list">
            <?php foreach ($page["items"] as $item): ?>
                <?= feed_render_item($item, $userId, $isAdmin) ?>
            <?php endforeach; ?>
        </div>

        <div class="fd-card fd-empty" id="fd-empty" <?= $page["items"] ? "hidden" : "" ?>>
            <div class="fd-empty-icon">🌱</div>
            <h3><?= htmlspecialchars($emptyText[$filter][0]) ?></h3>
            <p><?= htmlspecialchars($emptyText[$filter][1]) ?></p>
        </div>

        <div id="fd-sentinel" data-next="<?= (int) $page["next"] ?>" data-filter="<?= htmlspecialchars($filter) ?>"
             <?= $page["next"] ? "" : "hidden" ?>>
            <span class="fd-spinner" aria-hidden="true"></span>
            <button type="button" id="fd-more" class="fd-more">Load more</button>
        </div>

        <?php endif; ?>
    </section>

</main>

<footer class="footer">
    <p>Learn from mistakes. Grow from experiences.</p>
    <p>&copy; <?= date("Y") ?> Regret Exchange</p>
</footer>

<script>window.FEED_CSRF = <?= json_encode(csrf_token()) ?>;</script>
<script src="js/ui.js"></script>
<script src="js/feed.js?v=<?= @filemtime(__DIR__ . "/js/feed.js") ?: 1 ?>"></script>
</body>
</html>
<?php $conn->close(); ?>