<?php
session_start();

require_once __DIR__ . "/includes/database.php";
require_once __DIR__ . "/includes/csrf.php";
require_once __DIR__ . "/includes/admin_guard.php";

// Which reports to show
$filter = $_GET["status"] ?? "all";
if (!in_array($filter, ["all", "pending", "reviewed", "resolved", "dismissed"], true)) {
    $filter = "all";
}

$messages = [
    "reviewed"  => "Report marked as reviewed.",
    "resolved"  => "Report marked as resolved.",
    "dismissed" => "Report dismissed.",
    "error"     => "Could not change this report. Please try again.",
];

// ---------- Change the status of a report ----------
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $reportId = filter_input(INPUT_POST, "report_id", FILTER_VALIDATE_INT);
    $newStatus = $_POST["status"] ?? "";
    $result = "error";

    if (
        csrf_valid() &&
        $reportId && $reportId > 0 &&
        in_array($newStatus, ["reviewed", "resolved", "dismissed"], true)
    ) {
        $stmt = $conn->prepare("UPDATE reports SET status = ? WHERE report_id = ?");
        $stmt->bind_param("si", $newStatus, $reportId);

        if ($stmt->execute()) {
            $result = $newStatus;
        }

        $stmt->close();
    }

    $conn->close();
    header(
        "Location: admin_reports.php?status=" . urlencode($filter)
        . "&msg=" . $result
    );
    exit;
}

$message = $messages[$_GET["msg"] ?? ""] ?? "";
$messageIsError = ($_GET["msg"] ?? "") === "error";

// Numbers for the tabs
$tabCounts = ["all" => 0, "pending" => 0, "reviewed" => 0, "resolved" => 0, "dismissed" => 0];
$result = $conn->query("SELECT status, COUNT(*) AS total FROM reports GROUP BY status");

while ($result && $row = $result->fetch_assoc()) {
    if (isset($tabCounts[$row["status"]])) {
        $tabCounts[$row["status"]] = (int) $row["total"];
    }

    $tabCounts["all"] += (int) $row["total"];
}

// ---------- Get reports ----------
$sql = "SELECT
            rp.report_id,
            rp.reason,
            rp.status,
            rp.created_at,
            u.name AS reporter_name,
            r.regret_id,
            r.title AS story_title
        FROM reports rp
        JOIN users u ON rp.user_id = u.user_id
        JOIN regrets r ON rp.regret_id = r.regret_id";

if ($filter !== "all") {
    $sql .= " WHERE rp.status = ?";
}

$sql .= " ORDER BY (rp.status = 'pending') DESC, rp.created_at DESC LIMIT 200";

$stmt = $conn->prepare($sql);

if ($filter !== "all") {
    $stmt->bind_param("s", $filter);
}

$stmt->execute();
$reports = $stmt->get_result();

$statusColors = [
    "pending"   => "amber",
    "reviewed"  => "",
    "resolved"  => "green",
    "dismissed" => "grey",
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Reports | Regret Exchange</title>
    <link rel="stylesheet" href="css/style.css">
</head>
<body>

<?php require __DIR__ . "/includes/page_bg.php"; ?>
<?php require __DIR__ . "/includes/navbar.php"; ?>

<div class="admin-shell">
    <?php require __DIR__ . "/includes/admin_sidebar.php"; ?>

    <main class="admin-content">

        <h1>Reported Stories</h1>
        <p class="admin-subtitle">Review stories that users have reported.</p>

        <?php if ($message !== ""): ?>
            <div class="admin-flash <?= $messageIsError ? "error" : "" ?>">
                <?= htmlspecialchars($message) ?>
            </div>
        <?php endif; ?>

        <div class="admin-toolbar">
            <nav class="admin-tabs">
                <?php foreach ($tabCounts as $key => $count): ?>
                    <a
                        href="admin_reports.php?status=<?= $key ?>"
                        class="<?= $filter === $key ? "active" : "" ?>"
                    ><?= ucfirst($key) ?> (<?= $count ?>)</a>
                <?php endforeach; ?>
            </nav>
        </div>

        <?php if ($reports->num_rows > 0): ?>

            <div class="admin-table-wrap">
                <table class="admin-table">
                    <thead>
                        <tr>
                            <th>Story</th>
                            <th>Reported by</th>
                            <th>Reason</th>
                            <th>Status</th>
                            <th>Date</th>
                            <th>Decision</th>
                        </tr>
                    </thead>
                    <tbody>

                    <?php while ($report = $reports->fetch_assoc()): ?>
                        <tr>
                            <td>
                                <a href="regret.php?id=<?= (int) $report["regret_id"] ?>">
                                    <?= htmlspecialchars($report["story_title"]) ?>
                                </a>
                            </td>
                            <td><?= htmlspecialchars($report["reporter_name"]) ?></td>
                            <td class="reason">
                                <?= nl2br(htmlspecialchars($report["reason"])) ?>
                            </td>
                            <td>
                                <span class="ui-tag <?= $statusColors[$report["status"]] ?? "grey" ?>">
                                    <?= htmlspecialchars(ucfirst($report["status"])) ?>
                                </span>
                            </td>
                            <td>
                                <?= htmlspecialchars(date(
                                    "d M Y",
                                    strtotime($report["created_at"])
                                )) ?>
                            </td>
                            <td>
                                <div class="row-actions">
                                    <?php foreach (["reviewed" => "Reviewed", "resolved" => "Resolved", "dismissed" => "Dismiss"] as $value => $label): ?>
                                        <?php if ($report["status"] !== $value): ?>
                                            <form method="POST">
                                                <?= csrf_field() ?>
                                                <input
                                                    type="hidden"
                                                    name="report_id"
                                                    value="<?= (int) $report["report_id"] ?>"
                                                >
                                                <input type="hidden" name="status" value="<?= $value ?>">
                                                <button
                                                    type="submit"
                                                    class="ui-btn small <?= $value === "dismissed" ? "outline" : "primary" ?>"
                                                ><?= $label ?></button>
                                            </form>
                                        <?php endif; ?>
                                    <?php endforeach; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endwhile; ?>

                    </tbody>
                </table>
            </div>

        <?php else: ?>

            <div class="admin-empty">No reports found.</div>

        <?php endif; ?>

    </main>
</div>

<script src="js/ui.js"></script>
</body>
</html>
<?php
$stmt->close();
$conn->close();
?>