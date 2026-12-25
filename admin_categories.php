<?php
require_once __DIR__ . "/includes/session.php";
start_secure_session();

require_once __DIR__ . "/includes/database.php";
require_once __DIR__ . "/includes/csrf.php";
require_once __DIR__ . "/includes/admin_guard.php";
require_once __DIR__ . "/includes/audit.php";

$messages = [
    "added"   => "Category added.",
    "updated" => "Category updated.",
    "deleted" => "Category deleted.",
    "in_use"  => "This category still has stories, so it cannot be deleted. Move or delete those stories first.",
    "exists"  => "A category with this name already exists.",
    "invalid" => "Please enter a name (up to 100 characters). The description can have up to 255 characters.",
    "error"   => "Something went wrong. Please try again.",
];

// ---------- Add, edit or delete a category ----------
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $action = $_POST["action"] ?? "";
    $categoryId = filter_input(INPUT_POST, "category_id", FILTER_VALIDATE_INT);
    $name = trim($_POST["name"] ?? "");
    $description = trim($_POST["description"] ?? "");
    $result = "error";

    if (csrf_valid()) {
        try {
            if ($action === "add" || $action === "update") {
                if (
                    $name === "" || mb_strlen($name) > 100 ||
                    mb_strlen($description) > 255
                ) {
                    $result = "invalid";
                } elseif ($action === "add") {
                    $stmt = $conn->prepare(
                        "INSERT INTO categories (category_name, description) VALUES (?, ?)"
                    );
                    $stmt->bind_param("ss", $name, $description);
                    $stmt->execute();
                    $newCatId = (int) $conn->insert_id;
                    $stmt->close();
                    audit_log($conn, $adminId, "category_add", "category", $newCatId, $name);
                    $result = "added";
                } elseif ($categoryId && $categoryId > 0) {
                    $stmt = $conn->prepare("
                        UPDATE categories
                        SET category_name = ?, description = ?
                        WHERE category_id = ?
                    ");
                    $stmt->bind_param("ssi", $name, $description, $categoryId);
                    $stmt->execute();
                    $stmt->close();
                    audit_log($conn, $adminId, "category_update", "category", $categoryId, $name);
                    $result = "updated";
                }
            } elseif ($action === "delete" && $categoryId && $categoryId > 0) {
                // A category with stories cannot be deleted
                $stmt = $conn->prepare("SELECT COUNT(*) FROM regrets WHERE category_id = ?");
                $stmt->bind_param("i", $categoryId);
                $stmt->execute();
                $inUse = (int) $stmt->get_result()->fetch_row()[0];
                $stmt->close();

                if ($inUse > 0) {
                    $result = "in_use";
                } else {
                    $stmt = $conn->prepare("DELETE FROM categories WHERE category_id = ?");
                    $stmt->bind_param("i", $categoryId);
                    $stmt->execute();
                    $stmt->close();
                    audit_log($conn, $adminId, "category_delete", "category", $categoryId, "Deleted unused category");
                    $result = "deleted";
                }
            }
        } catch (mysqli_sql_exception $e) {
            // 1062 = the name already exists
            $result = $e->getCode() === 1062 ? "exists" : "error";
        }
    }

    $conn->close();
    header("Location: admin_categories.php?msg=" . $result);
    exit;
}

$msgKey = $_GET["msg"] ?? "";
$message = $messages[$msgKey] ?? "";
$messageIsError = in_array($msgKey, ["in_use", "exists", "invalid", "error"], true);

