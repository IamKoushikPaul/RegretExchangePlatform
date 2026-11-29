<?php
session_start();

require_once __DIR__ . "/includes/database.php";
require_once __DIR__ . "/includes/csrf.php";

if (!isset($_SESSION["user_id"])) {
    header("Location: login.php");
    exit;
}

$userId = (int) $_SESSION["user_id"];
$error = "";
$success = "";

// Update name and bio when the quick form is sent
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $name = trim($_POST["name"] ?? "");
    $bio = trim($_POST["bio"] ?? "");

    if (!csrf_valid()) {
        $error = "Your session expired. Please try again.";
    } elseif ($name === "") {
        $error = "Name is required.";
    } elseif (mb_strlen($name) > 100) {
        $error = "Name cannot exceed 100 characters.";
    } elseif (mb_strlen($bio) > 1000) {
        $error = "Bio cannot exceed 1000 characters.";
    } else {
        $bioValue = $bio === "" ? null : $bio;

        $stmt = $conn->prepare("
            UPDATE users
            SET name = ?, bio = ?
            WHERE user_id = ?
        ");
        $stmt->bind_param("ssi", $name, $bioValue, $userId);

        if ($stmt->execute()) {
            $_SESSION["user_name"] = $name;
            $success = "Your profile has been updated successfully.";
        } else {
            $error = "Unable to update your profile. Please try again.";
        }

        $stmt->close();
    }
}

// Load the current user's profile
$stmt = $conn->prepare("
    SELECT name, email, bio, role, created_at, profile_picture
    FROM users
    WHERE user_id = ?
");
$stmt->bind_param("i", $userId);
$stmt->execute();
$user = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$user) {
    $conn->close();
    session_destroy();
    header("Location: login.php");
    exit;
}

// Small helper: one number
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
    ["Stories",        number_for($conn, "SELECT COUNT(*) FROM regrets WHERE user_id = ?", $userId)],
    ["Published",      number_for($conn, "SELECT COUNT(*) FROM regrets WHERE user_id = ? AND status = 'published'", $userId)],
    ["Helpful votes",  number_for($conn, "SELECT COUNT(*) FROM supports s JOIN regrets r ON s.regret_id = r.regret_id WHERE r.user_id = ?", $userId)],
    ["Comments made",  number_for($conn, "SELECT COUNT(*) FROM comments WHERE user_id = ?", $userId)],
];

