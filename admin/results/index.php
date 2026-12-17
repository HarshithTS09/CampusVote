<?php
/**
 * CampusVote - Admin Results Overview
 *
 * Displays aggregate turnout and publication status for all elections.
 * Administrators can view live results for active elections and publish
 * ended, completed elections.
 */

declare(strict_types=1);

require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/admin_helpers.php';
require_once __DIR__ . '/../../config/database.php';

requireRole('admin', '../..');

$elections = [];
$dbError   = null;

try {
    $pdo = getDatabaseConnection();
    $elections = $pdo->query(
        'SELECT e.id, e.title, e.start_datetime, e.end_datetime, e.status, NOW() AS db_now,
                (SELECT COUNT(*) FROM voter_eligibility ve WHERE ve.election_id = e.id) AS total_eligible,
                (SELECT COUNT(*) FROM votes v WHERE v.election_id = e.id) AS total_votes
         FROM elections e
         ORDER BY
             CASE e.status
                 WHEN \'active\' THEN 1
                 WHEN \'completed\' THEN 2
                 WHEN \'published\' THEN 3
                 WHEN \'scheduled\' THEN 4
                 ELSE 5
             END,
             e.created_at DESC'
    )->fetchAll();
} catch (Throwable $e) {
    error_log('[CampusVote Admin Results Overview Error] ' . $e->getMessage());
    $dbError = 'Unable to load election results overview right now.';
}

$pageTitle    = 'Results Overview – CampusVote';
$activePage   = 'dashboard';
$adminSection = 'results';
$basePath     = '../..';

require_once __DIR__ . '/../../includes/header.php';
?>

<div class="admin-shell">
    <?php require_once __DIR__ . '/../../includes/admin_sidebar.php'; ?>

    <main class="admin-main">
        <div class="admin-page-header">
            <div>
                <h1 class="dashboard-title">Election Results &amp; Analytics</h1>
                <p class="dashboard-subtitle">Monitor live turnout and publish final results once elections end.</p>
            </div>
        </div>

        <?php if ($dbError !== null): ?>
            <div class="alert alert-error" role="alert"><?= e($dbError) ?></div>
        <?php endif; ?>

        <section class="panel-card">
            <?php if (empty($elections)): ?>
                <p class="empty-state">No elections found.</p>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Election</th>
                                <th>Status</th>
                                <th>Eligible</th>
                                <th>Votes Cast</th>
                                <th>Pending</th>
                                <th>Turnout</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($elections as $el): ?>
                                <?php
                                $eligible = (int) $el['total_eligible'];
                                $votes    = (int) $el['total_votes'];
                                $pending  = max(0, $eligible - $votes);
                                $turnout  = $eligible > 0 ? round(($votes / $eligible) * 100, 2) : 0.0;
                                $canPublish = $el['status'] === 'completed' && (string) $el['db_now'] > (string) $el['end_datetime'];
                                ?>
                                <tr>
                                    <td>
                                        <strong><?= e($el['title']) ?></strong>
                                        <div class="form-hint">Ends: <?= e($el['end_datetime']) ?></div>
                                    </td>
                                    <td>
                                        <span class="status-badge <?= e(getStatusBadgeClass($el['status'])) ?>">
                                            <?= e(ucfirst($el['status'])) ?>
                                        </span>
                                    </td>
                                    <td><?= e((string) $eligible) ?></td>
                                    <td><?= e((string) $votes) ?></td>
                                    <td><?= e((string) $pending) ?></td>
                                    <td><?= e(number_format($turnout, 2)) ?>%</td>
                                    <td>
                                        <div class="table-actions">
                                            <a href="view.php?id=<?= e((string) $el['id']) ?>" class="btn btn-primary btn-sm">
                                                <?= $el['status'] === 'active' ? 'Live Analytics' : 'View Analytics' ?>
                                            </a>
                                            <?php if ($canPublish): ?>
                                                <form action="publish.php" method="post" class="inline-form">
                                                    <?= csrfField() ?>
                                                    <input type="hidden" name="election_id" value="<?= e((string) $el['id']) ?>">
                                                    <button
                                                        type="submit"
                                                        class="btn btn-outline btn-sm"
                                                        data-confirm="Publish official results for this election? Students will immediately be able to view the tallies."
                                                    >
                                                        Publish
                                                    </button>
                                                </form>
                                            <?php endif; ?>
                                        </div>
                                    </td>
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
require_once __DIR__ . '/../../includes/footer.php';
?>
