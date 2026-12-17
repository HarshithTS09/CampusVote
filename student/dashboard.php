<?php
/**
 * CampusVote - Student Dashboard
 *
 * Displays the authenticated student's profile and available elections
 * with server-computed eligibility and participation statuses.
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../config/database.php';

requireRole('student', '..');

$sessionUser = currentUser();
$profile = [
    'full_name'       => $sessionUser['full_name'] ?? 'Student',
    'usn'             => $sessionUser['usn'] ?? 'N/A',
    'email'           => $sessionUser['email'] ?? '',
    'department_name' => 'Not Assigned',
    'department_code' => '',
];
$elections = [];
$dbError   = null;

try {
    $pdo = getDatabaseConnection();

    $stmt = $pdo->prepare(
        'SELECT u.full_name, u.usn, u.email, d.department_name, d.department_code
         FROM users u
         LEFT JOIN departments d ON u.department_id = d.id
         WHERE u.id = :id AND u.role = :role
         LIMIT 1'
    );
    $stmt->execute([
        ':id'   => $sessionUser['id'],
        ':role' => 'student',
    ]);
    $row = $stmt->fetch();

    if ($row) {
        $profile['full_name']       = (string) $row['full_name'];
        $profile['usn']             = $row['usn'] !== null ? (string) $row['usn'] : 'N/A';
        $profile['email']           = (string) $row['email'];
        $profile['department_name'] = $row['department_name'] !== null ? (string) $row['department_name'] : 'Not Assigned';
        $profile['department_code'] = $row['department_code'] !== null ? (string) $row['department_code'] : '';
    }

    // Fetch non-draft elections with candidate counts and this student's eligibility record
    $elStmt = $pdo->prepare(
        "SELECT e.id, e.title, e.description, e.start_datetime, e.end_datetime, e.status,
                NOW() AS db_now,
                (SELECT COUNT(*) FROM candidates c WHERE c.election_id = e.id) AS candidate_count,
                ve.id AS eligibility_id,
                ve.has_voted,
                ve.voted_at
         FROM elections e
         LEFT JOIN voter_eligibility ve
             ON ve.election_id = e.id AND ve.user_id = :user_id
         WHERE e.status <> 'draft'
         ORDER BY
             CASE e.status
                 WHEN 'active' THEN 1
                 WHEN 'scheduled' THEN 2
                 WHEN 'completed' THEN 3
                 WHEN 'published' THEN 4
                 ELSE 5
             END,
             e.start_datetime ASC"
    );
    $elStmt->execute([':user_id' => $sessionUser['id']]);
    $elections = $elStmt->fetchAll();
} catch (Throwable $e) {
    error_log('[CampusVote Student Dashboard Error] ' . $e->getMessage());
    $dbError = 'Unable to load elections right now. Please try again later.';
}

/**
 * Computes the student-facing voting status for an election row.
 *
 * @return array{label: string, badge: string, message: string, can_vote: bool}
 */
function resolveStudentElectionState(array $election): array
{
    $hasEligibility = $election['eligibility_id'] !== null;
    $hasVoted       = $hasEligibility && ((int) $election['has_voted'] === 1);
    $status         = (string) $election['status'];
    $dbNow          = (string) $election['db_now'];
    $start          = (string) $election['start_datetime'];
    $end            = (string) $election['end_datetime'];

    if ($hasVoted) {
        return [
            'label'    => 'Already Voted',
            'badge'    => 'badge-navy',
            'message'  => 'Your vote has been recorded.',
            'can_vote' => false,
        ];
    }

    if (!$hasEligibility) {
        return [
            'label'    => 'Not Eligible',
            'badge'    => 'badge-slate',
            'message'  => 'You have not been assigned eligibility for this election.',
            'can_vote' => false,
        ];
    }

    if ($status === 'scheduled' || ($status === 'active' && $dbNow < $start)) {
        return [
            'label'    => 'Upcoming',
            'badge'    => 'badge-amber',
            'message'  => 'Voting has not started yet.',
            'can_vote' => false,
        ];
    }

    if (in_array($status, ['completed', 'published'], true) || ($status === 'active' && $dbNow > $end)) {
        return [
            'label'    => 'Closed',
            'badge'    => 'badge-slate',
            'message'  => 'This election has ended and is no longer accepting votes.',
            'can_vote' => false,
        ];
    }

    if ($status === 'active' && $dbNow >= $start && $dbNow <= $end) {
        return [
            'label'    => 'Eligible',
            'badge'    => 'badge-green',
            'message'  => 'You are eligible to cast your ballot in this election.',
            'can_vote' => true,
        ];
    }

    return [
        'label'    => 'Closed',
        'badge'    => 'badge-slate',
        'message'  => 'This election is not currently accepting votes.',
        'can_vote' => false,
    ];
}

