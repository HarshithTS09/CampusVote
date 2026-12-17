<?php
/**
 * CampusVote - View Election Details Page
 */

declare(strict_types=1);

require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/admin_helpers.php';
require_once __DIR__ . '/../../config/database.php';

requireRole('admin', '../..');

$electionId = filter_var($_GET['id'] ?? '', FILTER_VALIDATE_INT);
if ($electionId === false || $electionId <= 0) {
    redirect('index.php');
}

$election   = null;
$candidates = [];
$stats      = ['eligible' => 0, 'voted' => 0, 'votes' => 0];
$dbError    = null;

try {
    $pdo = getDatabaseConnection();

    $stmt = $pdo->prepare(
        'SELECT e.*, u.full_name AS creator_name
         FROM elections e
         JOIN users u ON e.created_by = u.id
         WHERE e.id = :id
         LIMIT 1'
    );
    $stmt->execute([':id' => $electionId]);
    $election = $stmt->fetch();

    if (!$election) {
        redirect('index.php');
    }

    $candStmt = $pdo->prepare(
        'SELECT c.*, u.usn AS student_usn
         FROM candidates c
         LEFT JOIN users u ON c.user_id = u.id
         WHERE c.election_id = :id
         ORDER BY c.created_at ASC'
    );
    $candStmt->execute([':id' => $electionId]);
    $candidates = $candStmt->fetchAll();

    $eligStmt = $pdo->prepare('SELECT COUNT(*) AS total, COALESCE(SUM(has_voted), 0) AS voted FROM voter_eligibility WHERE election_id = :id');
    $eligStmt->execute([':id' => $electionId]);
    $eligRow = $eligStmt->fetch();
    if ($eligRow) {
        $stats['eligible'] = (int) $eligRow['total'];
        $stats['voted']    = (int) $eligRow['voted'];
    }

    $voteStmt = $pdo->prepare('SELECT COUNT(*) FROM votes WHERE election_id = :id');
    $voteStmt->execute([':id' => $electionId]);
    $stats['votes'] = (int) $voteStmt->fetchColumn();
} catch (Throwable $e) {
    error_log('[CampusVote View Election Error] ' . $e->getMessage());
    $dbError = 'Unable to load election details right now.';
}

$isLocked  = $election ? isElectionLocked($election, $stats['votes']) : true;
$canDelete = $election && $stats['votes'] === 0 && !in_array($election['status'], ['active', 'published'], true);

$pageTitle    = ($election ? $election['title'] : 'Election Details') . ' – CampusVote';
$activePage   = 'dashboard';
$adminSection = 'elections';
$basePath     = '../..';

require_once __DIR__ . '/../../includes/header.php';
?>

<div class="admin-shell">
    <?php require_once __DIR__ . '/../../includes/admin_sidebar.php'; ?>

    <main class="admin-main">
        <div class="admin-page-header">
            <div>
                <h1 class="dashboard-title"><?= e($election['title'] ?? 'Election Details') ?></h1>
                <p class="dashboard-subtitle">
                    Created by <?= e($election['creator_name'] ?? 'Admin') ?> &middot;
                    <span class="status-badge <?= e(getStatusBadgeClass($election['status'] ?? 'draft')) ?>">
                        <?= e(ucfirst($election['status'] ?? 'draft')) ?>
                    </span>
                </p>
            </div>
            <div class="admin-header-actions">
                <a href="edit.php?id=<?= e((string) $electionId) ?>" class="btn btn-primary btn-sm">Edit Election</a>
                <a href="index.php" class="btn btn-outline btn-sm">All Elections</a>
            </div>
        </div>

        <?php if (isset($_GET['created']) && $_GET['created'] === '1'): ?>
            <div class="alert alert-success" role="status">Election created successfully.</div>
        <?php endif; ?>

        <?php if (isset($_GET['updated']) && $_GET['updated'] === '1'): ?>
            <div class="alert alert-success" role="status">Election updated successfully.</div>
        <?php endif; ?>

        <?php if ($dbError !== null): ?>
            <div class="alert alert-error" role="alert"><?= e($dbError) ?></div>
        <?php endif; ?>

        <div class="stats-grid-4">
            <article class="info-card">
                <div class="info-label">Candidates</div>
                <div class="stat-number"><?= e((string) count($candidates)) ?></div>
            </article>
            <article class="info-card">
                <div class="info-label">Eligible Voters</div>
                <div class="stat-number"><?= e((string) $stats['eligible']) ?></div>
            </article>
            <article class="info-card">
                <div class="info-label">Participation</div>
                <div class="stat-number"><?= e((string) $stats['voted']) ?></div>
            </article>
            <article class="info-card">
                <div class="info-label">Recorded Votes</div>
                <div class="stat-number stat-accent"><?= e((string) $stats['votes']) ?></div>
            </article>
        </div>

        <section class="panel-card">
            <div class="panel-header">
                <h2 class="panel-title">Configuration</h2>
                <?php if ($canDelete): ?>
                    <form action="index.php" method="post" class="inline-form">
                        <?= csrfField() ?>
                        <input type="hidden" name="action" value="delete">
                        <input type="hidden" name="election_id" value="<?= e((string) $electionId) ?>">
                        <button
                            type="submit"
                            class="btn btn-danger-outline btn-sm"
                            data-confirm="Delete this election? This action cannot be undone."
                        >
                            Delete Election
                        </button>
                    </form>
                <?php endif; ?>
            </div>

            <p class="card-text"><?= e($election['description'] ?: 'No description provided.') ?></p>
            <p class="form-hint" style="margin-top: 0.75rem;">
                <strong>Voting Window:</strong> <?= e($election['start_datetime']) ?> to <?= e($election['end_datetime']) ?>
            </p>
        </section>

        <section class="panel-card">
            <div class="panel-header">
                <h2 class="panel-title">Candidates (<?= e((string) count($candidates)) ?>)</h2>
                <div class="admin-header-actions">
                    <?php if (!$isLocked): ?>
                        <a href="../candidates/create.php?election_id=<?= e((string) $electionId) ?>" class="btn btn-primary btn-sm">+ Add Candidate</a>
                    <?php endif; ?>
                    <a href="../eligibility/index.php?election_id=<?= e((string) $electionId) ?>" class="btn btn-outline btn-sm">Manage Eligibility</a>
                </div>
            </div>

            <?php if (empty($candidates)): ?>
                <p class="empty-state">No candidates added to this election yet.</p>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Photo</th>
                                <th>Candidate Name</th>
                                <th>Linked USN</th>
                                <th>Manifesto</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($candidates as $candidate): ?>
                                <tr>
                                    <td>
                                        <?php if (!empty($candidate['photo'])): ?>
                                            <img src="../../<?= e($candidate['photo']) ?>" alt="" class="candidate-thumb">
                                        <?php else: ?>
                                            <span class="candidate-placeholder"><?= e(strtoupper(substr($candidate['candidate_name'], 0, 1))) ?></span>
                                        <?php endif; ?>
                                    </td>
                                    <td><strong><?= e($candidate['candidate_name']) ?></strong></td>
                                    <td><?= e($candidate['student_usn'] ?? 'External / Unlinked') ?></td>
                                    <td><?= e($candidate['manifesto'] ? mb_strimwidth($candidate['manifesto'], 0, 100, '...') : '—') ?></td>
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
