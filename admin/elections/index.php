<?php
/**
 * CampusVote - Admin Elections List & Delete Handler
 */

declare(strict_types=1);

require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/admin_helpers.php';
require_once __DIR__ . '/../../includes/audit_helpers.php';
require_once __DIR__ . '/../../config/database.php';

requireRole('admin', '../..');

$errors  = [];
$success = null;

if (isset($_GET['deleted']) && $_GET['deleted'] === '1') {
    $success = 'Election deleted successfully.';
}

// Handle POST election deletion
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete') {
    $submittedToken = $_POST['csrf_token'] ?? null;
    $electionId     = filter_var($_POST['election_id'] ?? '', FILTER_VALIDATE_INT);

    if (!verifyCsrfToken(is_string($submittedToken) ? $submittedToken : null)) {
        $errors[] = 'Invalid security token. Please refresh and try again.';
    } elseif ($electionId === false || $electionId <= 0) {
        $errors[] = 'Invalid election selected.';
    } else {
        try {
            $pdo = getDatabaseConnection();

            $stmt = $pdo->prepare('SELECT id, title, status FROM elections WHERE id = :id LIMIT 1');
            $stmt->execute([':id' => $electionId]);
            $election = $stmt->fetch();

            if (!$election) {
                $errors[] = 'Election not found.';
            } else {
                $voteStmt = $pdo->prepare('SELECT COUNT(*) FROM votes WHERE election_id = :id');
                $voteStmt->execute([':id' => $electionId]);
                $voteCount = (int) $voteStmt->fetchColumn();

                if ($voteCount > 0) {
                    $errors[] = 'Cannot delete an election that already has recorded votes.';
                } elseif (in_array($election['status'], ['active', 'published'], true)) {
                    $errors[] = 'Cannot delete an active or published election.';
                } else {
                    // Clean up any candidate photo files before cascading delete
                    $photoStmt = $pdo->prepare('SELECT photo FROM candidates WHERE election_id = :id AND photo IS NOT NULL');
                    $photoStmt->execute([':id' => $electionId]);
                    $photos = $photoStmt->fetchAll(PDO::FETCH_COLUMN);

                    $delStmt = $pdo->prepare('DELETE FROM elections WHERE id = :id');
                    $delStmt->execute([':id' => $electionId]);

                    foreach ($photos as $photoPath) {
                        deleteCandidatePhotoFile((string) $photoPath, dirname(__DIR__, 2));
                    }

                    $adminUser = currentUser();
                    recordAdminAuditLog(
                        $pdo,
                        (int) $adminUser['id'],
                        'election_deleted',
                        'election',
                        (int) $electionId,
                        'Deleted election: ' . (string) $election['title']
                    );

                    redirect('index.php?deleted=1');
                }
            }
        } catch (Throwable $e) {
            error_log('[CampusVote Election Delete Error] ' . $e->getMessage());
            $errors[] = 'Unable to delete the election right now.';
        }
    }
}

$search       = trim((string) ($_GET['q'] ?? ''));
$statusFilter = trim((string) ($_GET['status'] ?? ''));
if ($statusFilter !== '' && !in_array($statusFilter, ELECTION_STATUSES, true)) {
    $statusFilter = '';
}

$elections = [];

try {
    $pdo = getDatabaseConnection();

    $sql = 'SELECT e.id, e.title, e.start_datetime, e.end_datetime, e.status, e.created_at,
                   (SELECT COUNT(*) FROM candidates c WHERE c.election_id = e.id) AS candidate_count,
                   (SELECT COUNT(*) FROM voter_eligibility ve WHERE ve.election_id = e.id) AS eligible_count,
                   (SELECT COUNT(*) FROM votes v WHERE v.election_id = e.id) AS vote_count
            FROM elections e
            WHERE 1=1';
    $params = [];

    if ($search !== '') {
        $sql .= ' AND e.title LIKE :search';
        $params[':search'] = '%' . $search . '%';
    }

    if ($statusFilter !== '') {
        $sql .= ' AND e.status = :status';
        $params[':status'] = $statusFilter;
    }

    $sql .= ' ORDER BY e.created_at DESC';

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $elections = $stmt->fetchAll();
} catch (Throwable $e) {
    error_log('[CampusVote Elections List Error] ' . $e->getMessage());
    $errors[] = 'Unable to load elections right now.';
}

