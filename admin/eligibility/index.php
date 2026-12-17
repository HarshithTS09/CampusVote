<?php
/**
 * CampusVote - Admin Voter Eligibility Management
 *
 * Allows administrators to select an election, inspect registered students,
 * assign eligible students (preventing duplicates), and remove eligibility
 * before voting starts.
 */

declare(strict_types=1);

require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/admin_helpers.php';
require_once __DIR__ . '/../../includes/audit_helpers.php';
require_once __DIR__ . '/../../config/database.php';

requireRole('admin', '../..');

$errors  = [];
$success = null;

$elections        = [];
$departments      = [];
$selectedElection = null;
$eligibleCount    = 0;
$votedCount       = 0;
$students         = [];

$selectedElectionId = filter_var($_GET['election_id'] ?? $_POST['election_id'] ?? '', FILTER_VALIDATE_INT);
$search             = trim((string) ($_GET['q'] ?? ''));
$deptFilter         = filter_var($_GET['department_id'] ?? '', FILTER_VALIDATE_INT);

if (isset($_GET['assigned'])) {
    $success = 'Selected student eligibility updated.';
} elseif (isset($_GET['removed'])) {
    $success = 'Student removed from election eligibility.';
}

try {
    $pdo = getDatabaseConnection();

    $elections = $pdo->query('SELECT id, title, status FROM elections ORDER BY created_at DESC')->fetchAll();
    $departments = $pdo->query('SELECT id, department_name, department_code FROM departments ORDER BY department_name ASC')->fetchAll();

    if (($selectedElectionId === false || $selectedElectionId <= 0) && !empty($elections)) {
        $selectedElectionId = (int) $elections[0]['id'];
    }

    if ($selectedElectionId !== false && $selectedElectionId > 0) {
        $elStmt = $pdo->prepare('SELECT * FROM elections WHERE id = :id LIMIT 1');
        $elStmt->execute([':id' => $selectedElectionId]);
        $selectedElection = $elStmt->fetch();
    }

    // Handle POST assign/remove actions
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && $selectedElection !== null) {
        $submittedToken = $_POST['csrf_token'] ?? null;
        $action         = (string) ($_POST['action'] ?? '');

        if (!verifyCsrfToken(is_string($submittedToken) ? $submittedToken : null)) {
            $errors[] = 'Invalid security token. Please refresh and try again.';
        } else {
            $voteStmt = $pdo->prepare('SELECT COUNT(*) FROM votes WHERE election_id = :id');
            $voteStmt->execute([':id' => (int) $selectedElection['id']]);
            $electionVoteCount = (int) $voteStmt->fetchColumn();
            $isLocked = isElectionLocked($selectedElection, $electionVoteCount);

            if ($action === 'assign_one' || $action === 'assign_bulk') {
                if (in_array($selectedElection['status'], ['completed', 'published'], true)) {
                    $errors[] = 'Cannot modify eligibility for a completed or published election.';
                } else {
                    $rawIds = $action === 'assign_one'
                        ? [$_POST['user_id'] ?? '']
                        : (is_array($_POST['user_ids'] ?? null) ? $_POST['user_ids'] : []);

                    $validUserIds = [];
                    foreach ($rawIds as $rawId) {
                        $uid = filter_var($rawId, FILTER_VALIDATE_INT);
                        if ($uid !== false && $uid > 0) {
                            $validUserIds[] = $uid;
                        }
                    }

                    if (empty($validUserIds)) {
                        $errors[] = 'Please select at least one student to assign.';
                    } else {
                        $checkStudent = $pdo->prepare("SELECT id FROM users WHERE id = :id AND role = 'student' AND is_active = 1 LIMIT 1");
                        $insElig      = $pdo->prepare('INSERT IGNORE INTO voter_eligibility (election_id, user_id) VALUES (:election_id, :user_id)');
                        $assignedCount = 0;

                        foreach (array_unique($validUserIds) as $uid) {
                            $checkStudent->execute([':id' => $uid]);
                            if ($checkStudent->fetch()) {
                                $insElig->execute([
                                    ':election_id' => (int) $selectedElection['id'],
                                    ':user_id'     => $uid,
                                ]);
                                $assignedCount += $insElig->rowCount();
                            }
                        }

                        if ($assignedCount > 0) {
                            $adminUser = currentUser();
                            recordAdminAuditLog(
                                $pdo,
                                (int) $adminUser['id'],
                                'eligibility_assigned',
                                'election',
                                (int) $selectedElection['id'],
                                'Assigned ' . $assignedCount . ' eligible student(s)'
                            );
                        }

                        redirect('index.php?election_id=' . (int) $selectedElection['id'] . '&assigned=1');
                    }
                }
            } elseif ($action === 'remove_one') {
                $uid = filter_var($_POST['user_id'] ?? '', FILTER_VALIDATE_INT);
                if ($isLocked) {
                    $errors[] = 'Eligibility cannot be removed after voting starts.';
                } elseif ($uid === false || $uid <= 0) {
                    $errors[] = 'Invalid student selected.';
                } else {
                    $delStmt = $pdo->prepare(
                        'DELETE FROM voter_eligibility
                         WHERE election_id = :election_id AND user_id = :user_id AND has_voted = 0'
                    );
                    $delStmt->execute([
                        ':election_id' => (int) $selectedElection['id'],
                        ':user_id'     => $uid,
                    ]);

                    if ($delStmt->rowCount() > 0) {
                        $adminUser = currentUser();
                        recordAdminAuditLog(
                            $pdo,
                            (int) $adminUser['id'],
                            'eligibility_removed',
                            'election',
                            (int) $selectedElection['id'],
                            'Removed eligibility for student ID: ' . $uid
                        );
                    }

                    redirect('index.php?election_id=' . (int) $selectedElection['id'] . '&removed=1');
                }
            }
        }
    }

    // Load counts and students for selected election
    if ($selectedElection !== null) {
        $countStmt = $pdo->prepare('SELECT COUNT(*) AS total, COALESCE(SUM(has_voted), 0) AS voted FROM voter_eligibility WHERE election_id = :id');
        $countStmt->execute([':id' => (int) $selectedElection['id']]);
        $countRow = $countStmt->fetch();
        if ($countRow) {
            $eligibleCount = (int) $countRow['total'];
            $votedCount    = (int) $countRow['voted'];
        }

        $sql = "SELECT u.id, u.full_name, u.usn, u.email, u.is_active,
                       d.department_code,
                       ve.id AS eligibility_id, ve.has_voted
                FROM users u
                LEFT JOIN departments d ON u.department_id = d.id
                LEFT JOIN voter_eligibility ve
                    ON ve.user_id = u.id AND ve.election_id = :election_id
                WHERE u.role = 'student'";
        $params = [':election_id' => (int) $selectedElection['id']];

        if ($search !== '') {
            $sql .= ' AND (u.full_name LIKE :q_name OR u.usn LIKE :q_usn OR u.email LIKE :q_email)';
            $like = '%' . $search . '%';
            $params[':q_name']  = $like;
            $params[':q_usn']   = $like;
            $params[':q_email'] = $like;
        }

        if ($deptFilter !== false && $deptFilter > 0) {
            $sql .= ' AND u.department_id = :dept_id';
            $params[':dept_id'] = $deptFilter;
        }

        $sql .= ' ORDER BY (ve.id IS NOT NULL) DESC, u.full_name ASC';

        $stuStmt = $pdo->prepare($sql);
        $stuStmt->execute($params);
        $students = $stuStmt->fetchAll();
    }
} catch (Throwable $e) {
    error_log('[CampusVote Voter Eligibility Error] ' . $e->getMessage());
    $errors[] = 'Unable to load voter eligibility data right now.';
}

