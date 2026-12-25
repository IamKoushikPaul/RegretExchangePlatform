<?php
require_once __DIR__ . "/includes/session.php";
start_secure_session();

require_once __DIR__ . "/includes/database.php";
require_once __DIR__ . "/includes/csrf.php";
require_once __DIR__ . "/includes/admin_guard.php";
require_once __DIR__ . "/includes/helpers.php";

if (!isset($_GET["id"]) || !ctype_digit($_GET["id"]) || (int) $_GET["id"] < 1) {
    header("Location: admin_users.php");
    exit;
}

$userId = (int) $_GET["id"];

// ---------- The user ----------
$stmt = $conn->prepare("
    SELECT user_id, name, email, role, status, bio, profile_picture, created_at,
           failed_logins,
           COALESCE(GREATEST(0, TIMESTAMPDIFF(
               SECOND, NOW(), locked_until)), 0) AS lock_seconds
    FROM users
    WHERE user_id = ?
");
$stmt->bind_param("i", $userId);
$stmt->execute();
$person = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$person) {
    $conn->close();
    header("Location: admin_users.php");
    exit;
}

// Small helper for one number
function number_for(mysqli $conn, string $sql, int $id): int
{
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("i", $id);
    $stmt->execute();
    $value = (int) $stmt->get_result()->fetch_row()[0];
    $stmt->close();

    return $value;
}

$numbers = [
    "Stories"           => number_for($conn, "SELECT COUNT(*) FROM regrets WHERE user_id = ?", $userId),
    "Published"         => number_for($conn, "SELECT COUNT(*) FROM regrets WHERE user_id = ? AND status = 'published'", $userId),
    "Comments written"  => number_for($conn, "SELECT COUNT(*) FROM comments WHERE user_id = ?", $userId),
    "Helpful votes given" => number_for($conn, "SELECT COUNT(*) FROM supports WHERE user_id = ?", $userId),
    "Helpful votes received" => number_for($conn, "SELECT COUNT(*) FROM supports s JOIN regrets r ON s.regret_id = r.regret_id WHERE r.user_id = ?", $userId),
    "Reports made"      => number_for($conn, "SELECT COUNT(*) FROM reports WHERE user_id = ?", $userId),
    "Reports on stories" => number_for($conn, "SELECT COUNT(*) FROM reports rp JOIN regrets r ON rp.regret_id = r.regret_id WHERE r.user_id = ?", $userId),
];