$pageTitle    = 'Manage Elections – CampusVote';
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
                <h1 class="dashboard-title">Elections</h1>
                <p class="dashboard-subtitle">Create, schedule, and manage campus elections.</p>
            </div>
            <a href="create.php" class="btn btn-primary btn-sm">+ Create Election</a>
        </div>

        <?php if ($success !== null): ?>
            <div class="alert alert-success" role="status"><?= e($success) ?></div>
        <?php endif; ?>

        <?php if (!empty($errors)): ?>
            <div class="alert alert-error" role="alert">
                <ul class="alert-list">
                    <?php foreach ($errors as $error): ?>
                        <li><?= e($error) ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <section class="panel-card">
            <form action="index.php" method="get" class="filter-bar">
                <div class="form-group">
                    <label for="q" class="form-label">Search Title</label>
                    <input type="text" id="q" name="q" class="form-control" value="<?= e($search) ?>" placeholder="Search elections...">
                </div>

                <div class="form-group">
                    <label for="status" class="form-label">Status</label>
                    <select id="status" name="status" class="form-control">
                        <option value="">All Statuses</option>
                        <?php foreach (ELECTION_STATUSES as $st): ?>
                            <option value="<?= e($st) ?>" <?= $statusFilter === $st ? 'selected' : '' ?>>
                                <?= e(ucfirst($st)) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="table-actions">
                    <button type="submit" class="btn btn-primary btn-sm">Filter</button>
                    <a href="index.php" class="btn btn-outline btn-sm">Reset</a>
                </div>
            </form>

            <?php if (empty($elections)): ?>
                <p class="empty-state">No elections found matching your criteria.</p>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Title</th>
                                <th>Voting Window</th>
                                <th>Status</th>
                                <th>Candidates</th>
                                <th>Eligible</th>
                                <th>Votes</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($elections as $election): ?>
                                <?php $canDelete = ((int) $election['vote_count'] === 0) && !in_array($election['status'], ['active', 'published'], true); ?>
                                <tr>
                                    <td><strong><?= e($election['title']) ?></strong></td>
                                    <td>
                                        <div><?= e($election['start_datetime']) ?></div>
                                        <div class="form-hint">to <?= e($election['end_datetime']) ?></div>
                                    </td>
                                    <td>
                                        <span class="status-badge <?= e(getStatusBadgeClass($election['status'])) ?>">
                                            <?= e(ucfirst($election['status'])) ?>
                                        </span>
                                    </td>
                                    <td><?= e((string) $election['candidate_count']) ?></td>
                                    <td><?= e((string) $election['eligible_count']) ?></td>
                                    <td><?= e((string) $election['vote_count']) ?></td>
                                    <td>
                                        <div class="table-actions">
                                            <a href="view.php?id=<?= e((string) $election['id']) ?>" class="btn btn-outline btn-sm">View</a>
                                            <a href="edit.php?id=<?= e((string) $election['id']) ?>" class="btn btn-outline btn-sm">Edit</a>
                                            <?php if ($canDelete): ?>
                                                <form action="index.php" method="post" class="inline-form">
                                                    <?= csrfField() ?>
                                                    <input type="hidden" name="action" value="delete">
                                                    <input type="hidden" name="election_id" value="<?= e((string) $election['id']) ?>">
                                                    <button
                                                        type="submit"
                                                        class="btn btn-danger-outline btn-sm"
                                                        data-confirm="Delete this election and its candidates? This cannot be undone."
                                                    >
                                                        Delete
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
