<?php
// Shared helpers for the Feed (feed.php and feed_api.php)

const FEED_DIR       = __DIR__ . "/../uploads/feed/";
const FEED_MAX_BYTES = 5 * 1024 * 1024; // 5 MB
const FEED_PAGE_SIZE = 8;

// Photo posts use disk space. Set this to true to allow photos again.
const FEED_ALLOW_PHOTOS = false;

// "Feeling" choices for short thoughts (key => [emoji, label])
const FEED_MOODS = [
    "regretful"  => ["😔", "Regretful"],
    "hopeful"    => ["🌱", "Hopeful"],
    "grateful"   => ["🙏", "Grateful"],
    "sad"        => ["😢", "Sad"],
    "determined" => ["💪", "Determined"],
    "thoughtful" => ["🤔", "Thoughtful"],
    "happy"      => ["😊", "Happy"],
];

// Colourful backgrounds for short thoughts
const FEED_BGS = ["violet", "sunset", "ocean", "forest", "night", "rose"];

const FEED_SHORT_MAX = 280;

const FEED_POSITIONS = ["top", "center", "bottom"];
const FEED_STYLES    = ["shadow", "bold", "card", "sun"];

// "5 minutes ago", "2 days ago" ...
function feed_time_ago(int $seconds): string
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

function feed_picture_url(?string $file): ?string
{
    if ($file && preg_match('/^[a-f0-9]{32}\.(jpg|png|webp)$/', $file)) {
        return "uploads/avatars/" . $file;
    }

    return null;
}

// Round profile picture, or the first letter of the name
function feed_avatar(string $name, ?string $pictureFile, string $class = "fd-avatar"): string
{
    $url = feed_picture_url($pictureFile);

    if ($url) {
        return '<img class="' . $class . '" src="' . htmlspecialchars($url)
            . '" alt="' . htmlspecialchars($name) . '">';
    }

    $initial = htmlspecialchars(mb_strtoupper(mb_substr($name, 0, 1)) ?: "U");

    return '<span class="' . $class . ' initial">' . $initial . '</span>';
}

// ---------- Image upload ----------
// Returns the saved file name, or null (no file, or $error is filled).
function feed_save_image(array $file, string &$error): ?string
{
    $code = $file["error"] ?? UPLOAD_ERR_NO_FILE;

    if ($code === UPLOAD_ERR_NO_FILE) {
        return null;
    }

    if ($code === UPLOAD_ERR_INI_SIZE || $code === UPLOAD_ERR_FORM_SIZE) {
        $error = "The image must be 5 MB or smaller.";
        return null;
    }

    if ($code !== UPLOAD_ERR_OK) {
        $error = "Image upload failed. Please try again.";
        return null;
    }

    if ($file["size"] > FEED_MAX_BYTES) {
        $error = "The image must be 5 MB or smaller.";
        return null;
    }

    if (!is_uploaded_file($file["tmp_name"])) {
        $error = "Invalid upload.";
        return null;
    }

    // Check the real file content, not the file name
    $info = @getimagesize($file["tmp_name"]);
    $allowed = [
        IMAGETYPE_JPEG => "jpg",
        IMAGETYPE_PNG  => "png",
        IMAGETYPE_WEBP => "webp",
    ];

    if (!$info || !isset($allowed[$info[2]])) {
        $error = "Please choose a JPG, PNG or WEBP image.";
        return null;
    }

    $type = $info[2];

    if (!is_dir(FEED_DIR)) {
        mkdir(FEED_DIR, 0755, true);
    }

    // Never let PHP run inside the upload folder
    $htaccess = FEED_DIR . ".htaccess";
    if (!file_exists($htaccess)) {
        file_put_contents(
            $htaccess,
            "<FilesMatch \"\\.(php|phtml|phar)$\">\n" .
            "    Require all denied\n" .
            "</FilesMatch>\n"
        );
    }

    $fileName = bin2hex(random_bytes(16)) . "." . $allowed[$type];
    $dest = FEED_DIR . $fileName;
    $saved = false;

    // Re-save the picture with GD (when available): this removes hidden
    // data such as GPS location and shrinks very large photos.
    $canGd = function_exists("imagecreatefromstring") && function_exists("imagescale");

    if ($canGd && ($type !== IMAGETYPE_WEBP || function_exists("imagewebp"))) {
        $img = @imagecreatefromstring((string) file_get_contents($file["tmp_name"]));

        if ($img) {
            if ($type === IMAGETYPE_JPEG && function_exists("exif_read_data")) {
                $exif = @exif_read_data($file["tmp_name"]);
                $angle = [3 => 180, 6 => -90, 8 => 90][$exif["Orientation"] ?? 1] ?? 0;

                if ($angle !== 0) {
                    $rotated = imagerotate($img, $angle, 0);
                    if ($rotated) {
                        $img = $rotated;
                    }
                }
            }

            if ($type !== IMAGETYPE_JPEG) {
                imagealphablending($img, false);
                imagesavealpha($img, true);
            }

            if (imagesx($img) > 1600) {
                $scaled = imagescale($img, 1600);
                if ($scaled) {
                    if ($type !== IMAGETYPE_JPEG) {
                        imagealphablending($scaled, false);
                        imagesavealpha($scaled, true);
                    }
                    $img = $scaled;
                }
            }

            if ($type === IMAGETYPE_JPEG) {
                $saved = imagejpeg($img, $dest, 85);
            } elseif ($type === IMAGETYPE_PNG) {
                $saved = imagepng($img, $dest, 6);
            } else {
                $saved = imagewebp($img, $dest, 85);
            }
        }
    }

    if (!$saved && !move_uploaded_file($file["tmp_name"], $dest)) {
        $error = "Could not save the image.";
        return null;
    }

    return $fileName;
}