$canRemoveEligibility = $selectedElection !== null && !in_array($selectedElection['status'], ['active', 'completed', 'published'], true);
$canAddEligibility    = $selectedElection !== null && !in_array($selectedElection['status'], ['completed', 'published'], true);

$pageTitle    = 'Voter Eligibility – CampusVote';
$activePage   = 'dashboard';
$adminSection = 'eligibility';
$basePath     = '../..';

require_once __DIR__ . '/../../includes/header.php';
?>

<div class="admin-shell">
    <?php require_once __DIR__ . '/../../includes/admin_sidebar.php'; ?>

    <main class="admin-main">
        <div class="admin-page-header">
            <div>
                <h1 class="dashboard-title">Voter Eligibility</h1>
                <p class="dashboard-subtitle">Assign eligible students to elections and track participation.</p>
            </div>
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

        <?php if (empty($elections)): ?>
            <div class="alert alert-info">
                No elections found. <a href="../elections/create.php" class="auth-link">Create an election</a> before assigning voter eligibility.
            </div>
        <?php else: ?>
            <section class="panel-card">
                <form action="index.php" method="get" class="filter-bar">
                    <div class="form-group">
                        <label for="election_id" class="form-label">Select Election</label>
                        <select id="election_id" name="election_id" class="form-control">
                            <?php foreach ($elections as $el): ?>
                                <option value="<?= e((string) $el['id']) ?>" <?= ($selectedElection && (int) $selectedElection['id'] === (int) $el['id']) ? 'selected' : '' ?>>
                                    <?= e($el['title']) ?> (<?= e(ucfirst($el['status'])) ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group">
                        <label for="department_id" class="form-label">Department</label>
                        <select id="department_id" name="department_id" class="form-control">
                            <option value="">All Departments</option>
                            <?php foreach ($departments as $dept): ?>
                                <option value="<?= e((string) $dept['id']) ?>" <?= ($deptFilter === (int) $dept['id']) ? 'selected' : '' ?>>
                                    <?= e($dept['department_name']) ?> (<?= e($dept['department_code']) ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group">
                        <label for="q" class="form-label">Search Student</label>
                        <input type="text" id="q" name="q" class="form-control" value="<?= e($search) ?>" placeholder="Name, USN, or email...">
                    </div>

                    <div class="table-actions">
                        <button type="submit" class="btn btn-primary btn-sm">Apply</button>
                    </div>
                </form>

                <?php if ($selectedElection !== null): ?>
                    <div class="stats-grid-4" style="margin-bottom: 1.25rem;">
                        <article class="info-card">
                            <div class="info-label">Election Status</div>
                            <div>
                                <span class="status-badge <?= e(getStatusBadgeClass($selectedElection['status'])) ?>">
                                    <?= e(ucfirst($selectedElection['status'])) ?>
                                </span>
                            </div>
                        </article>
                        <article class="info-card">
                            <div class="info-label">Eligible Students</div>
                            <div class="stat-number stat-accent"><?= e((string) $eligibleCount) ?></div>
                        </article>
                        <article class="info-card">
                            <div class="info-label">Voted</div>
                            <div class="stat-number"><?= e((string) $votedCount) ?></div>
                        </article>
                        <article class="info-card">
                            <div class="info-label">Pending Voters</div>
                            <div class="stat-number"><?= e((string) max(0, $eligibleCount - $votedCount)) ?></div>
                        </article>
                    </div>

                    <?php if (empty($students)): ?>
                        <p class="empty-state">No registered students match the current filter.</p>
                    <?php else: ?>
                        <form action="index.php" method="post" id="bulkEligibilityForm">
                            <?= csrfField() ?>
                            <input type="hidden" name="election_id" value="<?= e((string) $selectedElection['id']) ?>">
                            <input type="hidden" name="action" value="assign_bulk">

                            <?php if ($canAddEligibility): ?>
                                <div class="panel-header">
                                    <span class="form-hint">Select unassigned active students to grant eligibility in bulk.</span>
                                    <button type="submit" class="btn btn-primary btn-sm">Assign Selected</button>
                                </div>
                            <?php endif; ?>

                            <div class="table-responsive">
                                <table class="data-table">
                                    <thead>
                                        <tr>
                                            <?php if ($canAddEligibility): ?>
                                                <th>Select</th>
                                            <?php endif; ?>
                                            <th>Student</th>
                                            <th>USN</th>
                                            <th>Dept</th>
                                            <th>Eligibility</th>
                                            <th>Action</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($students as $stu): ?>
                                            <?php $isEligible = $stu['eligibility_id'] !== null; ?>
                                            <tr>
                                                <?php if ($canAddEligibility): ?>
                                                    <td>
                                                        <?php if (!$isEligible && (int) $stu['is_active'] === 1): ?>
                                                            <input type="checkbox" name="user_ids[]" value="<?= e((string) $stu['id']) ?>" aria-label="Select <?= e($stu['full_name']) ?>">
                                                        <?php else: ?>
                                                            &mdash;
                                                        <?php endif; ?>
                                                    </td>
                                                <?php endif; ?>
                                                <td>
                                                    <strong><?= e($stu['full_name']) ?></strong>
                                                    <div class="form-hint"><?= e($stu['email']) ?></div>
                                                </td>
                                                <td><?= e($stu['usn'] ?? '—') ?></td>
                                                <td><?= e($stu['department_code'] ?? '—') ?></td>
                                                <td>
                                                    <?php if ($isEligible): ?>
                                                        <?php if ((int) $stu['has_voted'] === 1): ?>
                                                            <span class="status-badge badge-navy">Voted</span>
                                                        <?php else: ?>
                                                            <span class="status-badge badge-green">Eligible</span>
                                                        <?php endif; ?>
                                                    <?php else: ?>
                                                        <span class="status-badge badge-slate">Not Eligible</span>
                                                    <?php endif; ?>
                                                </td>
                                                <td>
                                                    <?php if ($isEligible): ?>
                                                        <?php if ($canRemoveEligibility && (int) $stu['has_voted'] === 0): ?>
                                                            <button
                                                                type="submit"
                                                                form="removeForm_<?= e((string) $stu['id']) ?>"
                                                                class="btn btn-danger-outline btn-sm"
                                                                data-confirm="Remove eligibility for this student?"
                                                            >
                                                                Remove
                                                            </button>
                                                        <?php else: ?>
                                                            <span class="form-hint">Locked</span>
                                                        <?php endif; ?>
                                                    <?php elseif ($canAddEligibility && (int) $stu['is_active'] === 1): ?>
                                                        <button
                                                            type="submit"
                                                            form="assignOneForm_<?= e((string) $stu['id']) ?>"
                                                            class="btn btn-outline btn-sm"
                                                        >
                                                            Assign
                                                        </button>
                                                    <?php else: ?>
                                                        <span class="form-hint">Inactive</span>
                                                    <?php endif; ?>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        </form>

                        <!-- Separate single-action POST forms (valid HTML, no nested forms) -->
                        <?php foreach ($students as $stu): ?>
                            <?php if ($stu['eligibility_id'] !== null && $canRemoveEligibility && (int) $stu['has_voted'] === 0): ?>
                                <form id="removeForm_<?= e((string) $stu['id']) ?>" action="index.php" method="post" style="display:none;">
                                    <?= csrfField() ?>
                                    <input type="hidden" name="election_id" value="<?= e((string) $selectedElection['id']) ?>">
                                    <input type="hidden" name="action" value="remove_one">
                                    <input type="hidden" name="user_id" value="<?= e((string) $stu['id']) ?>">
                                </form>
                            <?php elseif ($stu['eligibility_id'] === null && $canAddEligibility && (int) $stu['is_active'] === 1): ?>
                                <form id="assignOneForm_<?= e((string) $stu['id']) ?>" action="index.php" method="post" style="display:none;">
                                    <?= csrfField() ?>
                                    <input type="hidden" name="election_id" value="<?= e((string) $selectedElection['id']) ?>">
                                    <input type="hidden" name="action" value="assign_one">
                                    <input type="hidden" name="user_id" value="<?= e((string) $stu['id']) ?>">
                                </form>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    <?php endif; ?>
                <?php endif; ?>
            </section>
        <?php endif; ?>
    </main>
</div>

<?php
require_once __DIR__ . '/../../includes/footer.php';
?>
