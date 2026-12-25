<?php
// Dark side menu shared by all admin pages.
// Needs $conn (database) to be ready before it is included.

$adminPageName = basename($_SERVER["SCRIPT_NAME"] ?? "");
$adminName = $_SESSION["user_name"] ?? "Admin";
$adminInitial = mb_strtoupper(mb_substr($adminName, 0, 1)) ?: "A";

// Reports that still wait for a decision (shown as a red badge)
$pendingReports = 0;

try {
    $pendingResult = $conn->query(
        "SELECT COUNT(*) FROM reports WHERE status = 'pending'"
    );
    $pendingReports = (int) $pendingResult->fetch_row()[0];
} catch (Throwable $e) {
    $pendingReports = 0;
}

require_once __DIR__ . "/csrf.php";

$adminLinks = [
    ["admin_statistics.php",    "Overview"],
    ["admin_stories.php",       "Stories"],
    ["admin_comments.php",      "Comments"],
    ["admin_feed.php",          "Feed"],
    ["admin_users.php",         "Users"],
    ["admin_reports.php",       "Reports"],
    ["admin_categories.php",    "Categories"],
    ["admin_announcements.php", "Announcements"],
    ["admin_logs.php",          "Activity Log"],
];
?>
<link
    rel="stylesheet"
    href="css/admin.css?v=<?= @filemtime(__DIR__ . "/../css/admin.css") ?: 1 ?>"
>
<link
    rel="stylesheet"
    href="css/theme.css?v=<?= @filemtime(__DIR__ . "/../css/theme.css") ?: 1 ?>"
>

<aside class="admin-sidebar">

    <div class="admin-brand">
        Admin Panel
    </div>

    <div class="admin-who">
        <span class="admin-who-avatar"><?= htmlspecialchars($adminInitial) ?></span>
        <span>
            <strong><?= htmlspecialchars($adminName) ?></strong>
            <small>Administrator</small>
        </span>
    </div>

    <nav class="admin-menu" aria-label="Admin menu">
        <?php foreach ($adminLinks as [$file, $label]): ?>
            <a
                href="<?= $file ?>"
                class="<?= $adminPageName === $file ? "active" : "" ?>"
            >
                <span class="menu-label"><?= htmlspecialchars($label) ?></span>

                <?php if ($file === "admin_reports.php" && $pendingReports > 0): ?>
                    <span class="menu-badge"><?= $pendingReports ?></span>
                <?php endif; ?>
            </a>
        <?php endforeach; ?>
    </nav>

    <div class="admin-menu admin-menu-bottom">
        <a href="dashboard.php"><span class="menu-label">Back to site</span></a>
        <form method="POST" action="logout.php" style="margin:0;">
            <?= csrf_field() ?>
            <button type="submit" style="width:100%;text-align:left;background:none;border:none;padding:11px 14px;border-radius:12px;color:#fecdd3;font:inherit;font-size:15px;font-weight:600;cursor:pointer;">
                <span class="menu-label">Logout</span>
            </button>
        </form>
    </div>

</aside>