// ---------- Feed stats (graceful if feed tables aren't installed yet) ----------
$feedPosts = null;
try {
    $numbers["Feed posts"]    = number_for($conn, "SELECT COUNT(*) FROM feed_posts WHERE user_id = ?", $userId);
    $numbers["Feed comments"] = number_for($conn, "SELECT COUNT(*) FROM feed_comments WHERE user_id = ?", $userId);

    $stmt = $conn->prepare("
        SELECT post_id, caption, status, created_at
        FROM feed_posts
        WHERE user_id = ?
        ORDER BY created_at DESC
        LIMIT 10
    ");
    $stmt->bind_param("i", $userId);
    $stmt->execute();
    $feedPosts = $stmt->get_result();
    $stmt->close();
} catch (Throwable $e) {
    $feedPosts = null;
}

// ---------- Their stories (every status) ----------
$stmt = $conn->prepare("
    SELECT r.regret_id, r.title, r.status, r.created_at, c.category_name
    FROM regrets r
    JOIN categories c ON r.category_id = c.category_id
    WHERE r.user_id = ?
    ORDER BY r.created_at DESC
");
$stmt->bind_param("i", $userId);
$stmt->execute();
$stories = $stmt->get_result();
$stmt->close();

// ---------- Their latest comments ----------
$stmt = $conn->prepare("
    SELECT c.comment_text, c.status, c.created_at, r.regret_id, r.title
    FROM comments c
    JOIN regrets r ON c.regret_id = r.regret_id
    WHERE c.user_id = ?
    ORDER BY c.created_at DESC
    LIMIT 10
");
$stmt->bind_param("i", $userId);
$stmt->execute();
$comments = $stmt->get_result();
$stmt->close();

$file = $person["profile_picture"] ?? "";
$photo = preg_match('/^[a-f0-9]{32}\.(jpg|png|webp)$/', $file)
    ? "uploads/avatars/" . $file
    : null;
$initial = mb_strtoupper(mb_substr($person["name"], 0, 1));
$isMe = $userId === $adminId;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($person["name"]) ?> | Admin | Regret Exchange</title>
    <?php require __DIR__ . "/includes/social_meta.php"; ?>
    <link rel="stylesheet" href="css/style.css">

    <style>
        .profile-head {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 22px;
            padding: 26px;
        }

        .profile-photo {
            display: flex;
            flex-shrink: 0;
            align-items: center;
            justify-content: center;
            width: 100px;
            height: 100px;
            border-radius: 50%;
            object-fit: cover;
            background: linear-gradient(135deg, #7c3aed, #a855f7);
            color: #ffffff;
            font-size: 40px;
            font-weight: 800;
            box-shadow: 0 8px 20px rgba(124, 58, 237, 0.3);
        }

        .profile-info {
            flex: 1;
            min-width: 220px;
        }

        .profile-info h2 {
            margin: 0 0 6px;
        }

        .profile-info p {
            margin: 4px 0;
            color: #475569;
            overflow-wrap: anywhere;
        }

        .profile-tags {
            display: flex;
            flex-wrap: wrap;
            gap: 8px;
            margin-top: 10px;
        }

        .profile-actions {
            display: flex;
            flex-wrap: wrap;
            gap: 8px;
        }

        .profile-actions form {
            margin: 0;
        }

        .number-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
            gap: 14px;
            margin: 20px 0;
        }

        .number-box {
            padding: 16px;
            text-align: center;
        }

        .number-box strong {
            display: block;
            color: #6d28d9;
            font-size: 28px;
        }

        .number-box span {
            color: #64748b;
            font-size: 13px;
        }

        .block-card {
            margin-bottom: 20px;
            padding: 22px;
        }

        .block-card h3 {
            margin: 0 0 14px;
        }

        .bio-text {
            white-space: pre-wrap;
            overflow-wrap: anywhere;
        }

        .small-list {
            margin: 0;
            padding: 0;
            list-style: none;
        }

        .small-list li {
            display: flex;
            justify-content: space-between;
            gap: 14px;
            padding: 11px 0;
            border-top: 1px solid #eef2f7;
        }

        .small-list li:first-child {
            border-top: none;
        }

        .small-list small {
            display: block;
            color: #94a3b8;
        }
    </style>
</head>
<body>

<?php require __DIR__ . "/includes/page_bg.php"; ?>
<?php require __DIR__ . "/includes/navbar.php"; ?>

<div class="admin-shell">
    <?php require __DIR__ . "/includes/admin_sidebar.php"; ?>

    <main class="admin-content">

        <a href="admin_users.php" class="back-link">
            <span class="back-arrow" aria-hidden="true"></span>
            <span>Back to all users</span>
        </a>

        <section class="ui-card profile-head">
            <?php if ($photo): ?>
                <img class="profile-photo" src="<?= htmlspecialchars($photo) ?>" alt="">
            <?php else: ?>
                <span class="profile-photo"><?= htmlspecialchars($initial) ?></span>
            <?php endif; ?>

            <div class="profile-info">
                <h2><?= htmlspecialchars($person["name"]) ?></h2>
                <p><?= htmlspecialchars($person["email"]) ?></p>
                <p>
                    Joined
                    <?= htmlspecialchars(date("d M Y, h:i A", strtotime($person["created_at"]))) ?>
                </p>

                <div class="profile-tags">
                    <span class="ui-tag <?= $person["role"] === "admin" ? "" : "grey" ?>">
                        <?= htmlspecialchars(ucfirst($person["role"])) ?>
                    </span>
                    <span class="ui-tag <?= $person["status"] === "active" ? "green" : "red" ?>">
                        <?= htmlspecialchars(ucfirst($person["status"])) ?>
                    </span>
                    <?php if ((int) $person["lock_seconds"] > 0): ?>
                        <span class="ui-tag amber">
                            Login locked (<?= (int) ceil($person["lock_seconds"] / 60) ?> min left)
                        </span>
                    <?php endif; ?>
                </div>
            </div>

            <?php if (!$isMe && $person["role"] === "user"): ?>
                <div class="profile-actions">
                    <form
                        method="POST"
                        action="admin_users.php"
                        onsubmit="return confirm('<?= $person["status"] === "active" ? "Block this user? They will be logged out immediately." : "Unblock this user so they can log in again?" ?>');"
                    >
                        <?= csrf_field() ?>
                        <input type="hidden" name="user_id" value="<?= $userId ?>">
                        <?php if ($person["status"] === "active"): ?>
                            <input type="hidden" name="action" value="block">
                            <button type="submit" class="ui-btn danger small">Block</button>
                        <?php else: ?>
                            <input type="hidden" name="action" value="unblock">
                            <button type="submit" class="ui-btn primary small">Unblock</button>
                        <?php endif; ?>
                    </form>

                    <form
                        method="POST"
                        action="admin_users.php"
                        onsubmit="return confirm('Delete this user permanently? All their stories, comments and votes will be deleted too. This cannot be undone.');"
                    >
                        <?= csrf_field() ?>
                        <input type="hidden" name="user_id" value="<?= $userId ?>">
                        <input type="hidden" name="action" value="delete">
                        <button type="submit" class="ui-btn danger small">Delete</button>
                    </form>
                </div>
            <?php endif; ?>
        </section>

        <section class="number-grid">
            <?php foreach ($numbers as $label => $value): ?>
                <div class="ui-card number-box">
                    <strong><?= $value ?></strong>
                    <span><?= htmlspecialchars($label) ?></span>
                </div>
            <?php endforeach; ?>
        </section>

        <section class="ui-card block-card">
            <h3>About</h3>
            <?php if (trim((string) $person["bio"]) !== ""): ?>
                <p class="bio-text"><?= htmlspecialchars($person["bio"]) ?></p>
            <?php else: ?>
                <p style="color:#94a3b8;">This user has not written a bio.</p>
            <?php endif; ?>
        </section>

        <section class="ui-card block-card">
            <h3>Stories (<?= $stories->num_rows ?>)</h3>

            <?php if ($stories->num_rows > 0): ?>
                <ul class="small-list">
                    <?php while ($story = $stories->fetch_assoc()): ?>
                        <li>
                            <div>
                                <a href="regret.php?id=<?= (int) $story["regret_id"] ?>">
                                    <?= htmlspecialchars($story["title"]) ?>
                                </a>
                                <small>
                                    <?= htmlspecialchars($story["category_name"]) ?>
                                    &middot;
                                    <?= htmlspecialchars(date("d M Y", strtotime($story["created_at"]))) ?>
                                </small>
                            </div>
                            <span class="ui-tag <?= $story["status"] === "published" ? "green" : "red" ?>">
                                <?= htmlspecialchars(ucfirst($story["status"])) ?>
                            </span>
                        </li>
                    <?php endwhile; ?>
                </ul>
            <?php else: ?>
                <p style="color:#94a3b8;">No stories yet.</p>
            <?php endif; ?>
        </section>

        <section class="ui-card block-card">
            <h3>Latest comments</h3>

            <?php if ($comments->num_rows > 0): ?>
                <ul class="small-list">
                    <?php while ($comment = $comments->fetch_assoc()): ?>
                        <li>
                            <div>
                                <?= htmlspecialchars(mb_strimwidth($comment["comment_text"], 0, 140, "...")) ?>
                                <small>
                                    on
                                    <a href="regret.php?id=<?= (int) $comment["regret_id"] ?>">
                                        <?= htmlspecialchars($comment["title"]) ?>
                                    </a>
                                    &middot;
                                    <?= htmlspecialchars(date("d M Y", strtotime($comment["created_at"]))) ?>
                                </small>
                            </div>
                            <span class="ui-tag <?= $comment["status"] === "visible" ? "green" : "red" ?>">
                                <?= htmlspecialchars(ucfirst($comment["status"])) ?>
                            </span>
                        </li>
                    <?php endwhile; ?>
                </ul>
            <?php else: ?>
                <p style="color:#94a3b8;">No comments yet.</p>
            <?php endif; ?>
        </section>

        <?php if ($feedPosts !== null): ?>
        <section class="ui-card block-card">
            <h3>Latest feed posts</h3>

            <?php if ($feedPosts->num_rows > 0): ?>
                <ul class="small-list">
                    <?php while ($fp = $feedPosts->fetch_assoc()): ?>
                        <li>
                            <div>
                                <a href="feed.php?post=<?= (int) $fp["post_id"] ?>">
                                    <?= htmlspecialchars(mb_strimwidth((string) ($fp["caption"] ?? ""), 0, 120, "...")) ?: "(no caption)" ?>
                                </a>
                                <small><?= htmlspecialchars(date("d M Y", strtotime($fp["created_at"]))) ?></small>
                            </div>
                            <span class="ui-tag <?= $fp["status"] === "visible" ? "green" : "red" ?>">
                                <?= htmlspecialchars(ucfirst($fp["status"])) ?>
                            </span>
                        </li>
                    <?php endwhile; ?>
                </ul>
            <?php else: ?>
                <p style="color:#94a3b8;">No feed posts yet.</p>
            <?php endif; ?>
        </section>
        <?php endif; ?>

    </main>
</div>

<script src="js/ui.js"></script>
</body>
</html>
<?php
$conn->close();
?>