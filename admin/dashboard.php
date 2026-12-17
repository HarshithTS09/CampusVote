<?php
/**
 * CampusVote - Administrator Dashboard
 *
 * Displays real-time database statistics, recent elections,
 * recent student registrations, and quick administrative actions.
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/admin_helpers.php';
require_once __DIR__ . '/../config/database.php';

requireRole('admin', '..');

$sessionUser = currentUser();
$stats = [
    'students'         => 0,
    'elections'        => 0,
    'candidates'       => 0,
    'active_elections' => 0,
];
$recentElections = [];
$recentStudents  = [];
$dbError         = null;

try {
    $pdo = getDatabaseConnection();

    $stats['students']         = (int) $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'student'")->fetchColumn();
    $stats['elections']        = (int) $pdo->query('SELECT COUNT(*) FROM elections')->fetchColumn();
    $stats['candidates']       = (int) $pdo->query('SELECT COUNT(*) FROM candidates')->fetchColumn();
    $stats['active_elections'] = (int) $pdo->query("SELECT COUNT(*) FROM elections WHERE status = 'active'")->fetchColumn();

    $recentElections = $pdo->query(
        'SELECT e.id, e.title, e.status, e.start_datetime, e.end_datetime,
                (SELECT COUNT(*) FROM candidates c WHERE c.election_id = e.id) AS candidate_count
         FROM elections e
         ORDER BY e.created_at DESC
         LIMIT 5'
    )->fetchAll();

    $recentStudents = $pdo->query(
        "SELECT u.full_name, u.usn, u.email, u.created_at, d.department_code
         FROM users u
         LEFT JOIN departments d ON u.department_id = d.id
         WHERE u.role = 'student'
         ORDER BY u.created_at DESC
         LIMIT 5"
    )->fetchAll();
} catch (Throwable $e) {
    error_log('[CampusVote Admin Dashboard Error] ' . $e->getMessage());
    $dbError = 'Unable to load dashboard statistics right now.';
}

$pageTitle    = 'Admin Dashboard – CampusVote';
$activePage   = 'dashboard';
$adminSection = 'dashboard';
$basePath     = '..';

require_once __DIR__ . '/../includes/header.php';
?>

<div class="admin-shell">
    <?php require_once __DIR__ . '/../includes/admin_sidebar.php'; ?>

    <main class="admin-main">
        <div class="admin-page-header">
            <div>
                <h1 class="dashboard-title">Welcome, <?= e($sessionUser['full_name']) ?></h1>
                <p class="dashboard-subtitle">CampusVote Administration Overview</p>
            </div>
            <div class="admin-header-actions">
                <a href="elections/create.php" class="btn btn-primary btn-sm">+ Create Election</a>
                <a href="candidates/create.php" class="btn btn-outline btn-sm">+ Add Candidate</a>
            </div>
        </div>

        <?php if ($dbError !== null): ?>
            <div class="alert alert-error" role="alert"><?= e($dbError) ?></div>
        <?php endif; ?>

        <div class="stats-grid-4">
            <article class="info-card">
                <div class="info-label">Registered Students</div>
                <div class="stat-number"><?= e((string) $stats['students']) ?></div>
            </article>

            <article class="info-card">
                <div class="info-label">Total Elections</div>
                <div class="stat-number"><?= e((string) $stats['elections']) ?></div>
            </article>

            <article class="info-card">
                <div class="info-label">Total Candidates</div>
                <div class="stat-number"><?= e((string) $stats['candidates']) ?></div>
            </article>

            <article class="info-card">
                <div class="info-label">Active Elections</div>
                <div class="stat-number stat-accent"><?= e((string) $stats['active_elections']) ?></div>
            </article>
        </div>

        <div class="admin-two-col">
            <section class="panel-card">
                <div class="panel-header">
                    <h2 class="panel-title">Recent Elections</h2>
                    <a href="elections/index.php" class="auth-link">View all</a>
                </div>

                <?php if (empty($recentElections)): ?>
                    <p class="empty-state">No elections created yet. <a href="elections/create.php" class="auth-link">Create your first election</a>.</p>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="data-table">
                            <thead>
                                <tr>
                                    <th>Title</th>
                                    <th>Status</th>
                                    <th>Candidates</th>
                                    <th>Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($recentElections as $election): ?>
                                    <tr>
                                        <td><?= e($election['title']) ?></td>
                                        <td>
                                            <span class="status-badge <?= e(getStatusBadgeClass($election['status'])) ?>">
                                                <?= e(ucfirst($election['status'])) ?>
                                            </span>
                                        </td>
                                        <td><?= e((string) $election['candidate_count']) ?></td>
                                        <td>
                                            <a href="elections/view.php?id=<?= e((string) $election['id']) ?>" class="auth-link">View</a>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </section>

            <section class="panel-card">
                <div class="panel-header">
                    <h2 class="panel-title">Recent Student Registrations</h2>
                    <a href="eligibility/index.php" class="auth-link">Assign eligibility</a>
                </div>

                <?php if (empty($recentStudents)): ?>
                    <p class="empty-state">No students registered yet.</p>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="data-table">
                            <thead>
                                <tr>
                                    <th>Name</th>
                                    <th>USN</th>
                                    <th>Dept</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($recentStudents as $student): ?>
                                    <tr>
                                        <td><?= e($student['full_name']) ?></td>
                                        <td><?= e($student['usn'] ?? '—') ?></td>
                                        <td><?= e($student['department_code'] ?? '—') ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </section>
        </div>

        <section class="panel-card">
            <div class="panel-header">
                <h2 class="panel-title">Quick Actions</h2>
            </div>
            <div class="quick-actions-row">
                <a href="elections/create.php" class="btn btn-primary btn-sm">Create New Election</a>
                <a href="elections/index.php" class="btn btn-outline btn-sm">Manage Elections</a>
                <a href="candidates/create.php" class="btn btn-outline btn-sm">Add Candidate</a>
                <a href="eligibility/index.php" class="btn btn-outline btn-sm">Assign Voter Eligibility</a>
            </div>
        </section>
    </main>
</div>

<?php
require_once __DIR__ . '/../includes/footer.php';
?>