// ---------- Categories with the number of stories ----------
$categories = $conn->query("
    SELECT c.category_id, c.category_name, c.description,
           COUNT(r.regret_id) AS story_count
    FROM categories c
    LEFT JOIN regrets r ON r.category_id = c.category_id
    GROUP BY c.category_id, c.category_name, c.description
    ORDER BY c.category_name ASC
");
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Categories | Regret Exchange</title>
    <?php require __DIR__ . "/includes/social_meta.php"; ?>
    <link rel="stylesheet" href="css/style.css">

    <style>
        .cat-form {
            display: grid;
            grid-template-columns: minmax(150px, 1fr) minmax(200px, 2fr) auto;
            gap: 10px;
            align-items: center;
        }

        .cat-form input[type="text"] {
            width: 100%;
            padding: 10px 12px;
            border: 1px solid #cbd5e1;
            border-radius: 8px;
            box-sizing: border-box;
            font: inherit;
        }

        .add-card {
            margin-bottom: 24px;
            padding: 20px;
        }

        .add-card h2 {
            margin: 0 0 12px;
            font-size: 18px;
        }

        .cat-row {
            padding: 14px 0;
            border-bottom: 1px solid #eef2f7;
        }

        .cat-row:last-child {
            border-bottom: none;
        }

        .cat-row .cat-actions {
            display: flex;
            gap: 8px;
            align-items: center;
        }

        .cat-row form {
            margin: 0;
        }

        @media (max-width: 800px) {
            .cat-form {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>
<body>

<?php require __DIR__ . "/includes/page_bg.php"; ?>
<?php require __DIR__ . "/includes/navbar.php"; ?>

<div class="admin-shell">
    <?php require __DIR__ . "/includes/admin_sidebar.php"; ?>

    <main class="admin-content">

        <h1>Category Management</h1>
        <p class="admin-subtitle">Add, rename or remove the topics users can choose.</p>

        <?php if ($message !== ""): ?>
            <div class="admin-flash <?= $messageIsError ? "error" : "" ?>">
                <?= htmlspecialchars($message) ?>
            </div>
        <?php endif; ?>

        <section class="ui-card add-card">
            <h2>Add a category</h2>

            <form method="POST" class="cat-form">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="add">

                <input type="text" name="name" placeholder="Name (e.g. Health)" maxlength="100" required>
                <input type="text" name="description" placeholder="Short description" maxlength="255">
                <button type="submit" class="ui-btn primary small">Add</button>
            </form>
        </section>

        <section class="ui-card">
            <?php if ($categories && $categories->num_rows > 0): ?>
                <?php while ($category = $categories->fetch_assoc()): ?>
                    <?php $count = (int) $category["story_count"]; ?>
                    <div class="cat-row">

                        <form method="POST" class="cat-form">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="update">
                            <input
                                type="hidden"
                                name="category_id"
                                value="<?= (int) $category["category_id"] ?>"
                            >

                            <input
                                type="text"
                                name="name"
                                maxlength="100"
                                required
                                value="<?= htmlspecialchars($category["category_name"]) ?>"
                            >
                            <input
                                type="text"
                                name="description"
                                maxlength="255"
                                value="<?= htmlspecialchars($category["description"] ?? "") ?>"
                            >

                            <div class="cat-actions">
                                <span class="ui-tag grey">
                                    <?= $count ?> <?= $count === 1 ? "story" : "stories" ?>
                                </span>
                                <button type="submit" class="ui-btn outline small">Save</button>
                            </div>
                        </form>

                        <form
                            method="POST"
                            style="margin-top: 8px;"
                            onsubmit="return confirm('Delete this category?');"
                        >
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="delete">
                            <input
                                type="hidden"
                                name="category_id"
                                value="<?= (int) $category["category_id"] ?>"
                            >

                            <?php if ($count === 0): ?>
                                <button type="submit" class="ui-btn danger small">Delete</button>
                            <?php else: ?>
                                <small class="muted" style="color:#94a3b8;">
                                    In use, cannot delete
                                </small>
                            <?php endif; ?>
                        </form>

                    </div>
                <?php endwhile; ?>
            <?php else: ?>
                <div class="admin-empty">No categories yet.</div>
            <?php endif; ?>
        </section>

    </main>
</div>

<script src="js/ui.js"></script>
</body>
</html>
<?php
$conn->close();
?>