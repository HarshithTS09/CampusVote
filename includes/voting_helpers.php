<?php
/**
 * CampusVote - Voting Integrity Helpers
 *
 * Encapsulates transactional anonymous ballot casting with row-level locking.
 */

declare(strict_types=1);

/**
 * Casts one anonymous ballot for an eligible student inside a PDO transaction.
 *
 * Security guarantees:
 * - Locks the student's voter_eligibility row using SELECT ... FOR UPDATE.
 * - Rechecks eligibility, has_voted, election status/window, and candidate ownership.
 * - Inserts an anonymous row into `votes` (no user_id) and marks `has_voted = 1`.
 * - Rolls back on any failure and never returns or logs ballot references or choices.
 *
 * @return array{success: bool, error: ?string}
 */
function castAnonymousBallot(PDO $pdo, int $electionId, int $userId, int $candidateId): array
{
    if ($electionId <= 0 || $userId <= 0 || $candidateId <= 0) {
        return ['success' => false, 'error' => 'Invalid election or candidate selection.'];
    }

    try {
        $pdo->beginTransaction();

        // 1. Lock the student's eligibility record to prevent concurrent double voting
        $eligLockStmt = $pdo->prepare(
            'SELECT id, has_voted
             FROM voter_eligibility
             WHERE election_id = :election_id AND user_id = :user_id
             LIMIT 1
             FOR UPDATE'
        );
        $eligLockStmt->execute([
            ':election_id' => $electionId,
            ':user_id'     => $userId,
        ]);
        $lockedEligibility = $eligLockStmt->fetch();

        if (!$lockedEligibility) {
            $pdo->rollBack();
            return ['success' => false, 'error' => 'You are not eligible to vote in this election.'];
        }

        if ((int) $lockedEligibility['has_voted'] === 1) {
            $pdo->rollBack();
            return ['success' => false, 'error' => 'You have already cast your vote in this election.'];
        }

        // 2. Recheck election status and voting window inside the transaction
        $elStmt = $pdo->prepare(
            'SELECT id, status, start_datetime, end_datetime, NOW() AS db_now
             FROM elections
             WHERE id = :id
             LIMIT 1'
        );
        $elStmt->execute([':id' => $electionId]);
        $lockedElection = $elStmt->fetch();

        if (
            !$lockedElection ||
            $lockedElection['status'] !== 'active' ||
            $lockedElection['db_now'] < $lockedElection['start_datetime'] ||
            $lockedElection['db_now'] > $lockedElection['end_datetime']
        ) {
            $pdo->rollBack();
            return ['success' => false, 'error' => 'This election is not currently open for voting.'];
        }

        // 3. Verify the selected candidate belongs to this election
        $candStmt = $pdo->prepare(
            'SELECT id
             FROM candidates
             WHERE id = :candidate_id AND election_id = :election_id
             LIMIT 1'
        );
        $candStmt->execute([
            ':candidate_id' => $candidateId,
            ':election_id'  => $electionId,
        ]);

        if (!$candStmt->fetch()) {
            $pdo->rollBack();
            return ['success' => false, 'error' => 'Invalid candidate selection for this election.'];
        }

        // 4. Insert anonymous ballot (no user_id stored) and mark participation atomically
        $ballotReference = bin2hex(random_bytes(32));

        $voteInsertStmt = $pdo->prepare(
            'INSERT INTO votes (election_id, candidate_id, anonymous_ballot_reference)
             VALUES (:election_id, :candidate_id, :ballot_ref)'
        );
        $voteInsertStmt->execute([
            ':election_id'  => $electionId,
            ':candidate_id' => $candidateId,
            ':ballot_ref'   => $ballotReference,
        ]);

        $markVotedStmt = $pdo->prepare(
            'UPDATE voter_eligibility
             SET has_voted = 1, voted_at = NOW()
             WHERE id = :id AND has_voted = 0'
        );
        $markVotedStmt->execute([':id' => (int) $lockedEligibility['id']]);

        if ($markVotedStmt->rowCount() !== 1) {
            $pdo->rollBack();
            return ['success' => false, 'error' => 'Your vote could not be recorded because participation was already marked.'];
        }

        $pdo->commit();
        return ['success' => true, 'error' => null];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('[CampusVote Vote Submission Error] Election ID ' . $electionId . ': ' . $e->getMessage());
        return ['success' => false, 'error' => 'Unable to record your vote right now. Please try again.'];
    }
}
