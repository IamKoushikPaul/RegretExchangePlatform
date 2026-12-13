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
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Edit Profile | Regret Exchange</title>
    <link rel="stylesheet" href="css/style.css">
    <link rel="stylesheet" href="css/inner-pages.css">
    <link rel="stylesheet" href="css/theme.css">

    <style>
        /* ================= Edit Profile page design ================= */
        .ep-wrap {
            position: relative;
            z-index: 1;
            max-width: none;
            margin: 34px 0 60px;
            padding: 0 var(--page-gutter, 48px);
        }

        .ep-wrap [hidden] { display: none !important; }

        .ep-top {
            display: flex;
            flex-wrap: wrap;
            gap: 12px;
            margin-bottom: 8px;
        }

        .ep-top .back-link { margin: 0; }

        .ep-head { margin: 18px 0 26px; }

        .ep-head h1 {
            margin: 0 0 6px;
            font-size: 36px;
            font-weight: 800;
            background: linear-gradient(120deg, #3b0f8c, #7c3aed 55%, #c026d3);
            -webkit-background-clip: text;
            background-clip: text;
            -webkit-text-fill-color: transparent;
            color: transparent;
        }

        .ep-head p {
            margin: 0;
            color: #6b6785;
            font-size: 16px;
        }

        .ep-msg {
            display: flex;
            align-items: flex-start;
            gap: 10px;
            margin: 0 0 22px;
            padding: 14px 18px;
            border-radius: 14px;
            border-left: 5px solid;
            font-weight: 500;
            box-shadow: 0 8px 22px rgba(15, 23, 42, 0.06);
        }

        .ep-msg.error   { background: #fff1f2; border-color: #e11d48; color: #9f1239; }
        .ep-msg.success { background: #ecfdf5; border-color: #10b981; color: #065f46; }

        .ep-layout {
            display: grid;
            grid-template-columns: 380px minmax(0, 1fr);
            gap: 26px;
            align-items: start;
        }

        .ep-card {
            background: rgba(255, 255, 255, 0.78);
            -webkit-backdrop-filter: blur(14px);
            backdrop-filter: blur(14px);
            border: 1px solid rgba(255, 255, 255, 0.95);
            border-radius: 24px;
            box-shadow: 0 18px 44px rgba(91, 33, 182, 0.13);
            overflow: hidden;
        }

        /* ---------- Left card: photo ---------- */
        .ep-side { position: sticky; top: 90px; }

        .ep-cover {
            height: 96px;
            background: linear-gradient(120deg, #5b21b6, #7c3aed 50%, #c026d3);
        }

        .ep-side-body {
            padding: 0 24px 26px;
            text-align: center;
        }

        .ep-avatar {
            position: relative;
            width: 128px;
            height: 128px;
            margin: -64px auto 14px;
            border-radius: 50%;
            border: 5px solid #ffffff;
            background: linear-gradient(135deg, #7c3aed, #c026d3);
            box-shadow: 0 14px 30px rgba(124, 58, 237, 0.35);
            overflow: hidden;
            display: flex;
            align-items: center;
            justify-content: center;
            color: #ffffff;
            font-size: 52px;
            font-weight: 700;
        }

        .ep-avatar img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            display: block;
        }

        .ep-name {
            margin: 0;
            font-size: 20px;
            font-weight: 700;
            overflow-wrap: anywhere;
        }

        .ep-email {
            margin: 2px 0 14px;
            color: #6b6785;
            font-size: 14px;
            overflow-wrap: anywhere;
        }

        .ep-chips {
            display: flex;
            justify-content: center;
            flex-wrap: wrap;
            gap: 8px;
            margin-bottom: 20px;
        }

        .ep-chip {
            padding: 4px 12px;
            border-radius: 999px;
            background: #f3effe;
            color: #5b21b6;
            font-size: 12.5px;
            font-weight: 600;
        }

        .ep-photo-actions {
            display: flex;
            flex-direction: column;
            gap: 10px;
        }

        .ep-file { position: absolute; width: 1px; height: 1px; opacity: 0; pointer-events: none; }

        .ep-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            padding: 11px 18px;
            border: 1.5px solid transparent;
            border-radius: 12px;
            font: inherit;
            font-size: 14.5px;
            font-weight: 600;
            line-height: 1.2;
            text-decoration: none;
            cursor: pointer;
            transition: transform .2s ease, box-shadow .2s ease, background .2s ease, color .2s ease;
        }

        .ep-btn:hover { transform: translateY(-2px); }

        .ep-btn.primary {
            background: linear-gradient(135deg, #7c3aed, #a855f7);
            color: #ffffff;
            box-shadow: 0 10px 22px rgba(124, 58, 237, 0.32);
        }

        .ep-btn.primary:hover { box-shadow: 0 14px 28px rgba(124, 58, 237, 0.42); }

        .ep-btn.soft {
            background: #f5f3ff;
            border-color: #ddd6fe;
            color: #5b21b6;
        }

        .ep-btn.soft:hover { background: #ede9fe; }

        .ep-btn.danger {
            background: #fff1f2;
            border-color: #fecdd3;
            color: #be123c;
        }

        .ep-btn.danger:hover { background: #ffe4e6; }

        /* "Remove photo" is a real checkbox so it works even without JavaScript */
        .ep-remove input { position: absolute; width: 1px; height: 1px; opacity: 0; pointer-events: none; }
        .ep-remove .on { display: none; }
        .ep-remove input:checked ~ .off { display: none; }
        .ep-remove input:checked ~ .on { display: inline; }
        .ep-remove input:checked ~ .on,
        .ep-remove:has(input:checked) { background: #fef3c7; border-color: #fcd34d; color: #92400e; }
        .ep-remove input:focus-visible ~ span { outline: 2px solid #7c3aed; outline-offset: 3px; }

        .ep-photo-note {
            min-height: 20px;
            margin: 14px 0 0;
            color: #6b6785;
            font-size: 13px;
            line-height: 1.5;
            overflow-wrap: anywhere;
        }

        .ep-photo-note.bad { color: #be123c; font-weight: 600; }
        .ep-photo-note.warn { color: #92400e; font-weight: 600; }

        /* ---------- Right card: form ---------- */
        .ep-main { padding: 30px 32px 32px; }

        .ep-main h2 {
            margin: 0 0 4px;
            font-size: 22px;
        }

        .ep-sub {
            margin: 0 0 8px;
            color: #6b6785;
            font-size: 14.5px;
        }

        .ep-label {
            display: block;
            margin: 22px 0 8px;
            font-size: 14.5px;
            font-weight: 600;
            color: #1f1b2e;
        }

        .ep-main .ep-input {
            display: block;
            width: 100%;
            box-sizing: border-box;
            padding: 13px 16px;
            border: 1.5px solid #ddd6fe;
            border-radius: 13px;
            background: #ffffff;
            color: #1f1b2e;
            font: inherit;
            font-size: 15.5px;
            transition: border-color .2s ease, box-shadow .2s ease;
        }

        .ep-main textarea.ep-input {
            min-height: 150px;
            resize: vertical;
            line-height: 1.6;
        }

        .ep-main .ep-input:focus {
            outline: none;
            border-color: #7c3aed;
            background: #ffffff;
            box-shadow: 0 0 0 4px rgba(124, 58, 237, 0.15);
        }

        .ep-readonly {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
            gap: 14px;
            margin-top: 8px;
        }

        .ep-info {
            padding: 14px 16px;
            border-radius: 14px;
            background: #f8f7fc;
            border: 1px solid #ece8f8;
        }

        .ep-info small {
            display: block;
            color: #8a86a3;
            font-size: 12px;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: .05em;
        }

        .ep-info span {
            display: block;
            margin-top: 2px;
            font-weight: 600;
            overflow-wrap: anywhere;
        }

        .ep-divider {
            height: 1px;
            margin: 28px 0 4px;
            background: linear-gradient(90deg, transparent, #e4e0f2, transparent);
        }

        .ep-actions {
            display: flex;
            flex-wrap: wrap;
            gap: 12px;
            margin-top: 26px;
        }

        .ep-actions .ep-btn { min-width: 150px; padding: 13px 26px; font-size: 15.5px; }

        .ep-danger {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 16px;
            margin-top: 22px;
            padding: 16px 18px;
            border: 1px solid #fecdd3;
            border-radius: 14px;
            background: #fff7f8;
        }

        .ep-danger strong { color: #9f1239; }

        .ep-danger p {
            margin: 4px 0 0;
            color: #6b6785;
            font-size: 14px;
            max-width: 460px;
        }

        @media (max-width: 860px) {
            .ep-layout { grid-template-columns: 1fr; }
            .ep-side { position: static; }
            .ep-main { padding: 24px 20px 26px; }
            .ep-head h1 { font-size: 30px; }
        }

        @media (max-width: 480px) {
            .ep-wrap { padding: 0 14px; }
            .ep-actions .ep-btn { flex: 1 1 100%; }
        }
    </style>
</head>
<body>

<?php require __DIR__ . "/includes/navbar.php"; ?>
<?php require __DIR__ . "/includes/page_bg.php"; ?>

<main class="ep-wrap">

    <div class="ep-top">
        <a href="dashboard.php" class="back-link no-arrow">Back to Dashboard</a>
        <a href="profile.php" class="back-link no-arrow">View My Profile</a>
    </div>

    <div class="ep-head">
        <h1>Edit Profile</h1>
        <p>Update your photo, name and bio so people know who you are.</p>
    </div>

    <?php if ($error !== ""): ?>
        <div class="ep-msg error"><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>

    <?php if ($success !== ""): ?>
        <div class="ep-msg success"><?= htmlspecialchars($success) ?></div>
    <?php endif; ?>

    <form method="POST" action="edit_profile.php" enctype="multipart/form-data" data-validate>
        <?= csrf_field() ?>

        <div class="ep-layout">

            <!-- ============ Photo card ============ -->
            <aside class="ep-card ep-side">
                <div class="ep-cover"></div>

                <div class="ep-side-body">
                    <div class="ep-avatar" id="epAvatar">
                        <img
                            id="epImg"
                            src="<?= $avatarUrl ? htmlspecialchars($avatarUrl) : "" ?>"
                            data-original="<?= $avatarUrl ? htmlspecialchars($avatarUrl) : "" ?>"
                            alt="Your profile picture"
                            <?= $avatarUrl ? "" : "hidden" ?>
                        >
                        <span id="epInitial" <?= $avatarUrl ? "hidden" : "" ?>>
                            <?= htmlspecialchars($initial) ?>
                        </span>
                    </div>

                    <h2 class="ep-name"><?= htmlspecialchars($user["name"]) ?></h2>
                    <p class="ep-email"><?= htmlspecialchars($user["email"]) ?></p>

                    <div class="ep-chips">
                        <span class="ep-chip"><?= htmlspecialchars(ucfirst($user["role"])) ?></span>
                        <span class="ep-chip">
                            Since <?= htmlspecialchars(date("M Y", strtotime($user["created_at"]))) ?>
                        </span>
                    </div>

                    <div class="ep-photo-actions">
                        <input
                            class="ep-file"
                            type="file"
                            id="profile_picture"
                            name="profile_picture"
                            accept="image/jpeg,image/png,image/webp"
                        >

                        <label for="profile_picture" class="ep-btn primary">
                            <?= $avatarUrl ? "Change photo" : "Upload photo" ?>
                        </label>

                        <?php if ($avatarUrl): ?>
                            <label class="ep-btn danger ep-remove">
                                <input type="checkbox" name="remove_picture" value="1" id="removePic">
                                <span class="off">Remove photo</span>
                                <span class="on">Undo remove</span>
                            </label>
                        <?php endif; ?>
                    </div>

                    <p class="ep-photo-note" id="epNote">
                        JPG, PNG or WEBP, up to 2 MB.
                    </p>
                </div>
            </aside>

            <!-- ============ Details card ============ -->
            <section class="ep-card ep-main">
                <h2>Your details</h2>
                <p class="ep-sub">This is what other members see next to your stories.</p>

                <label class="ep-label" for="name">Full Name</label>
                <input
                    class="ep-input"
                    type="text"
                    id="name"
                    name="name"
                    data-counter
                    maxlength="100"
                    value="<?= htmlspecialchars($user["name"]) ?>"
                    required
                >

                <label class="ep-label" for="bio">About Me (Bio)</label>
                <textarea
                    class="ep-input"
                    id="bio"
                    name="bio"
                    data-counter
                    maxlength="1000"
                    placeholder="Write a little about yourself..."
                ><?= htmlspecialchars($user["bio"] ?? "") ?></textarea>

                <div class="ep-divider"></div>

                <label class="ep-label">Account</label>
                <div class="ep-readonly">
                    <div class="ep-info">
                        <small>Email</small>
                        <span><?= htmlspecialchars($user["email"]) ?></span>
                    </div>
                    <div class="ep-info">
                        <small>Account type</small>
                        <span><?= htmlspecialchars(ucfirst($user["role"])) ?></span>
                    </div>
                    <div class="ep-info">
                        <small>Member since</small>
                        <span><?= htmlspecialchars(date("d M Y", strtotime($user["created_at"]))) ?></span>
                    </div>
                </div>

                <div class="ep-actions">
                    <button type="submit" class="ep-btn primary">Save Changes</button>
                    <a href="profile.php" class="ep-btn soft">Cancel</a>
                </div>

                <div class="ep-divider"></div>

                <div class="ep-danger">
                    <div>
                        <strong>Delete account</strong>
                        <p>Permanently remove your account and everything you shared. This cannot be undone.</p>
                    </div>
                    <a href="delete_account.php" class="ep-btn danger">Delete my account</a>
                </div>
            </section>

        </div>
    </form>

</main>

<footer class="footer">
    <p>Learn from mistakes. Grow from experiences.</p>
    <p>&copy; 2026 Regret Exchange</p>
</footer>

<script src="js/validation.js"></script>
<script>
// Live photo preview: choose a photo or press "Remove photo" and the big
// picture changes at once. The server still checks everything again.
(function () {
    "use strict";

    var input    = document.getElementById("profile_picture");
    var remove   = document.getElementById("removePic");
    var image    = document.getElementById("epImg");
    var initial  = document.getElementById("epInitial");
    var note     = document.getElementById("epNote");
    var original = image.getAttribute("data-original") || "";
    var defaultNote = note.textContent.trim();
    var objectUrl = null;
    var TYPES = ["image/jpeg", "image/png", "image/webp"];
    var MAX = 2 * 1024 * 1024;

    function show(src) {
        if (src) {
            image.src = src;
            image.hidden = false;
            initial.hidden = true;
        } else {
            image.removeAttribute("src");
            image.hidden = true;
            initial.hidden = false;
        }
    }

    function say(text, kind) {
        note.textContent = text;
        note.className = "ep-photo-note" + (kind ? " " + kind : "");
    }

    function freeUrl() {
        if (objectUrl) {
            URL.revokeObjectURL(objectUrl);
            objectUrl = null;
        }
    }

    function currentOriginal() {
        return remove && remove.checked ? "" : original;
    }

    input.addEventListener("change", function () {
        var file = input.files && input.files[0];

        freeUrl();

        if (!file) {
            show(currentOriginal());
            say(defaultNote, "");
            return;
        }

        if (TYPES.indexOf(file.type) === -1) {
            input.value = "";
            show(currentOriginal());
            say("Please choose a JPG, PNG or WEBP image.", "bad");
            return;
        }

        if (file.size > MAX) {
            input.value = "";
            show(currentOriginal());
            say("This photo is too big. The limit is 2 MB.", "bad");
            return;
        }

        objectUrl = URL.createObjectURL(file);
        show(objectUrl);
        say(file.name + " (" + Math.round(file.size / 1024) + " KB). Press Save Changes to keep it.", "");

        // A new photo replaces the old one, so "remove" is not needed
        if (remove) {
            remove.checked = false;
        }
    });

    if (remove) {
        remove.addEventListener("change", function () {
            if (remove.checked) {
                input.value = "";
                freeUrl();
                show("");
                say("Your photo will be removed when you press Save Changes.", "warn");
            } else {
                show(original);
                say(defaultNote, "");
            }
        });
    }
})();
</script>
</body>
</html>
<?php
$conn->close();
?>