<?php
/**
 * CampusVote - Student Ballot & Voting Page
 *
 * Protected route for eligible students to cast a single anonymous vote
 * inside a database transaction with row-level locking (SELECT ... FOR UPDATE).
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/voting_helpers.php';
require_once __DIR__ . '/../config/database.php';

requireRole('student', '..');

// Prevent caching or framing of sensitive ballot pages
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');

$sessionUser = currentUser();
$userId      = (int) $sessionUser['id'];

$electionId = filter_var($_GET['election_id'] ?? $_POST['election_id'] ?? '', FILTER_VALIDATE_INT);
if ($electionId === false || $electionId <= 0) {
    redirect('dashboard.php');
}

$errors      = [];
$election    = null;
$eligibility = null;
$candidates  = [];
$canShowBallot = false;
$blockReason   = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $submittedToken = $_POST['csrf_token'] ?? null;
    $candidateId    = filter_var($_POST['candidate_id'] ?? '', FILTER_VALIDATE_INT);

    if (!verifyCsrfToken(is_string($submittedToken) ? $submittedToken : null)) {
        $errors[] = 'Invalid security token. Please refresh the page and try again.';
    } elseif ($candidateId === false || $candidateId <= 0) {
        $errors[] = 'Please select a candidate before submitting your ballot.';
    }

    if (empty($errors)) {
        try {
            $pdo = getDatabaseConnection();
            $result = castAnonymousBallot($pdo, (int) $electionId, $userId, (int) $candidateId);

            if ($result['success']) {
                redirect('vote.php?election_id=' . $electionId . '&voted=1');
            }

            if ($result['error'] !== null) {
                $errors[] = $result['error'];
            }
        } catch (Throwable $e) {
            error_log('[CampusVote Vote DB Connection Error] ' . $e->getMessage());
            $errors[] = 'Unable to record your vote right now. Please try again.';
        }
    }
}

// Load current election, eligibility, and (only if eligible & open) candidates
try {
    $pdo = getDatabaseConnection();

    $elStmt = $pdo->prepare(
        'SELECT id, title, description, start_datetime, end_datetime, status, NOW() AS db_now
         FROM elections
         WHERE id = :id
         LIMIT 1'
    );
    $elStmt->execute([':id' => $electionId]);
    $election = $elStmt->fetch();

    if ($election) {
        $eligStmt = $pdo->prepare(
            'SELECT id, has_voted, voted_at
             FROM voter_eligibility
             WHERE election_id = :election_id AND user_id = :user_id
             LIMIT 1'
        );
        $eligStmt->execute([
            ':election_id' => $electionId,
            ':user_id'     => $userId,
        ]);
        $eligibility = $eligStmt->fetch();

        if (!$eligibility) {
            $blockReason = 'You have not been assigned voter eligibility for this election.';
        } elseif ((int) $eligibility['has_voted'] === 1) {
            $blockReason = 'already_voted';
        } elseif ($election['status'] !== 'active') {
            $blockReason = match ($election['status']) {
                'draft'     => 'This election is still in draft and is not open for voting.',
                'scheduled' => 'This election is scheduled and has not started yet.',
                'completed', 'published' => 'This election has ended and is no longer accepting votes.',
                default     => 'This election is not currently accepting votes.',
            };
        } elseif ($election['db_now'] < $election['start_datetime']) {
            $blockReason = 'Voting for this election has not started yet.';
        } elseif ($election['db_now'] > $election['end_datetime']) {
            $blockReason = 'The voting window for this election has closed.';
        } else {
            $candStmt = $pdo->prepare(
                'SELECT id, candidate_name, manifesto, photo
                 FROM candidates
                 WHERE election_id = :election_id
                 ORDER BY id ASC'
            );
            $candStmt->execute([':election_id' => $electionId]);
            $candidates = $candStmt->fetchAll();

            if (empty($candidates)) {
                $blockReason = 'No candidates are registered for this election yet.';
            } else {
                $canShowBallot = true;
            }
        }
    } else {
        $blockReason = 'The requested election could not be found.';
    }
} catch (Throwable $e) {
    error_log('[CampusVote Vote Page Load Error] ' . $e->getMessage());
    $errors[] = 'Unable to load ballot information right now. Please try again later.';
}

$pageTitle  = ($election ? $election['title'] . ' – Vote' : 'Cast Ballot') . ' – CampusVote';
$activePage = 'dashboard';
$basePath   = '..';

require_once __DIR__ . '/../includes/header.php';
?>

<main class="dashboard-section">
    <div class="container">
        <div class="dashboard-header">
            <div>
                <h1 class="dashboard-title"><?= e($election['title'] ?? 'Cast Your Ballot') ?></h1>
                <p class="dashboard-subtitle">
                    <?php if ($election): ?>
                        Voting Window: <?= e($election['start_datetime']) ?> to <?= e($election['end_datetime']) ?>
                    <?php else: ?>
                        Student Voting Portal
                    <?php endif; ?>
                </p>
            </div>
            <a href="dashboard.php" class="btn btn-outline btn-sm">Back to Dashboard</a>
        </div>

        <?php if (isset($_GET['voted']) && $_GET['voted'] === '1'): ?>
            <div class="alert alert-success" role="status">
                <strong>Vote Recorded!</strong> Your anonymous ballot has been submitted successfully. Thank you for participating.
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

        <?php if ($blockReason === 'already_voted'): ?>
            <section class="panel-card">
                <div class="panel-header">
                    <h2 class="panel-title">Already Voted</h2>
                    <span class="status-badge badge-navy">Vote Recorded</span>
                </div>
                <p class="card-text">
                    Your participation in this election has already been recorded
                    <?= !empty($eligibility['voted_at']) ? ' on <strong>' . e((string) $eligibility['voted_at']) . '</strong>' : '' ?>.
                    To protect ballot secrecy, your selected candidate is not stored with your account and cannot be viewed or changed.
                </p>
            </section>
        <?php elseif ($blockReason !== null): ?>
            <section class="panel-card">
                <div class="panel-header">
                    <h2 class="panel-title">Voting Unavailable</h2>
                    <span class="status-badge badge-slate">Blocked</span>
                </div>
                <p class="card-text"><?= e($blockReason) ?></p>
            </section>
        <?php elseif ($canShowBallot): ?>
            <section class="panel-card">
                <div class="alert alert-info">
                    <strong>Voting Instructions:</strong> Review each candidate and manifesto below, select <strong>one</strong> candidate, and click <strong>Submit Ballot</strong>. Once submitted, your vote is anonymous and cannot be changed.
                </div>

                <?php if (!empty($election['description'])): ?>
                    <p class="card-text" style="margin-bottom: 1.5rem;"><?= e($election['description']) ?></p>
                <?php endif; ?>

                <form action="vote.php?election_id=<?= e((string) $electionId) ?>" method="post" id="ballotForm" novalidate>
                    <?= csrfField() ?>
                    <input type="hidden" name="election_id" value="<?= e((string) $electionId) ?>">

                    <div class="ballot-grid">
                        <?php foreach ($candidates as $candidate): ?>
                            <label class="ballot-card" for="candidate_<?= e((string) $candidate['id']) ?>">
                                <input
                                    type="radio"
                                    id="candidate_<?= e((string) $candidate['id']) ?>"
                                    name="candidate_id"
                                    value="<?= e((string) $candidate['id']) ?>"
                                    class="ballot-radio"
                                    required
                                >
                                <div class="ballot-card-body">
                                    <div class="ballot-card-header">
                                        <?php if (!empty($candidate['photo'])): ?>
                                            <img src="../<?= e($candidate['photo']) ?>" alt="<?= e($candidate['candidate_name']) ?>" class="candidate-thumb-lg">
                                        <?php else: ?>
                                            <span class="candidate-placeholder ballot-placeholder">
                                                <?= e(strtoupper(substr($candidate['candidate_name'], 0, 1))) ?>
                                            </span>
                                        <?php endif; ?>
                                        <div>
                                            <h2 class="ballot-candidate-name"><?= e($candidate['candidate_name']) ?></h2>
                                            <span class="form-hint">Select to vote for this candidate</span>
                                        </div>
                                    </div>

                                    <p class="ballot-manifesto">
                                        <?= e($candidate['manifesto'] ?: 'No manifesto provided.') ?>
                                    </p>
                                </div>
                            </label>
                        <?php endforeach; ?>
                    </div>

                    <div class="ballot-submit-bar">
                        <span class="form-hint">You can cast only one vote for this election.</span>
                        <button
                            type="submit"
                            class="btn btn-primary"
                            data-confirm="Confirm your selection? Once submitted, your anonymous vote cannot be changed."
                        >
                            Submit Ballot
                        </button>
                    </div>
                </form>
            </section>
        <?php endif; ?>
    </div>
</main>

<?php
require_once __DIR__ . '/../includes/footer.php';
?>
