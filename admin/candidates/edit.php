<?php
/**
 * CampusVote - Edit Candidate Page
 */

declare(strict_types=1);

require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/admin_helpers.php';
require_once __DIR__ . '/../../includes/audit_helpers.php';
require_once __DIR__ . '/../../config/database.php';

requireRole('admin', '../..');

$candidateId = filter_var($_GET['id'] ?? $_POST['candidate_id'] ?? '', FILTER_VALIDATE_INT);
if ($candidateId === false || $candidateId <= 0) {
    redirect('index.php');
}

$errors    = [];
$candidate = null;
$students  = [];

try {
    $pdo = getDatabaseConnection();

    $stmt = $pdo->prepare(
        'SELECT c.*, e.title AS election_title, e.status AS election_status,
                (SELECT COUNT(*) FROM votes v WHERE v.election_id = e.id) AS election_vote_count
         FROM candidates c
         JOIN elections e ON c.election_id = e.id
         WHERE c.id = :id
         LIMIT 1'
    );
    $stmt->execute([':id' => $candidateId]);
    $candidate = $stmt->fetch();

    if (!$candidate) {
        redirect('index.php');
    }

    if (isElectionLocked(['status' => $candidate['election_status']], (int) $candidate['election_vote_count'])) {
        redirect('index.php?election_id=' . (int) $candidate['election_id'] . '&error=locked');
    }

    $students = $pdo->query(
        "SELECT id, full_name, usn
         FROM users
         WHERE role = 'student' AND is_active = 1
         ORDER BY full_name ASC"
    )->fetchAll();
} catch (Throwable $e) {
    error_log('[CampusVote Edit Candidate Load Error] ' . $e->getMessage());
    $errors[] = 'Unable to load candidate details right now.';
}

$formData = [
    'candidate_name' => $candidate['candidate_name'] ?? '',
    'user_id'        => $candidate['user_id'] !== null ? (string) $candidate['user_id'] : '',
    'manifesto'      => $candidate['manifesto'] ?? '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $candidate !== null) {
    $submittedToken = $_POST['csrf_token'] ?? null;
    if (!verifyCsrfToken(is_string($submittedToken) ? $submittedToken : null)) {
        $errors[] = 'Invalid security token. Please refresh and try again.';
    }

    $candidateName = trim((string) ($_POST['candidate_name'] ?? ''));
    $userInput     = trim((string) ($_POST['user_id'] ?? ''));
    $manifesto     = trim((string) ($_POST['manifesto'] ?? ''));

    $formData = [
        'candidate_name' => $candidateName,
        'user_id'        => $userInput,
        'manifesto'      => $manifesto,
    ];

    if ($candidateName === '' || mb_strlen($candidateName) < 2 || mb_strlen($candidateName) > 120) {
        $errors[] = 'Candidate name must be between 2 and 120 characters.';
    }

    $userId = null;
    if ($userInput !== '') {
        $parsedUserId = filter_var($userInput, FILTER_VALIDATE_INT);
        if ($parsedUserId === false || $parsedUserId <= 0) {
            $errors[] = 'Invalid student selection.';
        } else {
            $userId = $parsedUserId;
        }
    }

    $newPhotoPath = null;
    if (empty($errors) && isset($_FILES['photo'])) {
        $uploadResult = handleCandidatePhotoUpload($_FILES['photo'], dirname(__DIR__, 2));
        if ($uploadResult['error'] !== null) {
            $errors[] = $uploadResult['error'];
        } else {
            $newPhotoPath = $uploadResult['path'];
        }
    }

    if (empty($errors)) {
        try {
            $pdo = getDatabaseConnection();

            if ($userId !== null) {
                $stuStmt = $pdo->prepare("SELECT id FROM users WHERE id = :id AND role = 'student' AND is_active = 1 LIMIT 1");
                $stuStmt->execute([':id' => $userId]);
                if (!$stuStmt->fetch()) {
                    $errors[] = 'Selected student account is invalid or inactive.';
                } else {
                    $dupStmt = $pdo->prepare(
                        'SELECT id FROM candidates
                         WHERE election_id = :election_id AND user_id = :user_id AND id <> :self_id
                         LIMIT 1'
                    );
                    $dupStmt->execute([
                        ':election_id' => (int) $candidate['election_id'],
                        ':user_id'     => $userId,
                        ':self_id'     => $candidateId,
                    ]);
                    if ($dupStmt->fetch()) {
                        $errors[] = 'This student is already assigned to another candidate in this election.';
                    }
                }
            }

            if (empty($errors)) {
                $finalPhoto = $newPhotoPath ?? $candidate['photo'];

                $updStmt = $pdo->prepare(
                    'UPDATE candidates
                     SET user_id = :user_id,
                         candidate_name = :candidate_name,
                         manifesto = :manifesto,
                         photo = :photo
                     WHERE id = :id'
                );
                $updStmt->execute([
                    ':user_id'        => $userId,
                    ':candidate_name' => $candidateName,
                    ':manifesto'      => $manifesto !== '' ? $manifesto : null,
                    ':photo'          => $finalPhoto,
                    ':id'             => $candidateId,
                ]);

                if ($newPhotoPath !== null && !empty($candidate['photo'])) {
                    deleteCandidatePhotoFile((string) $candidate['photo'], dirname(__DIR__, 2));
                }

                $adminUser = currentUser();
                recordAdminAuditLog(
                    $pdo,
                    (int) $adminUser['id'],
                    'candidate_updated',
                    'candidate',
                    (int) $candidateId,
                    'Election ID: ' . (int) $candidate['election_id']
                );

                redirect('index.php?election_id=' . (int) $candidate['election_id'] . '&updated=1');
            }
        } catch (Throwable $e) {
            error_log('[CampusVote Edit Candidate Error] ' . $e->getMessage());
            $errors[] = 'Unable to update candidate right now.';
        }
    }

    if (!empty($errors) && $newPhotoPath !== null) {
        deleteCandidatePhotoFile($newPhotoPath, dirname(__DIR__, 2));
    }
}

