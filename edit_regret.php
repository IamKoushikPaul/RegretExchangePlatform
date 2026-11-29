<?php
session_start();

require_once __DIR__ . "/includes/database.php";
require_once __DIR__ . "/includes/csrf.php";

if (!isset($_SESSION["user_id"])) {
    header("Location: login.php");
    exit;
}

$userId = (int) $_SESSION["user_id"];

if (
    !isset($_GET["id"]) ||
    !ctype_digit($_GET["id"]) ||
    (int) $_GET["id"] < 1
) {
    header("Location: my_regrets.php");
    exit;
}

$regretId = (int) $_GET["id"];

// Load the regret, but only if it belongs to this user
$stmt = $conn->prepare("
    SELECT category_id, title, what_happened, my_regret, lesson, advice,
           status, created_at
    FROM regrets
    WHERE regret_id = ? AND user_id = ?
");
$stmt->bind_param("ii", $regretId, $userId);
$stmt->execute();
$regret = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$regret) {
    $conn->close();
    header("Location: my_regrets.php");
    exit;
}

$categoryId   = (string) $regret["category_id"];
$title        = $regret["title"];
$whatHappened = $regret["what_happened"];
$myRegret     = $regret["my_regret"];
$lesson       = $regret["lesson"];
$advice       = $regret["advice"];
$error        = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $categoryId   = $_POST["category_id"] ?? "";
    $title        = trim($_POST["title"] ?? "");
    $whatHappened = trim($_POST["what_happened"] ?? "");
    $myRegret     = trim($_POST["my_regret"] ?? "");
    $lesson       = trim($_POST["lesson"] ?? "");
    $advice       = trim($_POST["advice"] ?? "");

    if (!csrf_valid()) {
        $error = "Your session expired. Please try again.";
    } elseif (
        $title === "" || $whatHappened === "" || $myRegret === "" ||
        $lesson === "" || $advice === ""
    ) {
        $error = "Please fill in all fields.";
    } elseif (mb_strlen($title) > 200) {
        $error = "Title cannot exceed 200 characters.";
    } elseif (
        mb_strlen($whatHappened) > 3000 || mb_strlen($myRegret) > 3000 ||
        mb_strlen($lesson) > 3000 || mb_strlen($advice) > 3000
    ) {
        $error = "Each text box can have at most 3000 characters.";
    } elseif (
        !filter_var($categoryId, FILTER_VALIDATE_INT) ||
        (int) $categoryId < 1
    ) {
        $error = "Please select a valid category.";
    } else {
        $newCategoryId = (int) $categoryId;

        $stmt = $conn->prepare("
            SELECT category_id FROM categories WHERE category_id = ?
        ");
        $stmt->bind_param("i", $newCategoryId);
        $stmt->execute();
        $stmt->store_result();
        $categoryExists = $stmt->num_rows > 0;
        $stmt->close();

        if (!$categoryExists) {
            $error = "The selected category does not exist.";
        } else {
            // Status is NOT changed here, so admin-hidden stories stay hidden
            $stmt = $conn->prepare("
                UPDATE regrets
                SET category_id = ?, title = ?, what_happened = ?,
                    my_regret = ?, lesson = ?, advice = ?
                WHERE regret_id = ? AND user_id = ?
            ");
            $stmt->bind_param(
                "isssssii",
                $newCategoryId,
                $title,
                $whatHappened,
                $myRegret,
                $lesson,
                $advice,
                $regretId,
                $userId
            );

            if ($stmt->execute()) {
                $stmt->close();
                $conn->close();
                header("Location: my_regrets.php?msg=updated");
                exit;
            }

            $stmt->close();
            $error = "Unable to update your regret. Please try again.";
        }
    }
}

$categories = $conn->query("
    SELECT category_id, category_name
    FROM categories
    ORDER BY category_name ASC
");

// Numbers shown in the side card
$stmt = $conn->prepare("SELECT COUNT(*) FROM supports WHERE regret_id = ?");
$stmt->bind_param("i", $regretId);
$stmt->execute();
$helpfulCount = (int) $stmt->get_result()->fetch_row()[0];
$stmt->close();

$stmt = $conn->prepare("SELECT COUNT(*) FROM comments WHERE regret_id = ? AND status = 'visible'");
$stmt->bind_param("i", $regretId);
$stmt->execute();
$commentCount = (int) $stmt->get_result()->fetch_row()[0];
$stmt->close();

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Edit Regret | Regret Exchange</title>
    <link rel="stylesheet" href="css/style.css">
</head>
<body>

<?php require __DIR__ . "/includes/page_bg.php"; ?>
<?php require __DIR__ . "/includes/navbar.php"; ?>

<main class="ui-page">

    <a href="my_regrets.php" class="back-link">
        <span class="back-arrow" aria-hidden="true"></span>
        <span>Back to My Regrets</span>
    </a>

    <section class="page-hero">
        <span class="hero-eyebrow">Update your story</span>
        <h1>Edit Your Regret</h1>
        <p>Fix a mistake, add more detail or make your lesson clearer.</p>
    </section>

    <?php if ($error !== ""): ?>
        <div class="alert alert-error">
            <div class="alert-text"><?= htmlspecialchars($error) ?></div>
        </div>
    <?php endif; ?>

    <div class="create-layout">

        <section class="ui-card form-card ui-in" style="--d: 0.1s;">
            <form
                method="POST"
                action="edit_regret.php?id=<?= $regretId ?>"
                class="create-form"
                data-validate
            >
                <?= csrf_field() ?>

                <div class="form-section">
                    <h2 class="section-title">
                        <span class="section-number">1</span> The basics
                    </h2>
                    <p class="section-hint">The topic and the title of your story.</p>

                    <label for="category_id">Category</label>
                    <select id="category_id" name="category_id" required>
                        <option value="">Select a category</option>
                        <?php while ($category = $categories->fetch_assoc()): ?>
                            <option
                                value="<?= (int) $category["category_id"] ?>"
                                <?= $categoryId === (string) $category["category_id"] ? "selected" : "" ?>
                            >
                                <?= htmlspecialchars($category["category_name"]) ?>
                            </option>
                        <?php endwhile; ?>
                    </select>

                    <label for="title">Regret Title</label>
                    <input
                        type="text"
                        id="title" data-counter
                        name="title"
                        maxlength="200"
                        value="<?= htmlspecialchars($title) ?>"
                        required
                    >
                </div>

                <div class="form-section">
                    <h2 class="section-title">
                        <span class="section-number">2</span> Your story
                    </h2>
                    <p class="section-hint">What happened and how you feel about it.</p>

                    <label for="what_happened">What Happened?</label>
                    <textarea
                        id="what_happened" maxlength="3000" data-counter
                        name="what_happened"
                        required
                    ><?= htmlspecialchars($whatHappened) ?></textarea>

                    <label for="my_regret">My Regret</label>
                    <textarea
                        id="my_regret" maxlength="3000" data-counter
                        name="my_regret"
                        required
                    ><?= htmlspecialchars($myRegret) ?></textarea>
                </div>

                <div class="form-section">
                    <h2 class="section-title">
                        <span class="section-number">3</span> The lesson
                    </h2>
                    <p class="section-hint">The part that helps other people the most.</p>

                    <label for="lesson">What I Learned</label>
                    <textarea
                        id="lesson" maxlength="3000" data-counter
                        name="lesson"
                        required
                    ><?= htmlspecialchars($lesson) ?></textarea>

                    <label for="advice">Advice for Others</label>
                    <textarea
                        id="advice" maxlength="3000" data-counter
                        name="advice"
                        required
                    ><?= htmlspecialchars($advice) ?></textarea>
                </div>

                <div class="submit-row">
                    <button type="submit" class="ui-btn primary">Save Changes</button>
                    <a href="my_regrets.php" class="ui-btn outline">Cancel</a>
                </div>
            </form>
        </section>

        <aside class="ui-in" style="--d: 0.25s;">
            <div class="ui-card side-card">
                <h2>About this story</h2>

                <ul class="info-list">
                    <li>
                        <span>Status</span>
                        <strong>
                            <span class="ui-tag <?= $regret["status"] === "published" ? "green" : "red" ?>">
                                <?= htmlspecialchars(ucfirst($regret["status"])) ?>
                            </span>
                        </strong>
                    </li>
                    <li>
                        <span>Created</span>
                        <strong>
                            <?= htmlspecialchars(date("d M Y", strtotime($regret["created_at"]))) ?>
                        </strong>
                    </li>
                </ul>

                <div class="mini-stats">
                    <div>
                        <strong><?= $helpfulCount ?></strong>
                        <span>Helpful votes</span>
                    </div>
                    <div>
                        <strong><?= $commentCount ?></strong>
                        <span>Comments</span>
                    </div>
                </div>

                <?php if ($regret["status"] === "hidden"): ?>
                    <p style="margin: 16px 0 0; color: #92400e; font-size: 14px;">
                        An admin has hidden this story, so other readers cannot see it.
                    </p>
                <?php else: ?>
                    <a
                        href="regret.php?id=<?= $regretId ?>"
                        class="ui-btn outline small"
                        style="display: block; margin-top: 16px; text-align: center;"
                    >View story</a>
                <?php endif; ?>
            </div>

            <div class="ui-card side-card" style="border: 1px solid #fecaca;">
                <h2>Delete story</h2>
                <p style="margin: 0 0 14px; color: #64748b; font-size: 14px;">
                    This removes the story, its comments and helpful votes for good.
                </p>

                <form
                    method="POST"
                    action="delete_regret.php"
                    onsubmit="return confirm('Delete this story permanently? Its comments and helpful votes will also be deleted.');"
                >
                    <?= csrf_field() ?>
                    <input type="hidden" name="regret_id" value="<?= $regretId ?>">
                    <button type="submit" class="ui-btn danger small">Delete this story</button>
                </form>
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
</body>
</html>
<?php
$conn->close();
?>