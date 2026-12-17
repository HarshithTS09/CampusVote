<?php
/**
 * CampusVote - Read-Only Admin Audit Logs
 *
 * Protected route accessible only to administrators (role = 'admin').
 * Audit records are immutable and cannot be edited or deleted.
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../config/database.php';

requireRole('admin', '..');

$actionFilter = trim((string) ($_GET['action'] ?? ''));
$logs         = [];
$actions      = [];
$dbError      = null;

try {
    $pdo = getDatabaseConnection();

    $actions = $pdo->query('SELECT DISTINCT action FROM audit_logs ORDER BY action ASC')->fetchAll(PDO::FETCH_COLUMN);

    $sql = 'SELECT a.id, a.admin_user_id, a.action, a.entity_type, a.entity_id, a.details, a.ip_address, a.created_at,
                   u.full_name AS admin_name, u.email AS admin_email
            FROM audit_logs a
            LEFT JOIN users u ON a.admin_user_id = u.id
            WHERE 1=1';
    $params = [];

    if ($actionFilter !== '') {
        $sql .= ' AND a.action = :action';
        $params[':action'] = $actionFilter;
    }

    $sql .= ' ORDER BY a.created_at DESC, a.id DESC LIMIT 100';

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $logs = $stmt->fetchAll();
} catch (Throwable $e) {
    error_log('[CampusVote Audit Logs View Error] ' . $e->getMessage());
    $dbError = 'Unable to load audit logs right now. Ensure the audit_logs migration has been imported.';
}

$pageTitle    = 'Audit Logs – CampusVote';
$activePage   = 'dashboard';
$adminSection = 'audit_logs';
$basePath     = '..';

require_once __DIR__ . '/../includes/header.php';
?>

<div class="admin-shell">
    <?php require_once __DIR__ . '/../includes/admin_sidebar.php'; ?>

    <main class="admin-main">
        <div class="admin-page-header">
            <div>
                <h1 class="dashboard-title">Audit Logs</h1>
                <p class="dashboard-subtitle">Immutable record of administrative and authentication events.</p>
            </div>
        </div>

        <?php if ($dbError !== null): ?>
            <div class="alert alert-error" role="alert"><?= e($dbError) ?></div>
        <?php endif; ?>

        <section class="panel-card">
            <form action="audit_logs.php" method="get" class="filter-bar">
                <div class="form-group">
                    <label for="action" class="form-label">Filter by Action</label>
                    <select id="action" name="action" class="form-control">
                        <option value="">All Actions</option>
                        <?php foreach ($actions as $act): ?>
                            <option value="<?= e((string) $act) ?>" <?= $actionFilter === (string) $act ? 'selected' : '' ?>>
                                <?= e((string) $act) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="table-actions">
                    <button type="submit" class="btn btn-primary btn-sm">Filter</button>
                    <a href="audit_logs.php" class="btn btn-outline btn-sm">Reset</a>
                </div>
            </form>

            <?php if (empty($logs)): ?>
                <p class="empty-state">No audit log entries found.</p>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Timestamp</th>
                                <th>Admin</th>
                                <th>Action</th>
                                <th>Entity</th>
                                <th>Details</th>
                                <th>IP Address</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($logs as $log): ?>
                                <tr>
                                    <td><?= e((string) $log['created_at']) ?></td>
                                    <td>
                                        <?php if ($log['admin_name'] !== null): ?>
                                            <strong><?= e((string) $log['admin_name']) ?></strong>
                                            <div class="form-hint">ID: <?= e((string) $log['admin_user_id']) ?></div>
                                        <?php else: ?>
                                            <span class="form-hint">Unauthenticated / System</span>
                                        <?php endif; ?>
                                    </td>
                                    <td><span class="status-badge badge-slate"><?= e((string) $log['action']) ?></span></td>
                                    <td>
                                        <?= e((string) $log['entity_type']) ?>
                                        <?= $log['entity_id'] !== null ? '#' . e((string) $log['entity_id']) : '' ?>
                                    </td>
                                    <td><?= e($log['details'] ?? '—') ?></td>
                                    <td><?= e($log['ip_address'] ?? '—') ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </section>
    </main>
</div>

<?php
require_once __DIR__ . '/../includes/footer.php';
?>
