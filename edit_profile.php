<?php
session_start();

require_once __DIR__ . "/includes/database.php";
require_once __DIR__ . "/includes/csrf.php";

if (!isset($_SESSION["user_id"])) {
    header("Location: login.php");
    exit;
}

// ---------- Profile picture upload ----------
const AVATAR_DIR       = __DIR__ . "/uploads/avatars/";
const AVATAR_MAX_BYTES = 2 * 1024 * 1024; // 2 MB

// Returns the saved file name, or null if no file was chosen.
// If something is wrong, $error is filled with a message.
function save_profile_picture(array $file, string &$error): ?string
{
    $code = $file["error"] ?? UPLOAD_ERR_NO_FILE;

    if ($code === UPLOAD_ERR_NO_FILE) {
        return null;
    }

    if ($code === UPLOAD_ERR_INI_SIZE || $code === UPLOAD_ERR_FORM_SIZE) {
        $error = "Profile picture must be 2 MB or smaller.";
        return null;
    }

    if ($code !== UPLOAD_ERR_OK) {
        $error = "Profile picture upload failed. Please try again.";
        return null;
    }

    if ($file["size"] > AVATAR_MAX_BYTES) {
        $error = "Profile picture must be 2 MB or smaller.";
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
        $error = "Profile picture must be a JPG, PNG or WEBP image.";
        return null;
    }

    if (!is_dir(AVATAR_DIR)) {
        mkdir(AVATAR_DIR, 0755, true);
    }

    // Never let PHP run inside the upload folder
    $htaccess = AVATAR_DIR . ".htaccess";
    if (!file_exists($htaccess)) {
        file_put_contents(
            $htaccess,
            "<FilesMatch \"\\.(php|phtml|phar)$\">\n" .
            "    Require all denied\n" .
            "</FilesMatch>\n"
        );
    }

    // Random name, so users cannot overwrite each other's files
    $fileName = bin2hex(random_bytes(16)) . "." . $allowed[$info[2]];

    if (!move_uploaded_file($file["tmp_name"], AVATAR_DIR . $fileName)) {
        $error = "Could not save the profile picture.";
        return null;
    }

    return $fileName;
}

function delete_profile_picture(?string $fileName): void
{
    if ($fileName && preg_match('/^[a-f0-9]{32}\.(jpg|png|webp)$/', $fileName)) {
        @unlink(AVATAR_DIR . $fileName);
    }
}
// --------------------------------------------

$userId = (int) $_SESSION["user_id"];
$error = "";
$success = "";

