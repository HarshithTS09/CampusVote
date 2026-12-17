<?php
/**
 * CampusVote - Edit Election Page
 *
 * Enforces server-side status transition rules and locks configuration
 * fields once voting has started or votes exist.
 */

declare(strict_types=1);

require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/admin_helpers.php';
require_once __DIR__ . '/../../includes/audit_helpers.php';
require_once __DIR__ . '/../../config/database.php';

requireRole('admin', '../..');

$electionId = filter_var($_GET['id'] ?? $_POST['election_id'] ?? '', FILTER_VALIDATE_INT);
if ($electionId === false || $electionId <= 0) {
    redirect('index.php');
}

$errors    = [];
$election  = null;
$voteCount = 0;

try {
    $pdo = getDatabaseConnection();
    $stmt = $pdo->prepare('SELECT * FROM elections WHERE id = :id LIMIT 1');
    $stmt->execute([':id' => $electionId]);
    $election = $stmt->fetch();

    if (!$election) {
        redirect('index.php');
    }

    $voteStmt = $pdo->prepare('SELECT COUNT(*) FROM votes WHERE election_id = :id');
    $voteStmt->execute([':id' => $electionId]);
    $voteCount = (int) $voteStmt->fetchColumn();
} catch (Throwable $e) {
    error_log('[CampusVote Edit Election Load Error] ' . $e->getMessage());
    $errors[] = 'Unable to load election details.';
}

$isLocked           = $election ? isElectionLocked($election, $voteCount) : true;
$allowedTransitions = $election ? getAllowedStatusTransitions((string) $election['status']) : [];

$formData = [
    'title'          => $election['title'] ?? '',
    'description'    => $election['description'] ?? '',
    'start_datetime' => formatForDateTimeLocal($election['start_datetime'] ?? null),
    'end_datetime'   => formatForDateTimeLocal($election['end_datetime'] ?? null),
    'status'         => $election['status'] ?? 'draft',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $election !== null) {
    $submittedToken = $_POST['csrf_token'] ?? null;

    if (!verifyCsrfToken(is_string($submittedToken) ? $submittedToken : null)) {
        $errors[] = 'Invalid security token. Please refresh and try again.';
    }

    $newStatus = trim((string) ($_POST['status'] ?? $election['status']));
    if (!in_array($newStatus, $allowedTransitions, true)) {
        $errors[] = 'Invalid status transition requested for the current election state.';
    }

    if ($isLocked) {
        // When locked, only valid status transitions are permitted
        $formData['status'] = $newStatus;

        if (empty($errors)) {
            try {
                $pdo = getDatabaseConnection();
                $upd = $pdo->prepare('UPDATE elections SET status = :status WHERE id = :id');
                $upd->execute([
                    ':status' => $newStatus,
                    ':id'     => $electionId,
                ]);

                $adminUser = currentUser();
                $actionName = $newStatus !== $election['status'] ? 'election_status_changed' : 'election_updated';
                recordAdminAuditLog(
                    $pdo,
                    (int) $adminUser['id'],
                    $actionName,
                    'election',
                    (int) $electionId,
                    'Status: ' . $election['status'] . ' -> ' . $newStatus
                );

                redirect('view.php?id=' . $electionId . '&updated=1');
            } catch (Throwable $e) {
                error_log('[CampusVote Update Locked Election Error] ' . $e->getMessage());
                $errors[] = 'Unable to update election status right now.';
            }
        }
    } else {
        $title       = trim((string) ($_POST['title'] ?? ''));
        $description = trim((string) ($_POST['description'] ?? ''));
        $startInput  = trim((string) ($_POST['start_datetime'] ?? ''));
        $endInput    = trim((string) ($_POST['end_datetime'] ?? ''));

        $formData = [
            'title'          => $title,
            'description'    => $description,
            'start_datetime' => $startInput,
            'end_datetime'   => $endInput,
            'status'         => $newStatus,
        ];

        if ($title === '' || mb_strlen($title) < 3 || mb_strlen($title) > 150) {
            $errors[] = 'Election title must be between 3 and 150 characters.';
        }

        $startDt = parseDateTimeLocal($startInput);
        $endDt   = parseDateTimeLocal($endInput);

        if ($startDt === null) {
            $errors[] = 'Please provide a valid start date and time.';
        }
        if ($endDt === null) {
            $errors[] = 'Please provide a valid end date and time.';
        }
        if ($startDt !== null && $endDt !== null && $endDt <= $startDt) {
            $errors[] = 'End date and time must be strictly after the start date and time.';
        }

        if (empty($errors) && $startDt !== null && $endDt !== null) {
            try {
                $pdo = getDatabaseConnection();
                $upd = $pdo->prepare(
                    'UPDATE elections
                     SET title = :title,
                         description = :description,
                         start_datetime = :start_datetime,
                         end_datetime = :end_datetime,
                         status = :status
                     WHERE id = :id'
                );
                $upd->execute([
                    ':title'          => $title,
                    ':description'    => $description !== '' ? $description : null,
                    ':start_datetime' => $startDt->format('Y-m-d H:i:s'),
                    ':end_datetime'   => $endDt->format('Y-m-d H:i:s'),
                    ':status'         => $newStatus,
                    ':id'             => $electionId,
                ]);

                $adminUser = currentUser();
                $actionName = $newStatus !== $election['status'] ? 'election_status_changed' : 'election_updated';
                recordAdminAuditLog(
                    $pdo,
                    (int) $adminUser['id'],
                    $actionName,
                    'election',
                    (int) $electionId,
                    'Status: ' . $election['status'] . ' -> ' . $newStatus
                );

                redirect('view.php?id=' . $electionId . '&updated=1');
            } catch (Throwable $e) {
                error_log('[CampusVote Update Election Error] ' . $e->getMessage());
                $errors[] = 'Unable to update election right now.';
            }
        }
    }
}

