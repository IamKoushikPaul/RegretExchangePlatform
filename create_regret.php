<?php
require_once __DIR__ . "/includes/session.php";
start_secure_session();

require_once __DIR__ . "/includes/database.php";
require_once __DIR__ . "/includes/csrf.php";
require_once __DIR__ . "/includes/helpers.php";

if (!isset($_SESSION["user_id"])) {
    header("Location: login.php");
    exit;
}

$userId = (int) $_SESSION["user_id"];

$title = "";
$categoryId = "";
$whatHappened = "";
$myRegret = "";
$lesson = "";
$advice = "";
$error = "";
$success = "";

$categories = $conn->query(
    "SELECT category_id, category_name
     FROM categories
     ORDER BY category_name ASC"
);

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $title = trim($_POST["title"] ?? "");
    $categoryId = $_POST["category_id"] ?? "";
    $whatHappened = trim($_POST["what_happened"] ?? "");
    $myRegret = trim($_POST["my_regret"] ?? "");
    $lesson = trim($_POST["lesson"] ?? "");
    $advice = trim($_POST["advice"] ?? "");

    if (!csrf_valid()) {
        $error = "Your session expired. Please try again.";
    } elseif (!rate_limit_allow("create_regret_ip", 10, 3600)) {
        $error = "You have posted several stories recently. Please try again later.";
    } elseif (
        $title === "" ||
        $categoryId === "" ||
        $whatHappened === "" ||
        $myRegret === "" ||
        $lesson === "" ||
        $advice === ""
    ) {
        $error = "Please fill in all fields.";
    } elseif (
        mb_strlen($title) > 200 ||
        mb_strlen($whatHappened) > 3000 || mb_strlen($myRegret) > 3000 ||
        mb_strlen($lesson) > 3000 || mb_strlen($advice) > 3000
    ) {
        $error = "Title can have 200 characters and each text box 3000.";
    } elseif (
        !filter_var($categoryId, FILTER_VALIDATE_INT) ||
        (int) $categoryId < 1
    ) {
        $error = "Please select a valid category.";
    } else {
        $categoryId = (int) $categoryId;

        // Confirm the selected category exists
        $checkSql = "SELECT category_id
                     FROM categories
                     WHERE category_id = ?";

        $checkStmt = $conn->prepare($checkSql);
        $checkStmt->bind_param("i", $categoryId);
        $checkStmt->execute();
        $checkStmt->store_result();

        if ($checkStmt->num_rows === 0) {
            $error = "The selected category does not exist.";
        } else {
            // Save the regret for the logged-in user
            $sql = "INSERT INTO regrets (
                        user_id,
                        category_id,
                        title,
                        what_happened,
                        my_regret,
                        lesson,
                        advice,
                        status
                    ) VALUES (?, ?, ?, ?, ?, ?, ?, 'published')";

            $stmt = $conn->prepare($sql);
            $stmt->bind_param(
                "iisssss",
                $userId,
                $categoryId,
                $title,
                $whatHappened,
                $myRegret,
                $lesson,
                $advice
            );

            if ($stmt->execute()) {
                $success = "Your regret has been published successfully!";

                $title = "";
                $categoryId = "";
                $whatHappened = "";
                $myRegret = "";
                $lesson = "";
                $advice = "";
            } else {
                $error = "Unable to publish your regret. Please try again.";
            }

            $stmt->close();
        }

        $checkStmt->close();
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Share Your Regret | Regret Exchange</title>
    <?php require __DIR__ . "/includes/social_meta.php"; ?>
    <link rel="stylesheet" href="css/style.css">

    <style>
        .create-layout {
            display: grid;
            grid-template-columns: minmax(0, 1fr) 320px;
            gap: 24px;
            align-items: start;
        }

        .form-card {
            padding: 30px;
        }

        .form-section + .form-section {
            margin-top: 30px;
            padding-top: 26px;
            border-top: 1px dashed #dbe2f0;
        }

        .section-title {
            display: flex;
            align-items: center;
            gap: 12px;
            margin: 0 0 6px;
            font-size: 19px;
        }

        .section-number {
            display: flex;
            align-items: center;
            justify-content: center;
            width: 30px;
            height: 30px;
            border-radius: 50%;
            background: linear-gradient(135deg, #7c3aed, #a855f7);
            color: #ffffff;
            font-size: 14px;
            font-weight: 800;
        }

        .section-hint {
            margin: 0 0 12px;
            color: #94a3b8;
            font-size: 14px;
        }

        .create-form label {
            display: block;
            margin: 16px 0 8px;
            font-weight: 600;
            color: #334155;
        }

        .create-form input[type="text"],
        .create-form select,
        .create-form textarea {
            display: block;
            width: 100%;
            padding: 13px 14px;
            border: 1.5px solid #cbd5e1;
            border-radius: 10px;
            background: #ffffff;
            box-sizing: border-box;
            font: inherit;
            transition: border-color 0.2s ease, box-shadow 0.2s ease;
        }

        .create-form input:focus,
        .create-form select:focus,
        .create-form textarea:focus {
            outline: none;
            border-color: #7c3aed;
            box-shadow: 0 0 0 4px rgba(124, 58, 237, 0.15);
        }

        .create-form textarea {
            min-height: 130px;
            resize: vertical;
        }

        .submit-row {
            display: flex;
            align-items: center;
            gap: 14px;
            margin-top: 30px;
        }

        .submit-row .ui-btn.primary {
            padding: 14px 32px;
            font-size: 16px;
        }

        .tips-card {
            position: sticky;
            top: 90px;
        }

        .tips-card h2 {
            margin: 0 0 14px;
            font-size: 18px;
        }

        .tips-card ul {
            margin: 0;
            padding: 0;
            list-style: none;
        }

        .tips-card li {
            position: relative;
            margin-bottom: 14px;
            padding-left: 28px;
            color: #475569;
            font-size: 14px;
        }

        .tips-card li::before {
            content: "\2713";
            position: absolute;
            left: 0;
            top: 0;
            display: flex;
            align-items: center;
            justify-content: center;
            width: 20px;
            height: 20px;
            border-radius: 50%;
            background: #dcfce7;
            color: #166534;
            font-size: 12px;
            font-weight: 800;
        }

        .tips-card strong {
            display: block;
            color: #1e293b;
        }

        @media (max-width: 900px) {
            .create-layout {
                grid-template-columns: 1fr;
            }

            .tips-card {
                position: static;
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

    <section class="page-hero">
        <span class="hero-eyebrow">Your story matters</span>
        <h1>Share Your Regret</h1>
        <p>
            Tell what happened and what you learned.
            Your experience can help someone make a better choice.
        </p>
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
                <a href="my_regrets.php">See my regrets</a>
            </div>
        </div>
    <?php endif; ?>

    <div class="create-layout">

        <section class="ui-card form-card ui-in" style="--d: 0.1s;">
            <form
                method="POST"
                action="create_regret.php"
                class="create-form"
                data-validate
            >
                <?= csrf_field() ?>

                <div class="form-section">
                    <h2 class="section-title">
                        <span class="section-number">1</span> The basics
                    </h2>
                    <p class="section-hint">Choose a topic and give your story a title.</p>

                    <label for="category_id">Category</label>
                    <select id="category_id" name="category_id" required>
                        <option value="">Select a category</option>

                        <?php if ($categories): ?>
                            <?php while ($category = $categories->fetch_assoc()): ?>
                                <option
                                    value="<?= (int) $category["category_id"] ?>"
                                    <?= (string) $categoryId ===
                                        (string) $category["category_id"]
                                        ? "selected"
                                        : "" ?>
                                >
                                    <?= htmlspecialchars($category["category_name"]) ?>
                                </option>
                            <?php endwhile; ?>
                        <?php endif; ?>
                    </select>

                    <label for="title">Regret Title</label>
                    <input
                        type="text"
                        id="title" data-counter
                        name="title"
                        maxlength="200"
                        value="<?= htmlspecialchars($title) ?>"
                        placeholder="Give your story a short, clear title"
                        required
                    >
                </div>

                <div class="form-section">
                    <h2 class="section-title">
                        <span class="section-number">2</span> Your story
                    </h2>
                    <p class="section-hint">Describe the situation and how you feel about it.</p>

                    <label for="what_happened">What Happened?</label>
                    <textarea
                        id="what_happened" maxlength="3000" data-counter
                        name="what_happened"
                        placeholder="Describe your experience..."
                        required
                    ><?= htmlspecialchars($whatHappened) ?></textarea>

                    <label for="my_regret">My Regret</label>
                    <textarea
                        id="my_regret" maxlength="3000" data-counter
                        name="my_regret"
                        placeholder="What do you regret about this experience?"
                        required
                    ><?= htmlspecialchars($myRegret) ?></textarea>
                </div>

                <div class="form-section">
                    <h2 class="section-title">
                        <span class="section-number">3</span> The lesson
                    </h2>
                    <p class="section-hint">This is the part that helps others the most.</p>

                    <label for="lesson">What I Learned</label>
                    <textarea
                        id="lesson" maxlength="3000" data-counter
                        name="lesson"
                        placeholder="What lesson did you learn?"
                        required
                    ><?= htmlspecialchars($lesson) ?></textarea>

                    <label for="advice">Advice for Others</label>
                    <textarea
                        id="advice" maxlength="3000" data-counter
                        name="advice"
                        placeholder="What advice would you give to others?"
                        required
                    ><?= htmlspecialchars($advice) ?></textarea>
                </div>

                <div class="submit-row">
                    <button type="submit" class="ui-btn primary">
                        Publish Regret
                    </button>
                    <a href="dashboard.php" class="ui-btn outline">Cancel</a>
                </div>
            </form>
        </section>

        <aside class="ui-card tips-card ui-in" style="--d: 0.25s;">
            <h2>Tips for a helpful story</h2>
            <ul>
                <li>
                    <strong>Be honest</strong>
                    Real feelings help readers connect with you.
                </li>
                <li>
                    <strong>Be specific</strong>
                    Say what happened and what you chose to do.
                </li>
                <li>
                    <strong>Focus on the lesson</strong>
                    What would you do differently today?
                </li>
                <li>
                    <strong>Protect privacy</strong>
                    Do not write real names or private details of others.
                </li>
            </ul>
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