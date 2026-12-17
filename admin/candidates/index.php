<?php
/**
 * CampusVote - Admin Candidates List
 */

declare(strict_types=1);

require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/admin_helpers.php';
require_once __DIR__ . '/../../config/database.php';

requireRole('admin', '../..');

$electionFilter = filter_var($_GET['election_id'] ?? '', FILTER_VALIDATE_INT);
$search         = trim((string) ($_GET['q'] ?? ''));

$elections  = [];
$candidates = [];
$errors     = [];
$success    = null;

if (isset($_GET['created']) && $_GET['created'] === '1') {
    $success = 'Candidate added successfully.';
} elseif (isset($_GET['updated']) && $_GET['updated'] === '1') {
    $success = 'Candidate updated successfully.';
} elseif (isset($_GET['deleted']) && $_GET['deleted'] === '1') {
    $success = 'Candidate removed successfully.';
} elseif (isset($_GET['error'])) {
    $errors[] = match ($_GET['error']) {
        'locked' => 'Candidates cannot be modified or removed after voting starts.',
        'votes'  => 'Cannot remove a candidate who already has recorded votes.',
        'csrf'   => 'Invalid security token. Please try again.',
        default  => 'Unable to complete the requested action.',
    };
}

try {
    $pdo = getDatabaseConnection();
    $elections = $pdo->query('SELECT id, title, status FROM elections ORDER BY created_at DESC')->fetchAll();

    $sql = 'SELECT c.id, c.election_id, c.user_id, c.candidate_name, c.manifesto, c.photo, c.created_at,
                   e.title AS election_title, e.status AS election_status,
                   u.usn AS student_usn, u.full_name AS student_name,
                   (SELECT COUNT(*) FROM votes v WHERE v.election_id = e.id) AS election_vote_count
            FROM candidates c
            JOIN elections e ON c.election_id = e.id
            LEFT JOIN users u ON c.user_id = u.id
            WHERE 1=1';
    $params = [];

    if ($electionFilter !== false && $electionFilter > 0) {
        $sql .= ' AND c.election_id = :election_id';
        $params[':election_id'] = $electionFilter;
    }

    if ($search !== '') {
        $sql .= ' AND c.candidate_name LIKE :search';
        $params[':search'] = '%' . $search . '%';
    }

    $sql .= ' ORDER BY e.created_at DESC, c.created_at ASC';

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $candidates = $stmt->fetchAll();
} catch (Throwable $e) {
    error_log('[CampusVote Candidates List Error] ' . $e->getMessage());
    $errors[] = 'Unable to load candidates right now.';
}

$pageTitle    = 'Manage Candidates – CampusVote';
$activePage   = 'dashboard';
$adminSection = 'candidates';
$basePath     = '../..';

require_once __DIR__ . '/../../includes/header.php';
?>

<div class="admin-shell">
    <?php require_once __DIR__ . '/../../includes/admin_sidebar.php'; ?>

    <main class="admin-main">
        <div class="admin-page-header">
            <div>
                <h1 class="dashboard-title">Candidates</h1>
                <p class="dashboard-subtitle">Manage election nominees, manifestos, and photographs.</p>
            </div>
            <a href="create.php<?= ($electionFilter !== false && $electionFilter > 0) ? '?election_id=' . e((string) $electionFilter) : '' ?>" class="btn btn-primary btn-sm">+ Add Candidate</a>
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
                    <label for="election_id" class="form-label">Filter by Election</label>
                    <select id="election_id" name="election_id" class="form-control">
                        <option value="">All Elections</option>
                        <?php foreach ($elections as $el): ?>
                            <option value="<?= e((string) $el['id']) ?>" <?= ($electionFilter === (int) $el['id']) ? 'selected' : '' ?>>
                                <?= e($el['title']) ?> (<?= e(ucfirst($el['status'])) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label for="q" class="form-label">Search Candidate</label>
                    <input type="text" id="q" name="q" class="form-control" value="<?= e($search) ?>" placeholder="Candidate name...">
                </div>

                <div class="table-actions">
                    <button type="submit" class="btn btn-primary btn-sm">Filter</button>
                    <a href="index.php" class="btn btn-outline btn-sm">Reset</a>
                </div>
            </form>

            <?php if (empty($candidates)): ?>
                <p class="empty-state">No candidates found. <a href="create.php" class="auth-link">Add a candidate</a>.</p>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Photo</th>
                                <th>Candidate</th>
                                <th>Election</th>
                                <th>Linked Student</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($candidates as $cand): ?>
                                <?php $locked = isElectionLocked(['status' => $cand['election_status']], (int) $cand['election_vote_count']); ?>
                                <tr>
                                    <td>
                                        <?php if (!empty($cand['photo'])): ?>
                                            <img src="../../<?= e($cand['photo']) ?>" alt="" class="candidate-thumb">
                                        <?php else: ?>
                                            <span class="candidate-placeholder"><?= e(strtoupper(substr($cand['candidate_name'], 0, 1))) ?></span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <strong><?= e($cand['candidate_name']) ?></strong>
                                        <?php if (!empty($cand['manifesto'])): ?>
                                            <div class="form-hint"><?= e(mb_strimwidth($cand['manifesto'], 0, 70, '...')) ?></div>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <div><?= e($cand['election_title']) ?></div>
                                        <span class="status-badge <?= e(getStatusBadgeClass($cand['election_status'])) ?>">
                                            <?= e(ucfirst($cand['election_status'])) ?>
                                        </span>
                                    </td>
                                    <td><?= e($cand['student_usn'] ? ($cand['student_name'] . ' (' . $cand['student_usn'] . ')') : 'External / Unlinked') ?></td>
                                    <td>
                                        <?php if ($locked): ?>
                                            <span class="form-hint">Locked (Voting started)</span>
                                        <?php else: ?>
                                            <div class="table-actions">
                                                <a href="edit.php?id=<?= e((string) $cand['id']) ?>" class="btn btn-outline btn-sm">Edit</a>
                                                <form action="delete.php" method="post" class="inline-form">
                                                    <?= csrfField() ?>
                                                    <input type="hidden" name="candidate_id" value="<?= e((string) $cand['id']) ?>">
                                                    <button
                                                        type="submit"
                                                        class="btn btn-danger-outline btn-sm"
                                                        data-confirm="Remove this candidate from the election?"
                                                    >
                                                        Delete
                                                    </button>
                                                </form>
                                            </div>
                                        <?php endif; ?>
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
