<?php
/**
 * CampusVote - Add Candidate Page
 */

declare(strict_types=1);

require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/admin_helpers.php';
require_once __DIR__ . '/../../includes/audit_helpers.php';
require_once __DIR__ . '/../../config/database.php';

requireRole('admin', '../..');

$errors    = [];
$elections = [];
$students  = [];

$preselectedElection = filter_var($_GET['election_id'] ?? '', FILTER_VALIDATE_INT);

$formData = [
    'election_id'    => $preselectedElection !== false && $preselectedElection > 0 ? (string) $preselectedElection : '',
    'user_id'        => '',
    'candidate_name' => '',
    'manifesto'      => '',
];

try {
    $pdo = getDatabaseConnection();

    // Only elections in draft/scheduled with 0 votes can accept new candidates
    $elections = $pdo->query(
        "SELECT e.id, e.title, e.status
         FROM elections e
         WHERE e.status IN ('draft', 'scheduled')
           AND NOT EXISTS (SELECT 1 FROM votes v WHERE v.election_id = e.id)
         ORDER BY e.created_at DESC"
    )->fetchAll();

    $students = $pdo->query(
        "SELECT id, full_name, usn
         FROM users
         WHERE role = 'student' AND is_active = 1
         ORDER BY full_name ASC"
    )->fetchAll();
} catch (Throwable $e) {
    error_log('[CampusVote Create Candidate Load Error] ' . $e->getMessage());
    $errors[] = 'Unable to load elections or student list right now.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $submittedToken = $_POST['csrf_token'] ?? null;
    if (!verifyCsrfToken(is_string($submittedToken) ? $submittedToken : null)) {
        $errors[] = 'Invalid security token. Please refresh and try again.';
    }

    $electionInput = trim((string) ($_POST['election_id'] ?? ''));
    $userInput     = trim((string) ($_POST['user_id'] ?? ''));
    $candidateName = trim((string) ($_POST['candidate_name'] ?? ''));
    $manifesto     = trim((string) ($_POST['manifesto'] ?? ''));

    $formData = [
        'election_id'    => $electionInput,
        'user_id'        => $userInput,
        'candidate_name' => $candidateName,
        'manifesto'      => $manifesto,
    ];

    $electionId = filter_var($electionInput, FILTER_VALIDATE_INT);
    if ($electionId === false || $electionId <= 0) {
        $errors[] = 'Please select a valid election.';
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

    if ($candidateName === '' || mb_strlen($candidateName) < 2 || mb_strlen($candidateName) > 120) {
        $errors[] = 'Candidate name must be between 2 and 120 characters.';
    }

    $uploadedPhotoPath = null;
    if (empty($errors) && isset($_FILES['photo'])) {
        $uploadResult = handleCandidatePhotoUpload($_FILES['photo'], dirname(__DIR__, 2));
        if ($uploadResult['error'] !== null) {
            $errors[] = $uploadResult['error'];
        } else {
            $uploadedPhotoPath = $uploadResult['path'];
        }
    }

    if (empty($errors) && $electionId !== false) {
        try {
            $pdo = getDatabaseConnection();

            $elStmt = $pdo->prepare('SELECT id, status FROM elections WHERE id = :id LIMIT 1');
            $elStmt->execute([':id' => $electionId]);
            $electionRow = $elStmt->fetch();

            $voteStmt = $pdo->prepare('SELECT COUNT(*) FROM votes WHERE election_id = :id');
            $voteStmt->execute([':id' => $electionId]);
            $voteCount = (int) $voteStmt->fetchColumn();

            if (!$electionRow) {
                $errors[] = 'Selected election does not exist.';
            } elseif (isElectionLocked($electionRow, $voteCount)) {
                $errors[] = 'Cannot add candidates because voting has already started or votes exist.';
            }

            if (empty($errors) && $userId !== null) {
                $stuStmt = $pdo->prepare("SELECT id FROM users WHERE id = :id AND role = 'student' AND is_active = 1 LIMIT 1");
                $stuStmt->execute([':id' => $userId]);
                if (!$stuStmt->fetch()) {
                    $errors[] = 'Selected student account is invalid or inactive.';
                } else {
                    $dupStmt = $pdo->prepare('SELECT id FROM candidates WHERE election_id = :election_id AND user_id = :user_id LIMIT 1');
                    $dupStmt->execute([
                        ':election_id' => $electionId,
                        ':user_id'     => $userId,
                    ]);
                    if ($dupStmt->fetch()) {
                        $errors[] = 'This student is already registered as a candidate in the selected election.';
                    }
                }
            }

            if (empty($errors)) {
                $insStmt = $pdo->prepare(
                    'INSERT INTO candidates (election_id, user_id, candidate_name, manifesto, photo)
                     VALUES (:election_id, :user_id, :candidate_name, :manifesto, :photo)'
                );
                $insStmt->execute([
                    ':election_id'    => $electionId,
                    ':user_id'        => $userId,
                    ':candidate_name' => $candidateName,
                    ':manifesto'      => $manifesto !== '' ? $manifesto : null,
                    ':photo'          => $uploadedPhotoPath,
                ]);

                $newCandidateId = (int) $pdo->lastInsertId();
                $adminUser      = currentUser();
                recordAdminAuditLog(
                    $pdo,
                    (int) $adminUser['id'],
                    'candidate_created',
                    'candidate',
                    $newCandidateId,
                    'Election ID: ' . $electionId
                );

                redirect('index.php?election_id=' . $electionId . '&created=1');
            }
        } catch (Throwable $e) {
            error_log('[CampusVote Create Candidate Error] ' . $e->getMessage());
            $errors[] = 'Unable to add candidate right now.';
        }
    }

    // Clean up uploaded file if validation/DB insert failed
    if (!empty($errors) && $uploadedPhotoPath !== null) {
        deleteCandidatePhotoFile($uploadedPhotoPath, dirname(__DIR__, 2));
    }
}

$pageTitle    = 'Add Candidate – CampusVote';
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
                <h1 class="dashboard-title">Add Candidate</h1>
                <p class="dashboard-subtitle">Register a candidate for a draft or scheduled election.</p>
            </div>
            <a href="index.php" class="btn btn-outline btn-sm">Back to Candidates</a>
        </div>

        <?php if (empty($elections)): ?>
            <div class="alert alert-info">
                No editable (Draft or Scheduled) elections are available. <a href="../elections/create.php" class="auth-link">Create an election first</a>.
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
            <form action="create.php" method="post" enctype="multipart/form-data" class="auth-form" novalidate>
                <?= csrfField() ?>

                <div class="form-group">
                    <label for="election_id" class="form-label">Election</label>
                    <select id="election_id" name="election_id" class="form-control" required>
                        <option value="">Select election</option>
                        <?php foreach ($elections as $el): ?>
                            <option value="<?= e((string) $el['id']) ?>" <?= $formData['election_id'] === (string) $el['id'] ? 'selected' : '' ?>>
                                <?= e($el['title']) ?> (<?= e(ucfirst($el['status'])) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-row-2">
                    <div class="form-group">
                        <label for="candidate_name" class="form-label">Candidate Name</label>
                        <input
                            type="text"
                            id="candidate_name"
                            name="candidate_name"
                            class="form-control"
                            value="<?= e($formData['candidate_name']) ?>"
                            placeholder="e.g., Priya Nair"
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
                    <textarea
                        id="manifesto"
                        name="manifesto"
                        class="form-control"
                        placeholder="Candidate goals and campaign statement..."
                    ><?= e($formData['manifesto']) ?></textarea>
                </div>

                <div class="form-group">
                    <label for="photo" class="form-label">Candidate Photograph (Optional)</label>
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
                    <button type="submit" class="btn btn-primary" <?= empty($elections) ? 'disabled' : '' ?>>Add Candidate</button>
                    <a href="index.php" class="btn btn-outline">Cancel</a>
                </div>
            </form>
        </section>
    </main>
</div>

<?php
require_once __DIR__ . '/../../includes/footer.php';
?>
