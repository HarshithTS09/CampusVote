<?php
/**
 * CampusVote - Admin Audit Logging Helpers
 *
 * Records non-sensitive administrative actions in `audit_logs`.
 * Failures in audit logging are logged server-side and never interrupt
 * or cause repetition of already-completed operations.
 */

declare(strict_types=1);

/**
 * Inserts an immutable admin audit log entry.
 *
 * Never pass passwords, password hashes, session IDs, CSRF tokens,
 * anonymous ballot references, or candidate vote choices in $details.
 */
function recordAdminAuditLog(
    PDO $pdo,
    ?int $adminUserId,
    string $action,
    string $entityType,
    ?int $entityId = null,
    ?string $details = null,
    ?string $ipAddress = null
): bool {
    $action     = trim($action);
    $entityType = trim($entityType);

    if ($action === '' || mb_strlen($action) > 80 || $entityType === '' || mb_strlen($entityType) > 50) {
        error_log('[CampusVote Audit Log Validation Error] Invalid action or entity_type.');
        return false;
    }

    if ($adminUserId !== null && $adminUserId <= 0) {
        $adminUserId = null;
    }

    if ($entityId !== null && $entityId <= 0) {
        $entityId = null;
    }

    if ($ipAddress === null) {
        if (function_exists('getClientIpAddress')) {
            $ipAddress = getClientIpAddress();
        } else {
            $rawIp = $_SERVER['REMOTE_ADDR'] ?? null;
            $ipAddress = is_string($rawIp) && filter_var($rawIp, FILTER_VALIDATE_IP) !== false ? $rawIp : null;
        }
    } elseif (filter_var($ipAddress, FILTER_VALIDATE_IP) === false) {
        $ipAddress = null;
    }

    $cleanDetails = null;
    if ($details !== null) {
        $trimmed = trim($details);
        if ($trimmed !== '') {
            $cleanDetails = mb_strimwidth($trimmed, 0, 255, '...');
        }
    }

    try {
        $stmt = $pdo->prepare(
            'INSERT INTO audit_logs (admin_user_id, action, entity_type, entity_id, details, ip_address)
             VALUES (:admin_user_id, :action, :entity_type, :entity_id, :details, :ip_address)'
        );

        $stmt->execute([
            ':admin_user_id' => $adminUserId,
            ':action'        => $action,
            ':entity_type'   => $entityType,
            ':entity_id'     => $entityId,
            ':details'       => $cleanDetails,
            ':ip_address'    => $ipAddress,
        ]);

        return true;
    } catch (Throwable $e) {
        error_log('[CampusVote Audit Log Error] ' . $e->getMessage());
        return false;
    }
}