$pageTitle    = 'Edit Election – CampusVote';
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
                <h1 class="dashboard-title">Edit Election</h1>
                <p class="dashboard-subtitle">Update election configuration or transition its lifecycle status.</p>
            </div>
            <a href="view.php?id=<?= e((string) $electionId) ?>" class="btn btn-outline btn-sm">Back to Details</a>
        </div>

        <?php if ($isLocked): ?>
            <div class="alert alert-info">
                Voting has started or votes have been recorded. Title, description, and voting dates are locked; only valid status transitions are permitted.
            </div>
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

        <section class="panel-card form-card">
            <form action="edit.php?id=<?= e((string) $electionId) ?>" method="post" class="auth-form" novalidate>
                <?= csrfField() ?>
                <input type="hidden" name="election_id" value="<?= e((string) $electionId) ?>">

                <div class="form-group">
                    <label for="title" class="form-label">Election Title</label>
                    <input
                        type="text"
                        id="title"
                        name="title"
                        class="form-control"
                        value="<?= e($formData['title']) ?>"
                        <?= $isLocked ? 'disabled' : 'required' ?>
                        maxlength="150"
                    >
                </div>

                <div class="form-group">
                    <label for="description" class="form-label">Description</label>
                    <textarea
                        id="description"
                        name="description"
                        class="form-control"
                        <?= $isLocked ? 'disabled' : '' ?>
                    ><?= e($formData['description']) ?></textarea>
                </div>

                <div class="form-row-2">
                    <div class="form-group">
                        <label for="start_datetime" class="form-label">Start Date &amp; Time</label>
                        <input
                            type="datetime-local"
                            id="start_datetime"
                            name="start_datetime"
                            class="form-control"
                            value="<?= e($formData['start_datetime']) ?>"
                            <?= $isLocked ? 'disabled' : 'required' ?>
                        >
                    </div>

                    <div class="form-group">
                        <label for="end_datetime" class="form-label">End Date &amp; Time</label>
                        <input
                            type="datetime-local"
                            id="end_datetime"
                            name="end_datetime"
                            class="form-control"
                            value="<?= e($formData['end_datetime']) ?>"
                            <?= $isLocked ? 'disabled' : 'required' ?>
                        >
                    </div>
                </div>

                <div class="form-group">
                    <label for="status" class="form-label">Election Status</label>
                    <select id="status" name="status" class="form-control" required>
                        <?php foreach ($allowedTransitions as $st): ?>
                            <option value="<?= e($st) ?>" <?= $formData['status'] === $st ? 'selected' : '' ?>>
                                <?= e(ucfirst($st)) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="table-actions">
                    <button type="submit" class="btn btn-primary">Save Changes</button>
                    <a href="view.php?id=<?= e((string) $electionId) ?>" class="btn btn-outline">Cancel</a>
                </div>
            </form>
        </section>
    </main>
</div>

<?php
require_once __DIR__ . '/../../includes/footer.php';
?>