$pageTitle  = 'Student Dashboard – CampusVote';
$activePage = 'dashboard';
$basePath   = '..';

require_once __DIR__ . '/../includes/header.php';
?>

<main class="dashboard-section">
    <div class="container">
        <div class="dashboard-header">
            <div>
                <h1 class="dashboard-title">Welcome, <?= e($profile['full_name']) ?></h1>
                <p class="dashboard-subtitle">Student Voter Dashboard</p>
            </div>
            <div class="admin-header-actions">
                <a href="results.php" class="btn btn-outline btn-sm">Published Results</a>
                <span class="role-badge role-badge-blue">Student</span>
            </div>
        </div>

        <div class="dashboard-grid">
            <article class="info-card">
                <div class="info-label">USN</div>
                <div class="info-value"><?= e($profile['usn']) ?></div>
            </article>

            <article class="info-card">
                <div class="info-label">Email</div>
                <div class="info-value"><?= e($profile['email']) ?></div>
            </article>

            <article class="info-card">
                <div class="info-label">Department</div>
                <div class="info-value">
                    <?= e($profile['department_name']) ?>
                    <?= $profile['department_code'] !== '' ? ' (' . e($profile['department_code']) . ')' : '' ?>
                </div>
            </article>
        </div>

        <?php if ($dbError !== null): ?>
            <div class="alert alert-error" role="alert"><?= e($dbError) ?></div>
        <?php endif; ?>

        <section class="panel-card">
            <div class="panel-header">
                <h2 class="panel-title">Campus Elections</h2>
            </div>

            <?php if (empty($elections)): ?>
                <p class="empty-state">There are no scheduled, active, or completed elections at this time.</p>
            <?php else: ?>
                <div class="election-cards-grid">
                    <?php foreach ($elections as $election): ?>
                        <?php $state = resolveStudentElectionState($election); ?>
                        <article class="election-card">
                            <div class="election-card-top">
                                <div>
                                    <h3 class="election-card-title"><?= e($election['title']) ?></h3>
                                    <p class="form-hint">
                                        Election Status: <strong><?= e(ucfirst($election['status'])) ?></strong>
                                        &middot;
                                        Candidates: <strong><?= e((string) $election['candidate_count']) ?></strong>
                                    </p>
                                </div>
                                <span class="status-badge <?= e($state['badge']) ?>">
                                    <?= e($state['label']) ?>
                                </span>
                            </div>

                            <?php if (!empty($election['description'])): ?>
                                <p class="card-text"><?= e($election['description']) ?></p>
                            <?php endif; ?>

                            <div class="election-meta">
                                <span><strong>Starts:</strong> <?= e($election['start_datetime']) ?></span>
                                <span><strong>Ends:</strong> <?= e($election['end_datetime']) ?></span>
                            </div>

                            <div class="election-card-footer">
                                <p class="form-hint"><?= e($state['message']) ?></p>
                                <?php if ($state['can_vote']): ?>
                                    <a href="vote.php?election_id=<?= e((string) $election['id']) ?>" class="btn btn-primary btn-sm">
                                        Vote Now
                                    </a>
                                <?php elseif ($election['status'] === 'published' && (string) $election['db_now'] > (string) $election['end_datetime']): ?>
                                    <a href="results.php?election_id=<?= e((string) $election['id']) ?>" class="btn btn-outline btn-sm">
                                        View Results
                                    </a>
                                <?php endif; ?>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>
    </div>
</main>

<?php
require_once __DIR__ . '/../includes/footer.php';
?>
