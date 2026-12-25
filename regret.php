<?php
require_once __DIR__ . "/includes/session.php";
start_secure_session();

require_once __DIR__ . "/includes/database.php";
require_once __DIR__ . "/includes/csrf.php";
require_once __DIR__ . "/includes/notify.php";
require_once __DIR__ . "/includes/helpers.php";

if (!isset($_GET["id"]) || !ctype_digit($_GET["id"])) {
    header("Location: regrets.php");
    exit;
}

$regret_id = (int) $_GET["id"];

// Admins may open every story, even a hidden one
$viewerIsAdmin = ($_SESSION["user_role"] ?? "") === "admin";
$adminFlag = $viewerIsAdmin ? 1 : 0;

// Find the published regret (with the author's details)
$stmt = $conn->prepare("
    SELECT r.*,
           u.name            AS author_name,
           u.profile_picture AS author_picture,
           u.created_at      AS author_since,
           c.category_name,
           (SELECT COUNT(*) FROM regrets r2
             WHERE r2.user_id = r.user_id
               AND r2.status = 'published') AS author_story_count
    FROM regrets r
    JOIN users u ON r.user_id = u.user_id
    JOIN categories c ON r.category_id = c.category_id
    WHERE r.regret_id = ? AND (r.status = 'published' OR ? = 1)
");
$stmt->bind_param("ii", $regret_id, $adminFlag);
$stmt->execute();
$regret = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$regret) {
    $conn->close();
    header("Location: regrets.php");
    exit;
}

$message = "";

// ---------- Add a comment ----------
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    if (!isset($_SESSION["user_id"])) {
        header("Location: login.php");
        exit;
    }

    $comment_text = trim($_POST["comment_text"] ?? "");

    if (!csrf_valid()) {
        $message = "Your session expired. Please refresh the page and try again.";
    } elseif (!rate_limit_allow("comment_ip", 20, 600)) {
        $message = "You are commenting too quickly. Please wait a moment.";
    } elseif ($comment_text === "") {
        $message = "Comment cannot be empty.";
    } elseif (mb_strlen($comment_text) > 2000) {
        $message = "Comment cannot be longer than 2000 characters.";
    } else {
        $user_id = (int) $_SESSION["user_id"];

        $stmt = $conn->prepare("
            INSERT INTO comments (regret_id, user_id, comment_text)
            VALUES (?, ?, ?)
        ");
        $stmt->bind_param("iis", $regret_id, $user_id, $comment_text);

        if ($stmt->execute()) {
            $new_comment_id = (int) $conn->insert_id;
            $stmt->close();

            // Tell the story owner (but not when they comment on their own story)
            if ((int) $regret["user_id"] !== $user_id) {
                $commenter_name = $_SESSION["user_name"] ?? "Someone";
                $notification_message =
                    $commenter_name . " commented on your regret story.";

                notify_user(
                    $conn,
                    (int) $regret["user_id"],
                    $notification_message,
                    "regret.php?id=" . $regret_id . "#comment-" . $new_comment_id
                );
            }

            $conn->close();
            header("Location: regret.php?id=" . $regret_id . "#comments");
            exit;
        }

        $stmt->close();
        $message = "Unable to post your comment. Please try again.";
    }
}

