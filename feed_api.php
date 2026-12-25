<?php
// All Feed actions that run in the background (no page reload).
// Answers with JSON.
require_once __DIR__ . "/includes/session.php";
start_secure_session();

require_once __DIR__ . "/includes/database.php";
require_once __DIR__ . "/includes/csrf.php";
require_once __DIR__ . "/includes/feed_lib.php";
require_once __DIR__ . "/includes/notify.php";
require_once __DIR__ . "/includes/helpers.php";

header("Content-Type: application/json; charset=utf-8");

function out(array $data, int $status = 200): void
{
    http_response_code($status);
    echo json_encode($data);
    exit;
}

if (!isset($_SESSION["user_id"])) {
    out(["ok" => false, "login" => true, "message" => "Please log in."], 401);
}

// Detect POST body exceeding post_max_size (PHP empties $_POST and $_FILES)
if (
    $_SERVER["REQUEST_METHOD"] === "POST"
    && empty($_POST)
    && empty($_FILES)
    && (int) ($_SERVER["CONTENT_LENGTH"] ?? 0) > 0
) {
    out(["ok" => false, "message" => "The uploaded request is too large."], 413);
}

$userId   = (int) $_SESSION["user_id"];
$userName = $_SESSION["user_name"] ?? "Someone";
$isAdmin  = ($_SESSION["user_role"] ?? "") === "admin";
$isPost   = $_SERVER["REQUEST_METHOD"] === "POST";
$action   = $isPost ? ($_POST["action"] ?? "") : ($_GET["action"] ?? "");

// Every action that changes data must be a POST with the CSRF token
$changing = ["post", "like", "save", "helpful", "comment_add", "comment_delete", "delete"];

if (in_array($action, $changing, true)) {
    if (!$isPost) {
        out(["ok" => false, "message" => "Invalid request."], 405);
    }

    if (!csrf_valid()) {
        out(["ok" => false, "message" => "Your session expired. Please refresh the page."], 400);
    }
}

function notify(mysqli $conn, int $toUser, string $message, ?string $link = null): void
{
    notify_user($conn, $toUser, $message, $link);
}

// Owner of a visible post, or null
function post_owner(mysqli $conn, int $postId): ?int
{
    $stmt = $conn->prepare("SELECT user_id FROM feed_posts WHERE post_id = ? AND status = 'visible'");
    $stmt->bind_param("i", $postId);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    return $row ? (int) $row["user_id"] : null;
}

function count_one(mysqli $conn, string $sql, int $postId): int
{
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("i", $postId);
    $stmt->execute();
    $n = (int) $stmt->get_result()->fetch_row()[0];
    $stmt->close();

    return $n;
}

$postId = (int) ($_POST["post_id"] ?? $_GET["post_id"] ?? 0);