$pageTitle    = 'Edit Candidate – CampusVote';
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
                <h1 class="dashboard-title">Edit Candidate</h1>
                <p class="dashboard-subtitle">Election: <?= e($candidate['election_title'] ?? '') ?></p>
            </div>
            <a href="index.php?election_id=<?= e((string) ($candidate['election_id'] ?? '')) ?>" class="btn btn-outline btn-sm">Back to Candidates</a>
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
            <form action="edit.php?id=<?= e((string) $candidateId) ?>" method="post" enctype="multipart/form-data" class="auth-form" novalidate>
                <?= csrfField() ?>
                <input type="hidden" name="candidate_id" value="<?= e((string) $candidateId) ?>">

                <div class="form-row-2">
                    <div class="form-group">
                        <label for="candidate_name" class="form-label">Candidate Name</label>
                        <input
                            type="text"
                            id="candidate_name"
                            name="candidate_name"
                            class="form-control"
                            value="<?= e($formData['candidate_name']) ?>"
                            required
                            maxlength="120"
                        >
                    </div>

                    <div class="form-group">
                        <label for="user_id" class="form-label">Link Registered Student (Optional)</label>
                        <select id="user_id" name="user_id" class="form-control">
                            <option value="">External / Not linked</option>
                            <?php foreach ($students as $stu): ?>
                                <option value="<?= e((string) $stu['id']) ?>" <?= $formData['user_id'] === (string) $stu['id'] ? 'selected' : '' ?>>
                                    <?= e($stu['full_name']) ?> (<?= e($stu['usn'] ?? 'No USN') ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <div class="form-group">
                    <label for="manifesto" class="form-label">Manifesto</label>
                    <textarea id="manifesto" name="manifesto" class="form-control"><?= e($formData['manifesto']) ?></textarea>
                </div>

                <?php if (!empty($candidate['photo'])): ?>
                    <div class="form-group">
                        <span class="form-label">Current Photograph</span>
                        <img src="../../<?= e($candidate['photo']) ?>" alt="" class="candidate-thumb-lg">
                    </div>
                <?php endif; ?>

                <div class="form-group">
                    <label for="photo" class="form-label">Replace Photograph (Optional)</label>
                    <input
                        type="file"
                        id="photo"
                        name="photo"
                        class="form-control"
                        accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp"
                    >
                    <span class="form-hint">Allowed formats: JPG, PNG, WEBP. Maximum size: 2 MB.</span>
                </div>

                <div class="table-actions">
                    <button type="submit" class="btn btn-primary">Save Changes</button>
                    <a href="index.php?election_id=<?= e((string) ($candidate['election_id'] ?? '')) ?>" class="btn btn-outline">Cancel</a>
                </div>
            </form>
        </section>
    </main>
</div>

<?php
require_once __DIR__ . '/../../includes/footer.php';
?>
