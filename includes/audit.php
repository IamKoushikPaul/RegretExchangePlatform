<?php
// Lightweight admin audit logging helper.
// Logs fail silently if the admin_logs table has not been imported yet.

require_once __DIR__ . "/helpers.php";

function audit_log(
    mysqli $conn,
    int $adminId,
    string $action,
    string $targetType = "",
    ?int $targetId = null,
    string $details = ""
): void {
    try {
        $action     = mb_substr($action, 0, 80);
        $targetType = mb_substr($targetType, 0, 40);
        $details    = mb_substr($details, 0, 255);
        $ip         = client_ip();

        $stmt = $conn->prepare("
            INSERT INTO admin_logs (admin_id, action, target_type, target_id, details, ip_address)
            VALUES (?, ?, ?, ?, ?, ?)
        ");
        $stmt->bind_param("ississ", $adminId, $action, $targetType, $targetId, $details, $ip);
        $stmt->execute();
        $stmt->close();
    } catch (Throwable $e) {
        error_log("Audit log error: " . $e->getMessage());
    }
}
