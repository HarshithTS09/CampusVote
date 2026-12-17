<?php
/**
 * CampusVote - Delete Candidate Handler (POST-only)
 */

declare(strict_types=1);

require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/admin_helpers.php';
require_once __DIR__ . '/../../includes/audit_helpers.php';
require_once __DIR__ . '/../../config/database.php';

requireRole('admin', '../..');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('index.php');
}

$submittedToken = $_POST['csrf_token'] ?? null;
if (!verifyCsrfToken(is_string($submittedToken) ? $submittedToken : null)) {
    redirect('index.php?error=csrf');
}

$candidateId = filter_var($_POST['candidate_id'] ?? '', FILTER_VALIDATE_INT);
if ($candidateId === false || $candidateId <= 0) {
    redirect('index.php');
}

try {
    $pdo = getDatabaseConnection();

    $stmt = $pdo->prepare(
        'SELECT c.id, c.election_id, c.photo, e.status AS election_status,
                (SELECT COUNT(*) FROM votes v WHERE v.election_id = e.id) AS election_vote_count,
                (SELECT COUNT(*) FROM votes v2 WHERE v2.candidate_id = c.id) AS candidate_vote_count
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

    $electionId = (int) $candidate['election_id'];

    if ((int) $candidate['candidate_vote_count'] > 0) {
        redirect('index.php?election_id=' . $electionId . '&error=votes');
    }

    if (isElectionLocked(['status' => $candidate['election_status']], (int) $candidate['election_vote_count'])) {
        redirect('index.php?election_id=' . $electionId . '&error=locked');
    }

    $delStmt = $pdo->prepare('DELETE FROM candidates WHERE id = :id');
    $delStmt->execute([':id' => $candidateId]);

    if (!empty($candidate['photo'])) {
        deleteCandidatePhotoFile((string) $candidate['photo'], dirname(__DIR__, 2));
    }

    $adminUser = currentUser();
    recordAdminAuditLog(
        $pdo,
        (int) $adminUser['id'],
        'candidate_deleted',
        'candidate',
        (int) $candidateId,
        'Election ID: ' . $electionId
    );

    redirect('index.php?election_id=' . $electionId . '&deleted=1');
} catch (Throwable $e) {
    error_log('[CampusVote Delete Candidate Error] ' . $e->getMessage());
    redirect('index.php?error=server');
}
