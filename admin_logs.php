<?php
require_once __DIR__ . "/includes/session.php";
start_secure_session();

require_once __DIR__ . "/includes/database.php";
require_once __DIR__ . "/includes/admin_guard.php";
require_once __DIR__ . "/includes/helpers.php";

$perPage = 30;
$pageNum = max(1, (int) (filter_input(INPUT_GET, "page", FILTER_VALIDATE_INT) ?: 1));
$totalRows = 0;
$totalPages = 1;
$logs = null;
$unavailable = false;

try {
    $totalRows = (int) $conn->query("SELECT COUNT(*) FROM admin_logs")->fetch_row()[0];
    $totalPages = max(1, (int) ceil($totalRows / $perPage));
    $pageNum = min($pageNum, $totalPages);
    $offset = ($pageNum - 1) * $perPage;

    $stmt = $conn->prepare("
        SELECT l.log_id, l.action, l.target_type, l.target_id, l.details, l.ip_address, l.created_at,
               u.name AS admin_name
        FROM admin_logs l
        LEFT JOIN users u ON u.user_id = l.admin_id
        ORDER BY l.created_at DESC, l.log_id DESC
        LIMIT ? OFFSET ?
    ");
    $stmt->bind_param("ii", $perPage, $offset);
    $stmt->execute();
    $logs = $stmt->get_result();
} catch (Throwable $e) {
    $unavailable = true;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Activity Log | Regret Exchange</title>
    <?php require __DIR__ . "/includes/social_meta.php"; ?>
    <link rel="stylesheet" href="css/style.css">
</head>
<body>

<?php require __DIR__ . "/includes/page_bg.php"; ?>
<?php require __DIR__ . "/includes/navbar.php"; ?>

<div class="admin-shell">
    <?php require __DIR__ . "/includes/admin_sidebar.php"; ?>

    <main class="admin-content">
        <h1>Activity Log</h1>
        <p class="admin-subtitle">History of moderation, role, and management actions performed by admins.</p>

        <?php if ($unavailable): ?>
            <div class="admin-empty">The <strong>admin_logs</strong> table has not been created yet. Import <strong>database_schema.sql</strong> in phpMyAdmin.</div>
        <?php elseif ($logs && $logs->num_rows > 0): ?>
            <div class="admin-table-wrap">
                <table class="admin-table">
                    <thead>
                        <tr>
                            <th>When</th>
                            <th>Admin</th>
                            <th>Action</th>
                            <th>Target</th>
                            <th>Details</th>
                            <th>IP</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php while ($log = $logs->fetch_assoc()): ?>
                        <tr>
                            <td style="white-space:nowrap;"><?= htmlspecialchars(date("d M Y, h:i A", strtotime($log["created_at"]))) ?></td>
                            <td><?= htmlspecialchars($log["admin_name"] ?? "Deleted admin") ?></td>
                            <td><span class="ui-tag"><?= htmlspecialchars($log["action"]) ?></span></td>
                            <td>
                                <?= htmlspecialchars($log["target_type"]) ?>
                                <?php if ($log["target_id"] !== null): ?>
                                    #<?= (int) $log["target_id"] ?>
                                <?php endif; ?>
                            </td>
                            <td class="reason"><?= htmlspecialchars($log["details"]) ?></td>
                            <td><?= htmlspecialchars($log["ip_address"]) ?></td>
                        </tr>
                    <?php endwhile; ?>
                    </tbody>
                </table>
            </div>

            <?php if ($totalPages > 1): ?>
                <nav class="admin-tabs" style="justify-content:center;margin-top:20px;" aria-label="Pagination">
                    <?php if ($pageNum > 1): ?>
                        <a href="<?= htmlspecialchars(page_url("admin_logs.php", [], $pageNum - 1)) ?>">&larr; Prev</a>
                    <?php endif; ?>
                    <?php for ($p = max(1, $pageNum - 2); $p <= min($totalPages, $pageNum + 2); $p++): ?>
                        <a class="<?= $p === $pageNum ? "active" : "" ?>" href="<?= htmlspecialchars(page_url("admin_logs.php", [], $p)) ?>"><?= $p ?></a>
                    <?php endfor; ?>
                    <?php if ($pageNum < $totalPages): ?>
                        <a href="<?= htmlspecialchars(page_url("admin_logs.php", [], $pageNum + 1)) ?>">Next &rarr;</a>
                    <?php endif; ?>
                </nav>
            <?php endif; ?>
        <?php else: ?>
            <div class="admin-empty">No admin activity recorded yet.</div>
        <?php endif; ?>
    </main>
</div>

<script src="js/ui.js"></script>
</body>
</html>
<?php
if (isset($stmt)) { $stmt->close(); }
$conn->close();
?>