// ---------- Visible comments ----------
$stmt = $conn->prepare("
    SELECT c.comment_id,
           c.comment_text,
           c.user_id,
           TIMESTAMPDIFF(SECOND, c.created_at, NOW()) AS seconds_ago,
           u.name            AS commenter_name,
           u.profile_picture AS commenter_picture
    FROM comments c
    JOIN users u ON c.user_id = u.user_id
    WHERE c.regret_id = ? AND c.status = 'visible'
    ORDER BY c.created_at DESC
");
$stmt->bind_param("i", $regret_id);
$stmt->execute();
$comments = $stmt->get_result();
$comment_count = $comments->num_rows;

// ---------- Helpful (support) count and my own support ----------
$stmt = $conn->prepare("SELECT COUNT(*) FROM supports WHERE regret_id = ?");
$stmt->bind_param("i", $regret_id);
$stmt->execute();
$support_count = (int) $stmt->get_result()->fetch_row()[0];
$stmt->close();

$is_supported = false;
$myPicture = null;

if (isset($_SESSION["user_id"])) {
    $my_id = (int) $_SESSION["user_id"];

    $stmt = $conn->prepare("
        SELECT support_id FROM supports WHERE regret_id = ? AND user_id = ?
    ");
    $stmt->bind_param("ii", $regret_id, $my_id);
    $stmt->execute();
    $is_supported = $stmt->get_result()->num_rows > 0;
    $stmt->close();

    $pStmt = $conn->prepare("SELECT profile_picture FROM users WHERE user_id = ?");
    $pStmt->bind_param("i", $my_id);
    $pStmt->execute();
    $myPicture = $pStmt->get_result()->fetch_assoc()["profile_picture"] ?? null;
    $pStmt->close();
}

// ---------- More stories from the same category ----------
$stmt = $conn->prepare("
    SELECT regret_id, title
    FROM regrets
    WHERE category_id = ? AND status = 'published' AND regret_id <> ?
    ORDER BY created_at DESC
    LIMIT 3
");
$category_id = (int) $regret["category_id"];
$stmt->bind_param("ii", $category_id, $regret_id);
$stmt->execute();
$related = $stmt->get_result();
$stmt->close();

// Reading time (about 200 words a minute)
$all_text = $regret["what_happened"] . " " . $regret["my_regret"] . " "
    . $regret["lesson"] . " " . $regret["advice"];
$words = count(preg_split('/\s+/u', trim($all_text), -1, PREG_SPLIT_NO_EMPTY));
$read_minutes = max(1, (int) ceil($words / 200));

$isAdmin = $viewerIsAdmin;
$isOwner = isset($_SESSION["user_id"]) && (int) $_SESSION["user_id"] === (int) $regret["user_id"];

$sections = [
    ["What Happened?", $regret["what_happened"], "happened"],
    ["My Regret",      $regret["my_regret"],     "regret"],
    ["Lesson Learned", $regret["lesson"],        "lesson"],
    ["My Advice",      $regret["advice"],        "advice"],
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($regret["title"]) ?> | Regret Exchange</title>
    <?php
        $socialTitle = $regret["title"] . " | Regret Exchange";
        $socialDescription = mb_strimwidth($regret["lesson"], 0, 160, "...");
        require __DIR__ . "/includes/social_meta.php";
    ?>
    <link rel="stylesheet" href="css/style.css">

    <style>
        /* ---------- Layout ---------- */
        .story-layout {
            display: grid;
            grid-template-columns: minmax(0, 1fr) 310px;
            gap: 26px;
            align-items: start;
        }

        /* ---------- Banner details ---------- */
        .story-hero .story-category {
            display: inline-block;
            margin-bottom: 14px;
            padding: 5px 14px;
            border-radius: 20px;
            background: rgba(255, 255, 255, 0.2);
            color: #ffffff;
            font-size: 13px;
            font-weight: 700;
            letter-spacing: 0.5px;
            text-decoration: none;
        }

        .story-hero h1 {
            max-width: 760px;
            font-size: 36px;
        }

        .story-meta {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 10px 22px;
            margin-top: 20px;
            font-size: 14px;
        }

        .story-meta .by {
            display: flex;
            align-items: center;
            gap: 10px;
            font-weight: 600;
        }

        .avatar {
            display: block;
            flex-shrink: 0;
            width: 40px;
            height: 40px;
            border-radius: 50%;
            object-fit: cover;
        }

        .avatar.initial {
            display: flex;
            align-items: center;
            justify-content: center;
            background: rgba(255, 255, 255, 0.25);
            color: #ffffff;
            font-weight: 800;
        }

        /* ---------- Story parts ---------- */
        .story-part {
            position: relative;
            margin-bottom: 18px;
            padding: 24px 26px 24px 30px;
            border-left: 6px solid var(--accent);
        }

        .story-part h2 {
            margin: 0 0 10px;
            color: var(--accent);
            font-size: 18px;
        }

        .story-part p {
            margin: 0;
            color: #334155;
            font-size: 16px;
            line-height: 1.8;
            overflow-wrap: anywhere;
        }

        .story-part.happened { --accent: #7c3aed; }
        .story-part.regret   { --accent: #e11d48; }

        .story-part.lesson {
            --accent: #059669;
            background: linear-gradient(90deg, #ecfdf5, #ffffff 70%);
        }

        .story-part.advice {
            --accent: #d97706;
            background: linear-gradient(90deg, #fffbeb, #ffffff 70%);
        }

        .story-part.lesson p,
        .story-part.advice p {
            font-size: 17px;
            font-weight: 500;
            color: #1e293b;
        }

        /* ---------- Action bar ---------- */
        .action-bar {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 12px;
            margin: 24px 0 30px;
        }

        .action-bar form {
            margin: 0;
        }

        .support-button {
            display: inline-flex;
            align-items: center;
            gap: 10px;
            padding: 12px 24px;
            border: 2px solid #fecdd3;
            border-radius: 999px;
            background: #ffffff;
            color: #be123c;
            font: inherit;
            font-weight: 700;
            cursor: pointer;
            transition: all 0.2s ease;
        }

        .support-button:hover {
            transform: translateY(-2px);
            box-shadow: 0 10px 22px rgba(225, 29, 72, 0.18);
        }

        .support-button .heart {
            width: 22px;
            height: 22px;
            fill: none;
            stroke: currentColor;
            stroke-width: 2;
            transition: transform 0.2s ease;
        }

        .support-button.supported {
            border-color: transparent;
            background: linear-gradient(135deg, #f43f5e, #e11d48);
            color: #ffffff;
            box-shadow: 0 8px 20px rgba(225, 29, 72, 0.35);
        }

        .support-button.supported .heart {
            fill: currentColor;
        }

        .support-button .support-count {
            padding: 1px 10px;
            border-radius: 20px;
            background: rgba(225, 29, 72, 0.12);
            font-size: 14px;
        }

        .support-button.supported .support-count {
            background: rgba(255, 255, 255, 0.25);
        }

        .support-button.pop .heart {
            animation: heartBeat 0.45s ease;
        }

        @keyframes heartBeat {
            0%   { transform: scale(1); }
            40%  { transform: scale(1.5); }
            100% { transform: scale(1); }
        }

        .support-message {
            margin: 6px 0 0;
            color: #b91c1c;
            font-size: 14px;
        }

        .copy-status {
            color: #059669;
            font-size: 14px;
            font-weight: 600;
        }

        /* ---------- Comments ---------- */
        .comments-card h2 {
            display: flex;
            align-items: center;
            gap: 10px;
            margin: 0 0 18px;
            font-size: 22px;
        }

        .comments-card h2 .ui-tag {
            font-size: 13px;
        }

        .comment-form {
            display: flex;
            gap: 14px;
            margin-bottom: 26px;
        }

        .comment-form .me {
            width: 42px;
            height: 42px;
            background: linear-gradient(135deg, #7c3aed, #c084fc);
            color: #ffffff;
            font-weight: 800;
        }

        .comment-form .fields {
            flex: 1;
            min-width: 0;
        }

        .comment-form textarea {
            display: block;
            width: 100%;
            min-height: 92px;
            padding: 13px 14px;
            border: 1.5px solid #cbd5e1;
            border-radius: 12px;
            box-sizing: border-box;
            font: inherit;
            resize: vertical;
            transition: border-color 0.2s ease, box-shadow 0.2s ease;
        }

        .comment-form textarea:focus {
            outline: none;
            border-color: #7c3aed;
            box-shadow: 0 0 0 4px rgba(124, 58, 237, 0.15);
        }

        .comment-form .ui-btn {
            margin-top: 10px;
            border: none;
        }

        .login-note {
            margin: 0 0 24px;
            padding: 16px;
            border-radius: 12px;
            background: #f5f3ff;
            color: #4c1d95;
            text-align: center;
        }

        .login-note a {
            font-weight: 700;
            text-decoration: underline;
        }

        .comment {
            display: flex;
            gap: 14px;
            padding: 18px 0;
            border-top: 1px solid #eef2f7;
        }

        .comment .avatar {
            width: 42px;
            height: 42px;
        }

        .comment .avatar.initial {
            background: #f5f3ff;
            color: #6d28d9;
        }

        .comment-body {
            flex: 1;
            min-width: 0;
        }

        .comment-head {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 8px 10px;
            margin-bottom: 6px;
        }

        .comment-head strong {
            color: #1e293b;
        }

        .comment-head small {
            color: #94a3b8;
        }

        .comment-text {
            margin: 0;
            color: #334155;
            line-height: 1.7;
            overflow-wrap: anywhere;
        }

        /* the comment you came from (notification link) lights up */
        .comment:target {
            scroll-margin-top: 110px;
            border-radius: 14px;
            animation: commentFlash 2.6s ease;
        }

        @keyframes commentFlash {
            0%, 60% { background: rgba(124, 58, 237, 0.16); box-shadow: 0 0 0 8px rgba(124, 58, 237, 0.16); }
            100%    { background: transparent; box-shadow: 0 0 0 0 transparent; }
        }

        .no-comments {
            padding: 26px 0 8px;
            text-align: center;
            color: #94a3b8;
        }

        /* ---------- Side column ---------- */
        .side-column {
            position: sticky;
            top: 90px;
            display: grid;
            gap: 20px;
        }

        .author-card {
            text-align: center;
        }

        .author-card .avatar {
            width: 92px;
            height: 92px;
            margin: 0 auto 14px;
            border: 4px solid #ffffff;
            box-shadow: 0 6px 18px rgba(15, 23, 42, 0.18);
        }

        .author-card .avatar.initial {
            background: linear-gradient(135deg, #7c3aed, #a855f7);
            color: #ffffff;
            font-size: 34px;
        }

        .author-card h3 {
            margin: 0 0 4px;
        }

        .author-card small {
            color: #94a3b8;
        }

        .author-stats {
            display: flex;
            justify-content: center;
            gap: 26px;
            margin-top: 16px;
            padding-top: 16px;
            border-top: 1px solid #eef2f7;
        }

        .author-stats strong {
            display: block;
            color: #6d28d9;
            font-size: 22px;
        }

        .author-stats span {
            color: #64748b;
            font-size: 13px;
        }

        .related-card h3 {
            margin: 0 0 12px;
            font-size: 17px;
        }

        .related-list {
            margin: 0;
            padding: 0;
            list-style: none;
        }

        .related-list li {
            border-top: 1px solid #eef2f7;
        }

        .related-list li:first-child {
            border-top: none;
        }

        .related-list a {
            display: block;
            padding: 11px 0;
            color: #334155;
            font-weight: 600;
            text-decoration: none;
            transition: color 0.2s ease, padding-left 0.2s ease;
        }

        .related-list a:hover {
            padding-left: 6px;
            color: #6d28d9;
        }

        .related-empty {
            margin: 0;
            color: #94a3b8;
            font-size: 14px;
        }

        @media (max-width: 900px) {
            .story-layout {
                grid-template-columns: 1fr;
            }

            .side-column {
                position: static;
            }

            .story-hero h1 {
                font-size: 28px;
            }
        }

        .admin-box {
            border: 2px dashed #fca5a5;
        }

        .admin-box h3 {
            margin: 0 0 6px;
            font-size: 17px;
        }

        .admin-box p {
            margin: 0 0 14px;
            color: #64748b;
            font-size: 14px;
        }

        .admin-box form {
            margin: 0 0 10px;
        }

        .admin-comment-tools {
            display: flex;
            gap: 8px;
            margin-top: 10px;
        }

        .admin-comment-tools form {
            margin: 0;
        }
    </style>
</head>
<body>

<?php require __DIR__ . "/includes/page_bg.php"; ?>
<?php require __DIR__ . "/includes/navbar.php"; ?>

<main class="ui-page">

    <?php if ($regret["status"] !== "published"): ?>
        <div class="alert alert-info">
            <div class="alert-text">
                <strong>Admin view:</strong> this story is hidden. Other users cannot see it.
            </div>
        </div>
    <?php endif; ?>

    <a href="regrets.php" class="back-link" data-back>
        <span class="back-arrow" aria-hidden="true"></span>
        <span>Back to Explore Stories</span>
    </a>

    <!-- ===== Banner ===== -->
    <section class="page-hero story-hero">
        <a
            class="story-category"
            href="regrets.php?category=<?= (int) $regret["category_id"] ?>"
        ><?= htmlspecialchars($regret["category_name"]) ?></a>

        <h1><?= htmlspecialchars($regret["title"]) ?></h1>

        <div class="story-meta">
            <span class="by">
                <?= avatar_html($regret["author_name"], $regret["author_picture"], "avatar") ?>
                <?= htmlspecialchars($regret["author_name"]) ?>
            </span>
            <span><?= htmlspecialchars(date("d M Y", strtotime($regret["created_at"]))) ?></span>
            <span><?= $read_minutes ?> min read</span>
            <span><?= $support_count ?> helpful</span>
            <span><?= $comment_count ?> <?= $comment_count === 1 ? "comment" : "comments" ?></span>
        </div>
    </section>

    <div class="story-layout">

        <div>

            <!-- ===== The story ===== -->
            <?php foreach ($sections as $index => [$heading, $text, $class]): ?>
                <section
                    class="ui-card story-part <?= $class ?> ui-in"
                    style="--d: <?= 0.1 + $index * 0.1 ?>s;"
                >
                    <h2><?= htmlspecialchars($heading) ?></h2>
                    <p><?= nl2br(htmlspecialchars($text)) ?></p>
                </section>
            <?php endforeach; ?>

            <!-- ===== Actions ===== -->
            <div class="action-bar">
                <form action="support.php" method="POST" class="support-form">
                    <?= csrf_field() ?>
                    <input type="hidden" name="id" value="<?= $regret_id ?>">

                    <button
                        type="submit"
                        class="support-button <?= $is_supported ? "supported" : "" ?>"
                    >
                        <svg class="heart" viewBox="0 0 24 24" aria-hidden="true">
                            <path d="M12 21.35l-1.45-1.32C5.4 15.36 2 12.28 2 8.5 2 5.42 4.42 3 7.5 3c1.74 0 3.41.81 4.5 2.09C13.09 3.81 14.76 3 16.5 3 19.58 3 22 5.42 22 8.5c0 3.78-3.4 6.86-8.55 11.54L12 21.35z"/>
                        </svg>
                        <span class="support-label"><?= $is_supported ? "Supported" : "Helpful" ?></span>
                        <span class="support-count"><?= $support_count ?></span>
                    </button>

                    <p class="support-message" role="status"></p>
                </form>

                <button type="button" class="ui-btn outline copy-link">Copy link</button>
                <span class="copy-status" role="status"></span>

                <?php if (!$isOwner && !$isAdmin && $regret["status"] === "published"): ?>
                    <a href="report.php?id=<?= $regret_id ?>" class="ui-btn danger small">
                        Report this story
                    </a>
                <?php endif; ?>
            </div>

            <!-- ===== Comments ===== -->
            <section class="ui-card comments-card" id="comments">
                <h2>
                    Comments
                    <span class="ui-tag"><?= $comment_count ?></span>
                </h2>

                <?php if ($message !== ""): ?>
                    <div class="alert alert-error">
                        <div class="alert-text"><?= htmlspecialchars($message) ?></div>
                    </div>
                <?php endif; ?>

                <?php if (isset($_SESSION["user_id"])): ?>

                    <form method="POST" class="comment-form" data-validate>
                        <?= csrf_field() ?>

                        <?= avatar_html(
                            $_SESSION["user_name"] ?? "U",
                            $myPicture,
                            "avatar me"
                        ) ?>

                        <div class="fields">
                            <textarea
                                id="comment_text"
                                name="comment_text"
                                maxlength="2000"
                                data-counter
                                required
                                placeholder="Share your thoughts or encouragement..."
                            ></textarea>

                            <button type="submit" class="ui-btn primary">
                                Post Comment
                            </button>
                        </div>
                    </form>

                <?php else: ?>

                    <p class="login-note">
                        <a href="login.php">Login</a> or
                        <a href="register.php">create an account</a>
                        to write a comment.
                    </p>

                <?php endif; ?>

                <?php if ($comment_count > 0): ?>

                    <?php while ($comment = $comments->fetch_assoc()): ?>
                        <div class="comment" id="comment-<?= (int) $comment["comment_id"] ?>">
                            <?= avatar_html(
                                $comment["commenter_name"],
                                $comment["commenter_picture"],
                                "avatar"
                            ) ?>

                            <div class="comment-body">
                                <div class="comment-head">
                                    <strong><?= htmlspecialchars($comment["commenter_name"]) ?></strong>

                                    <?php if ((int) $comment["user_id"] === (int) $regret["user_id"]): ?>
                                        <span class="ui-tag">Author</span>
                                    <?php endif; ?>

                                    <small><?= time_ago((int) $comment["seconds_ago"]) ?></small>
                                </div>

                                <p class="comment-text">
                                    <?= nl2br(htmlspecialchars($comment["comment_text"])) ?>
                                </p>

                                <?php if ($isAdmin): ?>
                                    <div class="admin-comment-tools">
                                        <?php foreach (["hide" => "Hide", "delete" => "Delete"] as $do => $label): ?>
                                            <form
                                                method="POST"
                                                action="admin_comments.php"
                                                <?php if ($do === "delete"): ?>
                                                    onsubmit="return confirm('Delete this comment permanently?');"
                                                <?php endif; ?>
                                            >
                                                <?= csrf_field() ?>
                                                <input
                                                    type="hidden"
                                                    name="comment_id"
                                                    value="<?= (int) $comment["comment_id"] ?>"
                                                >
                                                <input type="hidden" name="action" value="<?= $do ?>">
                                                <input type="hidden" name="return_story" value="<?= $regret_id ?>">
                                                <button
                                                    type="submit"
                                                    class="ui-btn small <?= $do === "delete" ? "danger" : "outline" ?>"
                                                ><?= $label ?></button>
                                            </form>
                                        <?php endforeach; ?>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endwhile; ?>

                <?php else: ?>

                    <p class="no-comments">
                        No comments yet. Be the first to comment!
                    </p>

                <?php endif; ?>
            </section>

        </div>

        <!-- ===== Side column ===== -->
        <aside class="side-column">

            <div class="ui-card author-card ui-in" style="--d: 0.2s;">
                <?= avatar_html($regret["author_name"], $regret["author_picture"], "avatar") ?>
                <h3><?= htmlspecialchars($regret["author_name"]) ?></h3>
                <small>
                    Member since
                    <?= htmlspecialchars(date("M Y", strtotime($regret["author_since"]))) ?>
                </small>

                <div class="author-stats">
                    <div>
                        <strong><?= (int) $regret["author_story_count"] ?></strong>
                        <span>Stories</span>
                    </div>
                    <div>
                        <strong><?= $support_count ?></strong>
                        <span>Helpful here</span>
                    </div>
                </div>
            </div>

            <div class="ui-card related-card ui-in" style="--d: 0.3s;">
                <h3>More in <?= htmlspecialchars($regret["category_name"]) ?></h3>

                <?php if ($related->num_rows > 0): ?>
                    <ul class="related-list">
                        <?php while ($story = $related->fetch_assoc()): ?>
                            <li>
                                <a href="regret.php?id=<?= (int) $story["regret_id"] ?>">
                                    <?= htmlspecialchars($story["title"]) ?>
                                </a>
                            </li>
                        <?php endwhile; ?>
                    </ul>
                <?php else: ?>
                    <p class="related-empty">No other stories in this category yet.</p>
                <?php endif; ?>
            </div>

            <?php if ($isAdmin): ?>
                <div class="ui-card admin-box ui-in" style="--d: 0.4s;">
                    <h3>Admin actions</h3>
                    <p>You are signed in as an administrator.</p>

                    <form method="POST" action="admin_stories.php">
                        <?= csrf_field() ?>
                        <input type="hidden" name="regret_id" value="<?= $regret_id ?>">
                        <?php if ($regret["status"] === "published"): ?>
                            <input type="hidden" name="status" value="hidden">
                            <button type="submit" class="ui-btn small outline">Hide this story</button>
                        <?php else: ?>
                            <input type="hidden" name="status" value="published">
                            <button type="submit" class="ui-btn small primary">Publish this story</button>
                        <?php endif; ?>
                    </form>

                    <form
                        method="POST"
                        action="admin_stories.php"
                        onsubmit="return confirm('Delete this story permanently? Its comments, helpful votes and reports will also be deleted. This cannot be undone.');"
                    >
                        <?= csrf_field() ?>
                        <input type="hidden" name="regret_id" value="<?= $regret_id ?>">
                        <input type="hidden" name="action" value="delete">
                        <button type="submit" class="ui-btn small danger">Delete this story</button>
                    </form>
                </div>
            <?php endif; ?>

        </aside>

    </div>

</main>

<footer class="footer">
    <p>Learn from mistakes. Grow from experiences.</p>
    <p>&copy; <?= date("Y") ?> Regret Exchange</p>
</footer>

<script src="js/ui.js"></script>
<script src="js/validation.js"></script>
<script src="js/support.js"></script>
<script src="js/story.js"></script>
</body>
</html>
<?php
$conn->close();
?>