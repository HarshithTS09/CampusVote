<?php
/**
 * CampusVote - Election Results & Publication Helpers
 *
 * Provides aggregate-only SQL result calculations and server-side
 * publication controls. Never queries or exposes individual ballots.
 */

declare(strict_types=1);

require_once __DIR__ . '/audit_helpers.php';

/**
 * Returns aggregate election results for the specified election ID, or null if not found.
 *
 * @return ?array{
 *   election: array,
 *   total_eligible: int,
 *   total_votes_cast: int,
 *   pending_voters: int,
 *   turnout_percentage: float,
 *   candidates: array<int, array{id: int, candidate_name: string, photo: ?string, vote_count: int, percentage: float}>
 * }
 */
function getElectionAggregateResults(PDO $pdo, int $electionId): ?array
{
    if ($electionId <= 0) {
        return null;
    }

    $elStmt = $pdo->prepare(
        'SELECT id, title, description, start_datetime, end_datetime, status, NOW() AS db_now
         FROM elections
         WHERE id = :id
         LIMIT 1'
    );
    $elStmt->execute([':id' => $electionId]);
    $election = $elStmt->fetch();

    if (!$election) {
        return null;
    }

    $eligStmt = $pdo->prepare(
        'SELECT COUNT(*) AS total_eligible
         FROM voter_eligibility
         WHERE election_id = :election_id'
    );
    $eligStmt->execute([':election_id' => $electionId]);
    $totalEligible = (int) $eligStmt->fetchColumn();

    $voteCountStmt = $pdo->prepare(
        'SELECT COUNT(*) FROM votes WHERE election_id = :election_id'
    );
    $voteCountStmt->execute([':election_id' => $electionId]);
    $totalVotesCast = (int) $voteCountStmt->fetchColumn();

    $pendingVoters = max(0, $totalEligible - $totalVotesCast);
    $turnoutPct    = $totalEligible > 0
        ? round(($totalVotesCast / $totalEligible) * 100, 2)
        : 0.0;

    $candStmt = $pdo->prepare(
        'SELECT c.id, c.candidate_name, c.photo, COUNT(v.id) AS vote_count
         FROM candidates c
         LEFT JOIN votes v
             ON v.candidate_id = c.id AND v.election_id = c.election_id
         WHERE c.election_id = :election_id
         GROUP BY c.id, c.candidate_name, c.photo
         ORDER BY vote_count DESC, c.id ASC'
    );
    $candStmt->execute([':election_id' => $electionId]);
    $rows = $candStmt->fetchAll();

    $candidates = [];
    foreach ($rows as $row) {
        $count = (int) $row['vote_count'];
        $pct   = $totalVotesCast > 0
            ? round(($count / $totalVotesCast) * 100, 2)
            : 0.0;

        $candidates[] = [
            'id'             => (int) $row['id'],
            'candidate_name' => (string) $row['candidate_name'],
            'photo'          => $row['photo'] !== null ? (string) $row['photo'] : null,
            'vote_count'     => $count,
            'percentage'     => $pct,
        ];
    }

    return [
        'election'           => $election,
        'total_eligible'     => $totalEligible,
        'total_votes_cast'   => $totalVotesCast,
        'pending_voters'     => $pendingVoters,
        'turnout_percentage' => $turnoutPct,
        'candidates'         => $candidates,
    ];
}

/**
 * Determines whether a student is permitted to view published results for an election.
 * Requires both status === 'published' and current DB time strictly past end_datetime.
 */
function canStudentViewPublishedResults(array $election): bool
{
    return ($election['status'] ?? '') === 'published'
        && isset($election['db_now'], $election['end_datetime'])
        && (string) $election['db_now'] > (string) $election['end_datetime'];
}

/**
 * Publishes an ended, completed election and records an audit log entry.
 *
 * @return array{success: bool, error: ?string}
 */
function publishElectionResults(PDO $pdo, int $electionId, int $adminUserId, ?string $ipAddress = null): array
{
    if ($electionId <= 0 || $adminUserId <= 0) {
        return ['success' => false, 'error' => 'Invalid election or administrator ID.'];
    }

    $elStmt = $pdo->prepare(
        'SELECT id, status, end_datetime, NOW() AS db_now
         FROM elections
         WHERE id = :id
         LIMIT 1'
    );
    $elStmt->execute([':id' => $electionId]);
    $election = $elStmt->fetch();

    if (!$election) {
        return ['success' => false, 'error' => 'Election not found.'];
    }

    if ($election['status'] === 'published') {
        return ['success' => false, 'error' => 'Election results are already published.'];
    }

    if ($election['status'] === 'active') {
        return ['success' => false, 'error' => 'Active elections cannot be published. Complete the election first.'];
    }

    if ($election['status'] !== 'completed') {
        return ['success' => false, 'error' => 'Only completed elections can be published.'];
    }

    if ((string) $election['db_now'] <= (string) $election['end_datetime']) {
        return ['success' => false, 'error' => 'Election results cannot be published before the voting end time.'];
    }

    $updStmt = $pdo->prepare(
        "UPDATE elections
         SET status = 'published'
         WHERE id = :id AND status = 'completed'
         LIMIT 1"
    );
    $updStmt->execute([':id' => $electionId]);

    if ($updStmt->rowCount() !== 1) {
        return ['success' => false, 'error' => 'Unable to publish election results.'];
    }

    recordAdminAuditLog(
        $pdo,
        $adminUserId,
        'results_published',
        'election',
        $electionId,
        'Election results published',
        $ipAddress
    );

    return ['success' => true, 'error' => null];
}