// Update profile when the form is submitted
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $name = trim($_POST["name"] ?? "");
    $bio = trim($_POST["bio"] ?? "");
    $removePicture = isset($_POST["remove_picture"]);

    // Current picture, so we can replace or remove it
    $stmt = $conn->prepare("SELECT profile_picture FROM users WHERE user_id = ?");
    $stmt->bind_param("i", $userId);
    $stmt->execute();
    $oldPicture = $stmt->get_result()->fetch_assoc()["profile_picture"] ?? null;
    $stmt->close();

    if (!csrf_valid()) {
        $error = "Your session expired. Please try again.";
    } elseif ($name === "") {
        $error = "Name is required.";
    } elseif (mb_strlen($name) > 100) {
        $error = "Name cannot exceed 100 characters.";
    } elseif (mb_strlen($bio) > 1000) {
        $error = "Bio cannot exceed 1000 characters.";
    } else {
        // Optional new picture (null when no file is chosen)
        $newPicture = save_profile_picture(
            $_FILES["profile_picture"] ?? ["error" => UPLOAD_ERR_NO_FILE],
            $error
        );

        if ($error === "") {
            if ($newPicture !== null) {
                $pictureValue = $newPicture;        // replaced
            } elseif ($removePicture) {
                $pictureValue = null;               // removed
            } else {
                $pictureValue = $oldPicture;        // unchanged
            }

            $bioValue = $bio === "" ? null : $bio;

            $stmt = $conn->prepare("
                UPDATE users
                SET name = ?, bio = ?, profile_picture = ?
                WHERE user_id = ?
            ");
            $stmt->bind_param("sssi", $name, $bioValue, $pictureValue, $userId);

            if ($stmt->execute()) {
                $_SESSION["user_name"] = $name;
                $success = "Your profile has been updated successfully.";

                // Delete the old file only after the update worked
                if ($pictureValue !== $oldPicture) {
                    delete_profile_picture($oldPicture);
                }
            } else {
                delete_profile_picture($newPicture);
                $error = "Unable to update your profile. Please try again.";
            }

            $stmt->close();
        }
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

$pictureFile = $user["profile_picture"] ?? "";
$avatarUrl = preg_match('/^[a-f0-9]{32}\.(jpg|png|webp)$/', $pictureFile)
    ? "uploads/avatars/" . $pictureFile
    : null;
$initial = mb_strtoupper(mb_substr($user["name"], 0, 1)) ?: "U";

// Numbers shown in the side card
$stmt = $conn->prepare("SELECT COUNT(*) FROM regrets WHERE user_id = ?");
$stmt->bind_param("i", $userId);
$stmt->execute();
$storyCount = (int) $stmt->get_result()->fetch_row()[0];
$stmt->close();

$stmt = $conn->prepare("
    SELECT COUNT(*)
    FROM supports s
    JOIN regrets r ON s.regret_id = r.regret_id
    WHERE r.user_id = ?
");
$stmt->bind_param("i", $userId);
$stmt->execute();
$helpfulCount = (int) $stmt->get_result()->fetch_row()[0];
$stmt->close();

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Edit Profile | Regret Exchange</title>
    <link rel="stylesheet" href="css/style.css">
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
        <span class="hero-eyebrow">Your account</span>
        <h1>Edit Profile</h1>
        <p>Change your photo, name and bio. Other readers see these on your stories.</p>
    </section>

    <?php if ($error !== ""): ?>
        <div class="alert alert-error">
            <div class="alert-text"><?= htmlspecialchars($error) ?></div>
        </div>
    <?php endif; ?>

    <?php if ($success !== ""): ?>
        <div class="alert alert-success">
            <div class="alert-text">
                <?= htmlspecialchars($success) ?>
                <a href="profile.php">View my profile</a>
            </div>
        </div>
    <?php endif; ?>

    <div class="create-layout">

        <section class="ui-card form-card ui-in" style="--d: 0.1s;">
            <form
                method="POST"
                action="edit_profile.php"
                enctype="multipart/form-data"
                class="create-form"
                data-validate
            >
                <?= csrf_field() ?>

                <div class="form-section">
                    <h2 class="section-title">
                        <span class="section-number">1</span> Profile picture
                    </h2>
                    <p class="section-hint">A clear photo of your face helps readers trust your story. It is optional.</p>

                    <div class="photo-row">
                        <div class="avatar-big">
                            <img
                                class="avatar-img"
                                alt="Your profile picture"
                                <?php if ($avatarUrl): ?>
                                    src="<?= htmlspecialchars($avatarUrl) ?>"
                                    data-original="<?= htmlspecialchars($avatarUrl) ?>"
                                <?php else: ?>
                                    hidden
                                <?php endif; ?>
                            >
                            <span class="avatar-initial" <?= $avatarUrl ? "hidden" : "" ?>>
                                <?= htmlspecialchars($initial) ?>
                            </span>
                        </div>

                        <div class="photo-controls">
                            <input
                                type="file"
                                id="profile_picture"
                                name="profile_picture"
                                accept="image/jpeg,image/png,image/webp"
                                data-avatar-preview
                            >
                            <small class="photo-note">
                                JPG, PNG or WEBP, up to 2 MB. Leave empty to keep your current picture.
                            </small>

                            <?php if ($avatarUrl): ?>
                                <label class="switch">
                                    <input type="checkbox" name="remove_picture" value="1" data-remove-photo>
                                    <span class="track"></span>
                                    Remove my current picture
                                </label>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>

                <div class="form-section">
                    <h2 class="section-title">
                        <span class="section-number">2</span> About you
                    </h2>
                    <p class="section-hint">Your name and a short bio.</p>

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
                </div>

                <div class="submit-row">
                    <button type="submit" class="ui-btn primary">Save Changes</button>
                    <a href="dashboard.php" class="ui-btn outline">Cancel</a>
                </div>
            </form>
        </section>

        <aside class="ui-in" style="--d: 0.25s;">
            <div class="ui-card side-card">
                <h2>Your account</h2>

                <ul class="info-list">
                    <li>
                        <span>Email</span>
                        <strong><?= htmlspecialchars($user["email"]) ?></strong>
                    </li>
                    <li>
                        <span>Account type</span>
                        <strong>
                            <span class="ui-tag"><?= htmlspecialchars(ucfirst($user["role"])) ?></span>
                        </strong>
                    </li>
                    <li>
                        <span>Member since</span>
                        <strong>
                            <?= htmlspecialchars(date("d M Y", strtotime($user["created_at"]))) ?>
                        </strong>
                    </li>
                </ul>

                <div class="mini-stats">
                    <div>
                        <strong><?= $storyCount ?></strong>
                        <span>Stories</span>
                    </div>
                    <div>
                        <strong><?= $helpfulCount ?></strong>
                        <span>Helpful votes</span>
                    </div>
                </div>
            </div>

            <div class="ui-card side-card">
                <h2>Quick links</h2>
                <div style="display: grid; gap: 10px;">
                    <a href="profile.php" class="ui-btn outline small">View My Profile</a>
                    <a href="my_regrets.php" class="ui-btn outline small">My Regrets</a>
                </div>
            </div>
        </aside>

    </div>

</main>

<footer class="footer">
    <p>Learn from mistakes. Grow from experiences.</p>
    <p>&copy; <?= date("Y") ?> Regret Exchange</p>
</footer>

<script src="js/ui.js"></script>
<script src="js/validation.js"></script>
<script src="js/avatar-preview.js"></script>
</body>
</html>
<?php
$conn->close();
?>