// Latest stories
$stmt = $conn->prepare("
    SELECT regret_id, title, status, created_at
    FROM regrets
    WHERE user_id = ?
    ORDER BY created_at DESC
    LIMIT 5
");
$stmt->bind_param("i", $userId);
$stmt->execute();
$recent = $stmt->get_result();
$stmt->close();

$file = $user["profile_picture"] ?? "";
$avatarUrl = preg_match('/^[a-f0-9]{32}\.(jpg|png|webp)$/', $file)
    ? "uploads/avatars/" . $file
    : null;
$initial = mb_strtoupper(mb_substr($user["name"], 0, 1)) ?: "U";
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Profile | Regret Exchange</title>
    <link rel="stylesheet" href="css/style.css">

    <style>
        .me-hero {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 26px;
        }

        .me-avatar {
            display: flex;
            flex-shrink: 0;
            align-items: center;
            justify-content: center;
            width: 128px;
            height: 128px;
            border: 5px solid rgba(255, 255, 255, 0.92);
            border-radius: 50%;
            object-fit: cover;
            background: rgba(255, 255, 255, 0.2);
            box-shadow: 0 10px 26px rgba(0, 0, 0, 0.28);
            color: #ffffff;
            font-size: 52px;
            font-weight: 800;
            animation: meAvatarPop 0.7s cubic-bezier(0.34, 1.56, 0.64, 1) 0.2s backwards;
        }

        @keyframes meAvatarPop {
            from { opacity: 0; transform: scale(0.5); }
            to   { opacity: 1; transform: scale(1); }
        }

        .me-info h1 {
            margin-bottom: 4px;
        }

        .me-info .email {
            margin: 0 0 14px;
            overflow-wrap: anywhere;
        }

        .me-tags {
            display: flex;
            flex-wrap: wrap;
            gap: 8px;
        }

        .me-tags span {
            padding: 5px 14px;
            border-radius: 20px;
            background: rgba(255, 255, 255, 0.2);
            font-size: 13px;
            font-weight: 600;
        }

        .me-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 16px;
            margin-bottom: 24px;
        }

        .me-stat {
            position: relative;
            overflow: hidden;
            padding: 20px;
            text-align: center;
        }

        .me-stat::before {
            content: "";
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 5px;
            background: linear-gradient(90deg, #6366f1, #38bdf8);
        }

        .me-stat strong {
            display: block;
            color: #4f46e5;
            font-size: 36px;
            line-height: 1.2;
        }

        .me-stat span {
            color: #64748b;
            font-size: 14px;
        }

        .me-columns {
            display: grid;
            grid-template-columns: minmax(0, 1.4fr) minmax(0, 1fr);
            gap: 22px;
            align-items: start;
        }

        .me-card {
            margin-bottom: 22px;
        }

        .me-card h2 {
            margin: 0 0 14px;
            font-size: 19px;
        }

        .bio-text {
            margin: 0;
            color: #334155;
            line-height: 1.8;
            white-space: pre-wrap;
            overflow-wrap: anywhere;
        }

        .bio-empty {
            margin: 0 0 12px;
            color: #94a3b8;
        }

        .story-list {
            margin: 0;
            padding: 0;
            list-style: none;
        }

        .story-list li {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            padding: 12px 0;
            border-top: 1px solid #eef2f7;
        }

        .story-list li:first-child {
            border-top: none;
        }

        .story-list a.title {
            color: #1e293b;
            font-weight: 600;
            text-decoration: none;
        }

        .story-list a.title:hover {
            color: #4f46e5;
        }

        .story-list small {
            display: block;
            color: #94a3b8;
        }

        .card-foot {
            margin-top: 14px;
        }

        .quick-form label {
            display: block;
            margin: 14px 0 8px;
            color: #334155;
            font-weight: 600;
        }

        .quick-form input[type="text"],
        .quick-form textarea {
            display: block;
            width: 100%;
            padding: 12px 14px;
            border: 1.5px solid #cbd5e1;
            border-radius: 10px;
            box-sizing: border-box;
            font: inherit;
            transition: border-color 0.2s ease, box-shadow 0.2s ease;
        }

        .quick-form input:focus,
        .quick-form textarea:focus {
            outline: none;
            border-color: #6366f1;
            box-shadow: 0 0 0 4px rgba(99, 102, 241, 0.15);
        }

        .quick-form textarea {
            min-height: 110px;
            resize: vertical;
        }

        .quick-form .ui-btn {
            margin-top: 16px;
            border: none;
        }

        @media (max-width: 900px) {
            .me-columns {
                grid-template-columns: 1fr;
            }
        }

        @media (max-width: 600px) {
            .me-hero {
                flex-direction: column;
                text-align: center;
            }

            .me-tags {
                justify-content: center;
            }
        }

        @media (prefers-reduced-motion: reduce) {
            .me-avatar {
                animation: none;
            }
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

    <!-- ===== Banner ===== -->
    <section class="page-hero">
        <div class="me-hero">
            <?php if ($avatarUrl): ?>
                <img class="me-avatar" src="<?= htmlspecialchars($avatarUrl) ?>" alt="Your profile picture">
            <?php else: ?>
                <div class="me-avatar"><?= htmlspecialchars($initial) ?></div>
            <?php endif; ?>

            <div class="me-info">
                <span class="hero-eyebrow">My profile</span>
                <h1><?= htmlspecialchars($user["name"]) ?></h1>
                <p class="email"><?= htmlspecialchars($user["email"]) ?></p>

                <div class="me-tags">
                    <span><?= htmlspecialchars(ucfirst($user["role"])) ?></span>
                    <span>
                        Member since
                        <?= htmlspecialchars(date("M Y", strtotime($user["created_at"]))) ?>
                    </span>
                </div>

                <div class="page-hero-actions">
                    <a href="edit_profile.php" class="ui-btn light">Edit Profile &amp; Photo</a>
                    <a href="create_regret.php" class="ui-btn ghost">+ Share a Regret</a>
                </div>
            </div>
        </div>
    </section>

    <?php if ($error !== ""): ?>
        <div class="alert alert-error">
            <div class="alert-text"><?= htmlspecialchars($error) ?></div>
        </div>
    <?php endif; ?>

    <?php if ($success !== ""): ?>
        <div class="alert alert-success">
            <div class="alert-text"><?= htmlspecialchars($success) ?></div>
        </div>
    <?php endif; ?>

    <!-- ===== Numbers ===== -->
    <section class="me-grid">
        <?php foreach ($numbers as $index => [$label, $value]): ?>
            <div class="ui-card hover me-stat ui-in" style="--d: <?= 0.15 + $index * 0.08 ?>s;">
                <strong data-count="<?= $value ?>"><?= $value ?></strong>
                <span><?= htmlspecialchars($label) ?></span>
            </div>
        <?php endforeach; ?>
    </section>

    <div class="me-columns">

        <div>
            <!-- ===== About me ===== -->
            <section class="ui-card me-card ui-in" style="--d: 0.4s;">
                <h2>About me</h2>

                <?php if (trim((string) $user["bio"]) !== ""): ?>
                    <p class="bio-text"><?= htmlspecialchars($user["bio"]) ?></p>
                <?php else: ?>
                    <p class="bio-empty">
                        You have not written anything about yourself yet.
                        A short bio helps readers connect with your stories.
                    </p>
                <?php endif; ?>
            </section>

            <!-- ===== Recent stories ===== -->
            <section class="ui-card me-card ui-in" style="--d: 0.5s;">
                <h2>My recent stories</h2>

                <?php if ($recent->num_rows > 0): ?>
                    <ul class="story-list">
                        <?php while ($story = $recent->fetch_assoc()): ?>
                            <li>
                                <div>
                                    <?php if ($story["status"] === "published"): ?>
                                        <a class="title" href="regret.php?id=<?= (int) $story["regret_id"] ?>">
                                            <?= htmlspecialchars($story["title"]) ?>
                                        </a>
                                    <?php else: ?>
                                        <span class="title" style="font-weight: 600;">
                                            <?= htmlspecialchars($story["title"]) ?>
                                        </span>
                                    <?php endif; ?>
                                    <small>
                                        <?= htmlspecialchars(date("d M Y", strtotime($story["created_at"]))) ?>
                                    </small>
                                </div>
                                <span class="ui-tag <?= $story["status"] === "published" ? "green" : "red" ?>">
                                    <?= htmlspecialchars(ucfirst($story["status"])) ?>
                                </span>
                            </li>
                        <?php endwhile; ?>
                    </ul>

                    <div class="card-foot">
                        <a href="my_regrets.php" class="ui-btn outline small">See all my regrets</a>
                    </div>
                <?php else: ?>
                    <p class="bio-empty">You have not shared any stories yet.</p>
                    <a href="create_regret.php" class="ui-btn primary small">Share Your First Regret</a>
                <?php endif; ?>
            </section>
        </div>

        <div>
            <!-- ===== Quick edit ===== -->
            <section class="ui-card me-card ui-in" style="--d: 0.45s;">
                <h2>Quick edit</h2>

                <form method="POST" action="profile.php" class="quick-form" data-validate>
                    <?= csrf_field() ?>

                    <label for="name">Full Name</label>
                    <input
                        type="text"
                        id="name" data-counter
                        name="name"
                        maxlength="100"
                        value="<?= htmlspecialchars($user["name"]) ?>"
                        required
                    >

                    <label for="bio">About Me (Bio)</label>
                    <textarea
                        id="bio" data-counter
                        name="bio"
                        maxlength="1000"
                        placeholder="Write a little about yourself..."
                    ><?= htmlspecialchars($user["bio"] ?? "") ?></textarea>

                    <button type="submit" class="ui-btn primary">Update Profile</button>
                </form>
            </section>

            <!-- ===== Account ===== -->
            <section class="ui-card me-card ui-in" style="--d: 0.55s;">
                <h2>Account details</h2>

                <ul class="info-list">
                    <li><span>Email</span><strong><?= htmlspecialchars($user["email"]) ?></strong></li>
                    <li>
                        <span>Account type</span>
                        <strong>
                            <span class="ui-tag"><?= htmlspecialchars(ucfirst($user["role"])) ?></span>
                        </strong>
                    </li>
                    <li>
                        <span>Member since</span>
                        <strong><?= htmlspecialchars(date("d M Y", strtotime($user["created_at"]))) ?></strong>
                    </li>
                </ul>
            </section>
        </div>

    </div>

</main>

<footer class="footer">
    <p>Learn from mistakes. Grow from experiences.</p>
    <p>&copy; <?= date("Y") ?> Regret Exchange</p>
</footer>

<script src="js/ui.js"></script>
<script src="js/validation.js"></script>
</body>
</html>
<?php
$conn->close();
?>