try {
    switch ($action) {

        // ---------- More cards (endless scrolling) ----------
        case "load":
            $filter = $_GET["filter"] ?? "all";
            $filter = in_array($filter, ["all", "saved", "mine"], true) ? $filter : "all";
            $offset = max(0, (int) ($_GET["offset"] ?? 0));

            $page = feed_fetch($conn, $userId, $filter, $offset);
            $html = "";

            foreach ($page["items"] as $item) {
                $html .= feed_render_item($item, $userId, $isAdmin);
            }

            out(["ok" => true, "html" => $html, "next" => $page["next"]]);

        // ---------- New post (short thought, with a feeling and colour) ----------
        case "post":
            $caption = trim($_POST["caption"] ?? "");
            $overlay = trim($_POST["overlay_text"] ?? "");
            $pos     = $_POST["overlay_pos"] ?? "center";
            $style   = $_POST["overlay_style"] ?? "shadow";
            $mood    = $_POST["mood"] ?? "";
            $bg      = $_POST["bg"] ?? "";

            if (!in_array($pos, FEED_POSITIONS, true)) {
                $pos = "center";
            }
            if (!in_array($style, FEED_STYLES, true)) {
                $style = "shadow";
            }
            if (!isset(FEED_MOODS[$mood])) {
                $mood = "";
            }
            if (!in_array($bg, FEED_BGS, true)) {
                $bg = "";
            }

            // Short thought (feeling and/or colour): up to 280 characters
            $maxCaption = ($mood !== "" || $bg !== "") ? FEED_SHORT_MAX : 2000;

            if (mb_strlen($caption) > $maxCaption) {
                out(["ok" => false, "message" => "The text can be up to " . $maxCaption . " characters."], 400);
            }
            if (mb_strlen($overlay) > 140) {
                out(["ok" => false, "message" => "The text on the photo can be up to 140 characters."], 400);
            }

            // At most 15 posts per hour for one user
            $stmt = $conn->prepare("
                SELECT COUNT(*) FROM feed_posts
                WHERE user_id = ? AND created_at > (NOW() - INTERVAL 1 HOUR)
            ");
            $stmt->bind_param("i", $userId);
            $stmt->execute();
            $recent = (int) $stmt->get_result()->fetch_row()[0];
            $stmt->close();

            if ($recent >= 15) {
                out(["ok" => false, "message" => "You are posting very fast. Please wait a little."], 429);
            }

            // Photos save files on the server, so they can be switched off
            $image = null;
            $sentFile = ($_FILES["image"]["error"] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;

            if ($sentFile && !FEED_ALLOW_PHOTOS) {
                out(["ok" => false, "message" => "Photo posts are turned off. Please share a short thought instead."], 400);
            }

            if ($sentFile) {
                $error = "";
                $image = feed_save_image($_FILES["image"], $error);

                if ($error !== "") {
                    out(["ok" => false, "message" => $error], 400);
                }
            }

            if ($caption === "" && $image === null) {
                out(["ok" => false, "message" => "Write something first."], 400);
            }

            if ($image === null) {
                $overlay = "";
            } else {
                $bg = ""; // a coloured card is only for posts without a photo
            }

            if (feed_has_mood_columns($conn)) {
                $stmt = $conn->prepare("
                    INSERT INTO feed_posts
                        (user_id, caption, image, overlay_text, overlay_pos, overlay_style, mood, bg)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?)
                ");
                $stmt->bind_param("isssssss", $userId, $caption, $image, $overlay, $pos, $style, $mood, $bg);
            } else {
                $stmt = $conn->prepare("
                    INSERT INTO feed_posts
                        (user_id, caption, image, overlay_text, overlay_pos, overlay_style)
                    VALUES (?, ?, ?, ?, ?, ?)
                ");
                $stmt->bind_param("isssss", $userId, $caption, $image, $overlay, $pos, $style);
            }
            $stmt->execute();
            $newId = (int) $conn->insert_id;
            $stmt->close();

            $page = feed_fetch($conn, $userId, "one", 0, $newId);
            $html = $page["items"] ? feed_render_item($page["items"][0], $userId, $isAdmin) : "";

            out(["ok" => true, "html" => $html]);

        // ---------- "Helpful" on a regret story ----------
        case "helpful":
            if (!rate_limit_allow("feed_react_ip", 90, 600)) {
                out(["ok" => false, "message" => "Too many actions. Please slow down."], 429);
            }
            $regretId = (int) ($_POST["regret_id"] ?? 0);

            $stmt = $conn->prepare("SELECT user_id FROM regrets WHERE regret_id = ? AND status = 'published'");
            $stmt->bind_param("i", $regretId);
            $stmt->execute();
            $story = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if (!$story) {
                out(["ok" => false, "message" => "This story is no longer available."], 404);
            }

            $stmt = $conn->prepare("DELETE FROM supports WHERE regret_id = ? AND user_id = ?");
            $stmt->bind_param("ii", $regretId, $userId);
            $stmt->execute();
            $removed = $stmt->affected_rows > 0;
            $stmt->close();

            if (!$removed) {
                $stmt = $conn->prepare("INSERT IGNORE INTO supports (regret_id, user_id) VALUES (?, ?)");
                $stmt->bind_param("ii", $regretId, $userId);
                $stmt->execute();
                $added = $stmt->affected_rows > 0;
                $stmt->close();

                if ($added && (int) $story["user_id"] !== $userId) {
                    notify($conn, (int) $story["user_id"], $userName . " found your regret story helpful.", "regret.php?id=" . $regretId);
                }
            }

            out([
                "ok"      => true,
                "helped"  => !$removed,
                "count"   => count_one($conn, "SELECT COUNT(*) FROM supports WHERE regret_id = ?", $regretId),
            ]);

        // ---------- Like / unlike ----------
        case "like":
            if (!rate_limit_allow("feed_react_ip", 90, 600)) {
                out(["ok" => false, "message" => "Too many actions. Please slow down."], 429);
            }
            $owner = post_owner($conn, $postId);

            if ($owner === null) {
                out(["ok" => false, "message" => "This post is no longer available."], 404);
            }

            $stmt = $conn->prepare("DELETE FROM feed_likes WHERE post_id = ? AND user_id = ?");
            $stmt->bind_param("ii", $postId, $userId);
            $stmt->execute();
            $removed = $stmt->affected_rows > 0;
            $stmt->close();

            $liked = false;

            if (!$removed) {
                $stmt = $conn->prepare("INSERT IGNORE INTO feed_likes (post_id, user_id) VALUES (?, ?)");
                $stmt->bind_param("ii", $postId, $userId);
                $stmt->execute();
                $added = $stmt->affected_rows > 0;
                $stmt->close();
                $liked = true;

                if ($added && $owner !== $userId) {
                    notify($conn, $owner, $userName . " liked your feed post.", "feed.php?post=" . $postId);
                }
            }

            out([
                "ok"    => true,
                "liked" => $liked,
                "count" => count_one($conn, "SELECT COUNT(*) FROM feed_likes WHERE post_id = ?", $postId),
            ]);

        // ---------- Save / unsave ----------
        case "save":
            if (!rate_limit_allow("feed_react_ip", 90, 600)) {
                out(["ok" => false, "message" => "Too many actions. Please slow down."], 429);
            }
            if (post_owner($conn, $postId) === null) {
                out(["ok" => false, "message" => "This post is no longer available."], 404);
            }

            $stmt = $conn->prepare("DELETE FROM feed_saves WHERE post_id = ? AND user_id = ?");
            $stmt->bind_param("ii", $postId, $userId);
            $stmt->execute();
            $removed = $stmt->affected_rows > 0;
            $stmt->close();

            if (!$removed) {
                $stmt = $conn->prepare("INSERT IGNORE INTO feed_saves (post_id, user_id) VALUES (?, ?)");
                $stmt->bind_param("ii", $postId, $userId);
                $stmt->execute();
                $stmt->close();
            }

            out(["ok" => true, "saved" => !$removed]);

        // ---------- Comments: list ----------
        case "comments":
            if (!$isAdmin && post_owner($conn, $postId) === null) {
                out(["ok" => false, "message" => "This post is no longer available."], 404);
            }

            $stmt = $conn->prepare("
                SELECT c.comment_id, c.comment_text, c.user_id,
                       TIMESTAMPDIFF(SECOND, c.created_at, NOW()) AS seconds_ago,
                       u.name AS name, u.profile_picture AS picture
                FROM feed_comments c
                JOIN users u ON u.user_id = c.user_id
                WHERE c.post_id = ? AND c.status = 'visible'
                ORDER BY c.comment_id ASC
                LIMIT 200
            ");
            $stmt->bind_param("i", $postId);
            $stmt->execute();
            $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
            $stmt->close();

            $list = [];

            foreach ($rows as $r) {
                $list[] = [
                    "id"        => (int) $r["comment_id"],
                    "name"      => $r["name"],
                    "initial"   => mb_strtoupper(mb_substr($r["name"], 0, 1)) ?: "U",
                    "avatar"    => feed_picture_url($r["picture"]),
                    "text"      => $r["comment_text"],
                    "ago"       => feed_time_ago((int) $r["seconds_ago"]),
                    "canDelete" => $isAdmin || (int) $r["user_id"] === $userId,
                ];
            }

            out(["ok" => true, "comments" => $list]);

        // ---------- Comments: add ----------
        case "comment_add":
            if (!rate_limit_allow("feed_comment_ip", 30, 600)) {
                out(["ok" => false, "message" => "You are commenting too quickly. Please wait a moment."], 429);
            }
            $text  = trim($_POST["comment_text"] ?? "");
            $owner = post_owner($conn, $postId);

            if ($owner === null) {
                out(["ok" => false, "message" => "This post is no longer available."], 404);
            }
            if ($text === "") {
                out(["ok" => false, "message" => "Comment cannot be empty."], 400);
            }
            if (mb_strlen($text) > 1000) {
                out(["ok" => false, "message" => "Comment can be up to 1000 characters."], 400);
            }

            $stmt = $conn->prepare("INSERT INTO feed_comments (post_id, user_id, comment_text) VALUES (?, ?, ?)");
            $stmt->bind_param("iis", $postId, $userId, $text);
            $stmt->execute();
            $commentId = (int) $conn->insert_id;
            $stmt->close();

            if ($owner !== $userId) {
                notify($conn, $owner, $userName . " commented on your feed post.", "feed.php?post=" . $postId . "#comment-" . $commentId);
            }

            $stmt = $conn->prepare("SELECT profile_picture FROM users WHERE user_id = ?");
            $stmt->bind_param("i", $userId);
            $stmt->execute();
            $me = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            out([
                "ok"      => true,
                "count"   => count_one(
                    $conn,
                    "SELECT COUNT(*) FROM feed_comments WHERE post_id = ? AND status = 'visible'",
                    $postId
                ),
                "comment" => [
                    "id"        => $commentId,
                    "name"      => $userName,
                    "initial"   => mb_strtoupper(mb_substr($userName, 0, 1)) ?: "U",
                    "avatar"    => feed_picture_url($me["profile_picture"] ?? null),
                    "text"      => $text,
                    "ago"       => "Just now",
                    "canDelete" => true,
                ],
            ]);

        // ---------- Comments: delete (own comment, or admin) ----------
        case "comment_delete":
            $commentId = (int) ($_POST["comment_id"] ?? 0);

            $stmt = $conn->prepare("SELECT post_id, user_id FROM feed_comments WHERE comment_id = ?");
            $stmt->bind_param("i", $commentId);
            $stmt->execute();
            $c = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if (!$c || (!$isAdmin && (int) $c["user_id"] !== $userId)) {
                out(["ok" => false, "message" => "You cannot delete this comment."], 403);
            }

            $stmt = $conn->prepare("DELETE FROM feed_comments WHERE comment_id = ?");
            $stmt->bind_param("i", $commentId);
            $stmt->execute();
            $stmt->close();

            out([
                "ok"    => true,
                "count" => count_one(
                    $conn,
                    "SELECT COUNT(*) FROM feed_comments WHERE post_id = ? AND status = 'visible'",
                    (int) $c["post_id"]
                ),
            ]);

        // ---------- Delete a post (owner, or admin) ----------
        case "delete":
            $stmt = $conn->prepare("SELECT user_id, image FROM feed_posts WHERE post_id = ?");
            $stmt->bind_param("i", $postId);
            $stmt->execute();
            $post = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if (!$post || (!$isAdmin && (int) $post["user_id"] !== $userId)) {
                out(["ok" => false, "message" => "You cannot delete this post."], 403);
            }

            $conn->begin_transaction();
            try {
                foreach (["feed_likes", "feed_comments", "feed_saves", "feed_posts"] as $table) {
                    $stmt = $conn->prepare("DELETE FROM $table WHERE post_id = ?");
                    $stmt->bind_param("i", $postId);
                    $stmt->execute();
                    $stmt->close();
                }

                notify_cleanup_for_link($conn, "feed.php?post=" . $postId);
                $conn->commit();
            } catch (Throwable $txErr) {
                $conn->rollback();
                throw $txErr;
            }

            feed_delete_image($post["image"]);

            out(["ok" => true]);

        default:
            out(["ok" => false, "message" => "Unknown action."], 400);
    }
} catch (Throwable $e) {
    error_log("Feed error: " . $e->getMessage());

    out([
        "ok"      => false,
        "message" => "Something went wrong. Please try again later.",
    ], 500);
}