<?php
/**
 * CampusVote - Create Election Page
 */

declare(strict_types=1);

require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/admin_helpers.php';
require_once __DIR__ . '/../../includes/audit_helpers.php';
require_once __DIR__ . '/../../config/database.php';

requireRole('admin', '../..');

$errors = [];
$formData = [
    'title'          => '',
    'description'    => '',
    'start_datetime' => '',
    'end_datetime'   => '',
    'status'         => 'draft',
];

// Only draft or scheduled are permitted when initially creating an election
$allowedCreateStatuses = ['draft', 'scheduled'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $submittedToken = $_POST['csrf_token'] ?? null;

    if (!verifyCsrfToken(is_string($submittedToken) ? $submittedToken : null)) {
        $errors[] = 'Invalid security token. Please refresh and try again.';
    }

    $title       = trim((string) ($_POST['title'] ?? ''));
    $description = trim((string) ($_POST['description'] ?? ''));
    $startInput  = trim((string) ($_POST['start_datetime'] ?? ''));
    $endInput    = trim((string) ($_POST['end_datetime'] ?? ''));
    $status      = trim((string) ($_POST['status'] ?? 'draft'));

    $formData = [
        'title'          => $title,
        'description'    => $description,
        'start_datetime' => $startInput,
        'end_datetime'   => $endInput,
        'status'         => $status,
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

    if (!in_array($status, $allowedCreateStatuses, true)) {
        $errors[] = 'Initial election status must be Draft or Scheduled.';
    }

    if (empty($errors) && $startDt !== null && $endDt !== null) {
        try {
            $pdo = getDatabaseConnection();
            $currentUser = currentUser();

            $stmt = $pdo->prepare(
                'INSERT INTO elections (title, description, start_datetime, end_datetime, status, created_by)
                 VALUES (:title, :description, :start_datetime, :end_datetime, :status, :created_by)'
            );
            $stmt->execute([
                ':title'          => $title,
                ':description'    => $description !== '' ? $description : null,
                ':start_datetime' => $startDt->format('Y-m-d H:i:s'),
                ':end_datetime'   => $endDt->format('Y-m-d H:i:s'),
                ':status'         => $status,
                ':created_by'     => (int) $currentUser['id'],
            ]);

            $newId = (int) $pdo->lastInsertId();
            recordAdminAuditLog($pdo, (int) $currentUser['id'], 'election_created', 'election', $newId, 'Status: ' . $status);
            redirect('view.php?id=' . $newId . '&created=1');
        } catch (Throwable $e) {
            error_log('[CampusVote Create Election Error] ' . $e->getMessage());
            $errors[] = 'Unable to create election right now. Please try again.';
        }
    }
}

$pageTitle    = 'Create Election – CampusVote';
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
                <h1 class="dashboard-title">Create Election</h1>
                <p class="dashboard-subtitle">Configure a new student election and its voting window.</p>
            </div>
            <a href="index.php" class="btn btn-outline btn-sm">Back to Elections</a>
        </div>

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
            <form action="create.php" method="post" class="auth-form" novalidate>
                <?= csrfField() ?>

                <div class="form-group">
                    <label for="title" class="form-label">Election Title</label>
                    <input
                        type="text"
                        id="title"
                        name="title"
                        class="form-control"
                        value="<?= e($formData['title']) ?>"
                        placeholder="e.g., Student Council President Election 2026"
                        required
                        maxlength="150"
                    >
                </div>

                <div class="form-group">
                    <label for="description" class="form-label">Description</label>
                    <textarea
                        id="description"
                        name="description"
                        class="form-control"
                        placeholder="Brief overview of the election, rules, and eligible voters..."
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
                            required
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
                            required
                        >
                    </div>
                </div>

                <div class="form-group">
                    <label for="status" class="form-label">Initial Status</label>
                    <select id="status" name="status" class="form-control" required>
                        <option value="draft" <?= $formData['status'] === 'draft' ? 'selected' : '' ?>>Draft</option>
                        <option value="scheduled" <?= $formData['status'] === 'scheduled' ? 'selected' : '' ?>>Scheduled</option>
                    </select>
                    <span class="form-hint">You can activate an election from Edit after adding candidates and assigning eligible voters.</span>
                </div>

                <div class="table-actions">
                    <button type="submit" class="btn btn-primary">Create Election</button>
                    <a href="index.php" class="btn btn-outline">Cancel</a>
                </div>
            </form>
        </section>
    </main>
</div>

<?php
require_once __DIR__ . '/../../includes/footer.php';
?>