function feed_delete_image(?string $fileName): void
{
    if ($fileName && preg_match('/^[a-f0-9]{32}\.(jpg|png|webp)$/', $fileName)) {
        @unlink(FEED_DIR . $fileName);
    }
}

// Older databases do not have the "mood" and "bg" columns yet.
// This adds them automatically the first time someone posts.
function feed_ensure_columns(mysqli $conn): void
{
    foreach (["mood" => "overlay_style", "bg" => "mood"] as $column => $after) {
        $res = $conn->query("SHOW COLUMNS FROM feed_posts LIKE '" . $column . "'");

        if ($res && $res->num_rows === 0) {
            $conn->query(
                "ALTER TABLE feed_posts ADD COLUMN " . $column .
                " VARCHAR(20) NOT NULL DEFAULT '' AFTER " . $after
            );
        }
    }
}

// ---------- Read the feed ----------
// The feed mixes two kinds of cards, newest first:
//   "p" = a feed post (a short thought or a photo)
//   "s" = a published regret story written by a user
// $filter: all | saved | mine | one   ($postId is used by "one")
// Paging uses $offset. Returns "items" and "next" (the next offset, 0 = no more).
function feed_fetch(
    mysqli $conn,
    int $viewerId,
    string $filter,
    int $offset = 0,
    int $postId = 0
): array {
    $order = [];  // list of [kind, id] in the order to show

    if ($filter === "one") {
        $order[] = ["p", $postId];
        $next = 0;
    } else {
        $parts  = [];
        $types  = "";
        $params = [];

        $postSql = "SELECT 'p' AS kind, p.post_id AS id, p.created_at AS ts
                    FROM feed_posts p WHERE p.status = 'visible'";
        $storySql = "SELECT 's' AS kind, r.regret_id AS id, r.created_at AS ts
                     FROM regrets r WHERE r.status = 'published'";

        if ($filter === "saved") {
            // Only feed posts can be saved
            $parts[] = $postSql . " AND EXISTS (SELECT 1 FROM feed_saves fs
                                   WHERE fs.post_id = p.post_id AND fs.user_id = ?)";
            $types .= "i";
            $params[] = $viewerId;
        } elseif ($filter === "mine") {
            $parts[] = $postSql . " AND p.user_id = ?";
            $parts[] = $storySql . " AND r.user_id = ?";
            $types .= "ii";
            $params[] = $viewerId;
            $params[] = $viewerId;
        } else {
            $parts[] = $postSql;
            $parts[] = $storySql;
        }

        $limit = FEED_PAGE_SIZE + 1;
        $types .= "ii";
        $params[] = $limit;
        $params[] = $offset;

        $sql = implode(" UNION ALL ", $parts) . " ORDER BY ts DESC, id DESC LIMIT ? OFFSET ?";

        $stmt = $conn->prepare($sql);
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();

        $next = 0;

        if (count($rows) > FEED_PAGE_SIZE) {
            array_pop($rows);
            $next = $offset + FEED_PAGE_SIZE;
        }

        foreach ($rows as $row) {
            $order[] = [$row["kind"], (int) $row["id"]];
        }
    }

    // ----- load the details of the feed posts -----
    $postIds  = [];
    $storyIds = [];

    foreach ($order as [$kind, $id]) {
        if ($kind === "p") {
            $postIds[] = (int) $id;
        } else {
            $storyIds[] = (int) $id;
        }
    }

    $posts = [];

    if ($postIds) {
        $in = implode(",", $postIds); // whole numbers only

        $stmt = $conn->prepare("
            SELECT p.*,
                   u.name            AS author_name,
                   u.profile_picture AS author_picture,
                   TIMESTAMPDIFF(SECOND, p.created_at, NOW()) AS seconds_ago,
                   (SELECT COUNT(*) FROM feed_likes l
                     WHERE l.post_id = p.post_id) AS like_count,
                   (SELECT COUNT(*) FROM feed_comments c
                     WHERE c.post_id = p.post_id AND c.status = 'visible') AS comment_count,
                   EXISTS (SELECT 1 FROM feed_likes l2
                            WHERE l2.post_id = p.post_id AND l2.user_id = ?) AS liked,
                   EXISTS (SELECT 1 FROM feed_saves s2
                            WHERE s2.post_id = p.post_id AND s2.user_id = ?) AS saved
            FROM feed_posts p
            JOIN users u ON u.user_id = p.user_id
            WHERE p.status = 'visible' AND p.post_id IN ($in)
        ");
        $stmt->bind_param("ii", $viewerId, $viewerId);
        $stmt->execute();

        foreach ($stmt->get_result()->fetch_all(MYSQLI_ASSOC) as $row) {
            $posts[(int) $row["post_id"]] = $row;
        }

        $stmt->close();
    }

    // ----- load the details of the regret stories -----
    $stories = [];

    if ($storyIds) {
        $in = implode(",", $storyIds);

        $stmt = $conn->prepare("
            SELECT r.regret_id, r.user_id, r.title, r.what_happened, r.lesson,
                   u.name            AS author_name,
                   u.profile_picture AS author_picture,
                   c.category_name,
                   TIMESTAMPDIFF(SECOND, r.created_at, NOW()) AS seconds_ago,
                   (SELECT COUNT(*) FROM supports s
                     WHERE s.regret_id = r.regret_id) AS help_count,
                   (SELECT COUNT(*) FROM comments cm
                     WHERE cm.regret_id = r.regret_id AND cm.status = 'visible') AS comment_count,
                   EXISTS (SELECT 1 FROM supports s2
                            WHERE s2.regret_id = r.regret_id AND s2.user_id = ?) AS helped
            FROM regrets r
            JOIN users u ON u.user_id = r.user_id
            JOIN categories c ON c.category_id = r.category_id
            WHERE r.status = 'published' AND r.regret_id IN ($in)
        ");
        $stmt->bind_param("i", $viewerId);
        $stmt->execute();

        foreach ($stmt->get_result()->fetch_all(MYSQLI_ASSOC) as $row) {
            $stories[(int) $row["regret_id"]] = $row;
        }

        $stmt->close();
    }

    // ----- put them back in order -----
    $items = [];

    foreach ($order as [$kind, $id]) {
        if ($kind === "p" && isset($posts[$id])) {
            $items[] = ["kind" => "p", "row" => $posts[$id]];
        } elseif ($kind === "s" && isset($stories[$id])) {
            $items[] = ["kind" => "s", "row" => $stories[$id]];
        }
    }

    return ["items" => $items, "next" => $next];
}

// One card of either kind
function feed_render_item(array $item, int $viewerId, bool $viewerIsAdmin): string
{
    return $item["kind"] === "s"
        ? feed_render_story($item["row"])
        : feed_render_post($item["row"], $viewerId, $viewerIsAdmin);
}

// ---------- A regret story card ----------
function feed_render_story(array $r): string
{
    $id       = (int) $r["regret_id"];
    $name     = htmlspecialchars($r["author_name"]);
    $title    = htmlspecialchars($r["title"]);
    $category = htmlspecialchars($r["category_name"]);
    $helps    = (int) $r["help_count"];
    $comments = (int) $r["comment_count"];
    $helped   = !empty($r["helped"]);

    $short = function (string $text, int $max): string {
        $text = trim(preg_replace('/\s+/u', " ", $text));

        return mb_strlen($text) > $max ? rtrim(mb_substr($text, 0, $max)) . "…" : $text;
    };

    $story  = htmlspecialchars($short((string) $r["what_happened"], 260));
    $lesson = htmlspecialchars($short((string) $r["lesson"], 170));

    ob_start();
    ?>
    <article class="fd-post fd-story" data-key="s<?= $id ?>" data-regret="<?= $id ?>">
        <header class="fd-post-head">
            <?= feed_avatar($r["author_name"], $r["author_picture"]) ?>
            <div class="fd-who">
                <div class="fd-who-line"><strong><?= $name ?></strong>
                    <span class="fd-feeling">shared a regret story</span></div>
                <span><?= htmlspecialchars(feed_time_ago((int) $r["seconds_ago"])) ?></span>
            </div>
            <span class="fd-story-tag"><?= $category ?></span>
        </header>

        <a class="fd-story-body" href="regret.php?id=<?= $id ?>">
            <h3><?= $title ?></h3>
            <p><?= $story ?></p>

            <?php if ($lesson !== ""): ?>
                <div class="fd-lesson">
                    <b>💡 Lesson learned</b>
                    <span><?= $lesson ?></span>
                </div>
            <?php endif; ?>

            <span class="fd-readmore">Read the full story <span aria-hidden="true">&rarr;</span></span>
        </a>

        <div class="fd-stats">
            <span><b class="fd-help-count"><?= $helps ?></b> <span class="fd-help-word"><?= $helps === 1 ? "person found this helpful" : "people found this helpful" ?></span></span>
            <a class="fd-link" href="regret.php?id=<?= $id ?>#comments"><b><?= $comments ?></b> <?= $comments === 1 ? "comment" : "comments" ?></a>
        </div>

        <div class="fd-actions">
            <button type="button" class="fd-action fd-helpful <?= $helped ? "on" : "" ?>" aria-pressed="<?= $helped ? "true" : "false" ?>">
                <svg viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" stroke-linejoin="round" stroke-linecap="round"><path d="M9 18h6M10 21h4M12 3a6 6 0 0 0-3.5 10.9c.6.5 1 1.2 1 2V16h5v-.1c0-.8.4-1.5 1-2A6 6 0 0 0 12 3z"/></svg>
                <span>Helpful</span>
            </button>
            <a class="fd-action" href="regret.php?id=<?= $id ?>#comments">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 12a8 8 0 0 1-11.6 7.1L4 20l1-4.6A8 8 0 1 1 21 12z"/></svg>
                <span>Comment</span>
            </a>
            <button type="button" class="fd-action fd-share" data-url="regret.php?id=<?= $id ?>">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 12v7a1 1 0 0 0 1 1h14a1 1 0 0 0 1-1v-7M16 6l-4-4-4 4M12 2v14"/></svg>
                <span>Share</span>
            </button>
        </div>
    </article>
    <?php

    return ob_get_clean();
}

// ---------- One feed post card (HTML) ----------
function feed_render_post(array $p, int $viewerId, bool $viewerIsAdmin): string
{
    $id        = (int) $p["post_id"];
    $name      = htmlspecialchars($p["author_name"]);
    $canDelete = $viewerIsAdmin || (int) $p["user_id"] === $viewerId;
    $caption   = trim((string) ($p["caption"] ?? ""));
    $image     = $p["image"] ?? "";
    $hasImage  = $image && preg_match('/^[a-f0-9]{32}\.(jpg|png|webp)$/', $image);
    $overlay   = trim((string) ($p["overlay_text"] ?? ""));
    $pos       = in_array($p["overlay_pos"], FEED_POSITIONS, true) ? $p["overlay_pos"] : "center";
    $style     = in_array($p["overlay_style"], FEED_STYLES, true) ? $p["overlay_style"] : "shadow";
    $moodKey   = $p["mood"] ?? "";
    $mood      = FEED_MOODS[$moodKey] ?? null;
    $bgKey     = in_array($p["bg"] ?? "", FEED_BGS, true) ? $p["bg"] : "";
    $likes     = (int) $p["like_count"];
    $comments  = (int) $p["comment_count"];
    $liked     = !empty($p["liked"]);
    $saved     = !empty($p["saved"]);

    ob_start();
    ?>
    <article class="fd-post" data-key="p<?= $id ?>" data-id="<?= $id ?>">
        <header class="fd-post-head">
            <?= feed_avatar($p["author_name"], $p["author_picture"]) ?>
            <div class="fd-who">
                <div class="fd-who-line"><strong><?= $name ?></strong>
                    <?php if ($mood): ?>
                        <span class="fd-feeling">is feeling <?= $mood[0] ?> <b><?= htmlspecialchars($mood[1]) ?></b></span>
                    <?php endif; ?>
                </div>
                <span><?= htmlspecialchars(feed_time_ago((int) $p["seconds_ago"])) ?></span>
            </div>
            <?php if ($canDelete): ?>
                <button type="button" class="fd-icon-btn fd-delete" title="Delete post" aria-label="Delete post">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 6h18M8 6V4h8v2M6 6l1 14h10l1-14M10 11v6M14 11v6"/></svg>
                </button>
            <?php endif; ?>
        </header>

        <?php if ($caption !== "" && $bgKey !== "" && !$hasImage): ?>
            <div class="fd-mood-card bg-<?= $bgKey ?>">
                <span class="fd-mood-emoji"><?= $mood ? $mood[0] : "💭" ?></span>
                <p><?= nl2br(htmlspecialchars($caption)) ?></p>
            </div>
        <?php elseif ($caption !== ""): ?>
            <p class="fd-caption <?= !$hasImage && mb_strlen($caption) <= 120 ? "big" : "" ?>"><?= nl2br(htmlspecialchars($caption)) ?></p>
        <?php endif; ?>

        <?php if ($hasImage): ?>
            <div class="fd-media">
                <img class="fd-img" src="uploads/feed/<?= htmlspecialchars($image) ?>" loading="lazy"
                     alt="Photo shared by <?= $name ?>">
                <?php if ($overlay !== ""): ?>
                    <div class="fd-overlay pos-<?= $pos ?> st-<?= $style ?>"><span><?= htmlspecialchars($overlay) ?></span></div>
                <?php endif; ?>
                <span class="fd-heart" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="currentColor"><path d="M12 21s-7.5-4.6-9.6-9.3C.9 8.2 3 4.5 6.6 4.5c2 0 3.6 1.1 5.4 3.1 1.8-2 3.4-3.1 5.4-3.1 3.6 0 5.7 3.7 4.2 7.2C19.5 16.4 12 21 12 21z"/></svg>
                </span>
            </div>
        <?php endif; ?>

        <div class="fd-stats">
            <span><b class="fd-like-count"><?= $likes ?></b> <span class="fd-like-word"><?= $likes === 1 ? "like" : "likes" ?></span></span>
            <button type="button" class="fd-link fd-comment-toggle">
                <b class="fd-comment-count"><?= $comments ?></b> <span class="fd-comment-word"><?= $comments === 1 ? "comment" : "comments" ?></span>
            </button>
        </div>

        <div class="fd-actions">
            <button type="button" class="fd-action fd-like <?= $liked ? "on" : "" ?>" aria-pressed="<?= $liked ? "true" : "false" ?>">
                <svg viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" stroke-linejoin="round"><path d="M12 21s-7.5-4.6-9.6-9.3C.9 8.2 3 4.5 6.6 4.5c2 0 3.6 1.1 5.4 3.1 1.8-2 3.4-3.1 5.4-3.1 3.6 0 5.7 3.7 4.2 7.2C19.5 16.4 12 21 12 21z"/></svg>
                <span>Like</span>
            </button>
            <button type="button" class="fd-action fd-comment-toggle">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 12a8 8 0 0 1-11.6 7.1L4 20l1-4.6A8 8 0 1 1 21 12z"/></svg>
                <span>Comment</span>
            </button>
            <button type="button" class="fd-action fd-save <?= $saved ? "on" : "" ?>" aria-pressed="<?= $saved ? "true" : "false" ?>">
                <svg viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" stroke-linejoin="round"><path d="M6 3h12v18l-6-4-6 4z"/></svg>
                <span><?= $saved ? "Saved" : "Save" ?></span>
            </button>
            <button type="button" class="fd-action fd-share">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 12v7a1 1 0 0 0 1 1h14a1 1 0 0 0 1-1v-7M16 6l-4-4-4 4M12 2v14"/></svg>
                <span>Share</span>
            </button>
        </div>

        <div class="fd-comments" hidden>
            <div class="fd-comment-list" aria-live="polite"></div>
            <div class="fd-comment-form">
                <input type="text" class="fd-comment-input" maxlength="1000" placeholder="Write a comment…" aria-label="Write a comment">
                <button type="button" class="fd-send">Post</button>
            </div>
        </div>
    </article>
    <?php

    return ob_get_clean();
}