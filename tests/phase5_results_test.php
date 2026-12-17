<?php
/**
 * CampusVote - Phase 5 Automated Results & Publication Test Suite (CLI Only)
 *
 * Uses an isolated temporary database (`campusvote_results_test_*`) and drops
 * it in `finally`. Never modifies or truncates the real `campusvote` database.
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("Forbidden: CLI only.\n");
}

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/results_helpers.php';

$passed = 0;
$failed = 0;

function assertResult(bool $condition, string $name): void
{
    global $passed, $failed;
    if ($condition) {
        $passed++;
        fwrite(STDOUT, "[PASS] {$name}\n");
    } else {
        $failed++;
        fwrite(STDERR, "[FAIL] {$name}\n");
    }
}

$testDbName = 'campusvote_results_test_' . bin2hex(random_bytes(4));
$rootPdo = null;

try {
    $rootPdo = new PDO(
        'mysql:host=' . DB_HOST . ';charset=' . DB_CHARSET,
        DB_USER,
        DB_PASS,
        [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]
    );

    $baseSchema = file_get_contents(__DIR__ . '/../database/campusvote.sql');
    $mig002     = file_get_contents(__DIR__ . '/../database/migrations/002_add_audit_logs.sql');
    if ($baseSchema === false || $mig002 === false) {
        throw new RuntimeException('Unable to read schema or migration 002.');
    }

    $combinedSql = str_replace('`campusvote`', '`' . $testDbName . '`', $baseSchema . "\n" . $mig002);
    $rootPdo->exec($combinedSql);

    $testPdo = new PDO(
        'mysql:host=' . DB_HOST . ';dbname=' . $testDbName . ';charset=' . DB_CHARSET,
        DB_USER,
        DB_PASS,
        [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]
    );

    // Seed users
    $hash = password_hash('TestPass123456', PASSWORD_DEFAULT);
    $insUser = $testPdo->prepare('INSERT INTO users (full_name, usn, email, password_hash, department_id, role, is_active) VALUES (?, ?, ?, ?, NULL, ?, 1)');
    $insUser->execute(['Admin One', null, 'admin@res.local', $hash, 'admin']);
    $adminId = (int) $testPdo->lastInsertId();

    $studentIds = [];
    for ($i = 1; $i <= 4; $i++) {
        $insUser->execute(["Student {$i}", "1TS26CS00{$i}", "stu{$i}@res.local", $hash, 'student']);
        $studentIds[] = (int) $testPdo->lastInsertId();
    }

    // Create elections using MySQL NOW()
    $insEl = $testPdo->prepare(
        'INSERT INTO elections (title, start_datetime, end_datetime, status, created_by)
         VALUES (?, DATE_ADD(NOW(), INTERVAL ? SECOND), DATE_ADD(NOW(), INTERVAL ? SECOND), ?, ?)'
    );

    // 1. Active election (currently running)
    $insEl->execute(['Active Election', -3600, 3600, 'active', $adminId]);
    $activeId = (int) $testPdo->lastInsertId();

    // 2. Completed & ended election (ready to publish)
    $insEl->execute(['Completed Ended Election', -7200, -60, 'completed', $adminId]);
    $completedEndedId = (int) $testPdo->lastInsertId();

    // 3. Completed but end_datetime still in future (cannot publish yet)
    $insEl->execute(['Completed Future End Election', -3600, 3600, 'completed', $adminId]);
    $completedFutureId = (int) $testPdo->lastInsertId();

    // 4. Zero-vote election
    $insEl->execute(['Zero Vote Election', -7200, -60, 'completed', $adminId]);
    $zeroVoteId = (int) $testPdo->lastInsertId();

    // Candidates
    $insCand = $testPdo->prepare('INSERT INTO candidates (election_id, candidate_name) VALUES (?, ?)');
    $insCand->execute([$activeId, 'Alice']);
    $candActiveA = (int) $testPdo->lastInsertId();
    $insCand->execute([$activeId, 'Bob']);
    $candActiveB = (int) $testPdo->lastInsertId();

    $insCand->execute([$completedEndedId, 'Carol']);
    $candEndedA = (int) $testPdo->lastInsertId();
    $insCand->execute([$completedEndedId, 'Dave']);
    $candEndedB = (int) $testPdo->lastInsertId();

    $insCand->execute([$zeroVoteId, 'Eve']);

    // Eligibility: 4 students eligible for Active Election, 4 for Completed Ended
    $insElig = $testPdo->prepare('INSERT INTO voter_eligibility (election_id, user_id, has_voted) VALUES (?, ?, ?)');
    foreach ($studentIds as $idx => $sid) {
        $insElig->execute([$activeId, $sid, $idx < 3 ? 1 : 0]);
        $insElig->execute([$completedEndedId, $sid, $idx < 2 ? 1 : 0]);
    }

    // Votes: 3 votes in Active (2 Alice, 1 Bob -> 66.67% / 33.33%, turnout 75%, pending 1)
    //        2 votes in Completed Ended (2 Carol, 0 Dave -> 100% / 0%, turnout 50%, pending 2)
    $insVote = $testPdo->prepare('INSERT INTO votes (election_id, candidate_id, anonymous_ballot_reference) VALUES (?, ?, ?)');
    $insVote->execute([$activeId, $candActiveA, bin2hex(random_bytes(32))]);
    $insVote->execute([$activeId, $candActiveA, bin2hex(random_bytes(32))]);
    $insVote->execute([$activeId, $candActiveB, bin2hex(random_bytes(32))]);

    $insVote->execute([$completedEndedId, $candEndedA, bin2hex(random_bytes(32))]);
    $insVote->execute([$completedEndedId, $candEndedA, bin2hex(random_bytes(32))]);

    // Test 1: Admin can see active election aggregate results & calculations are accurate
    $activeRes = getElectionAggregateResults($testPdo, $activeId);
    assertResult(
        $activeRes !== null &&
        $activeRes['total_eligible'] === 4 &&
        $activeRes['total_votes_cast'] === 3 &&
        $activeRes['pending_voters'] === 1 &&
        $activeRes['turnout_percentage'] === 75.0 &&
        $activeRes['candidates'][0]['candidate_name'] === 'Alice' &&
        $activeRes['candidates'][0]['vote_count'] === 2 &&
        $activeRes['candidates'][0]['percentage'] === 66.67 &&
        $activeRes['candidates'][1]['vote_count'] === 1 &&
        $activeRes['candidates'][1]['percentage'] === 33.33,
        'Admin Live Results: Accurate counts, percentages, turnout (75%), and pending (1)'
    );

    // Test 2: Cross-election isolation (Completed Ended has 2 votes, not 5)
    $endedRes = getElectionAggregateResults($testPdo, $completedEndedId);
    assertResult(
        $endedRes !== null &&
        $endedRes['total_votes_cast'] === 2 &&
        $endedRes['pending_voters'] === 2 &&
        $endedRes['turnout_percentage'] === 50.0,
        'Isolation: Votes from Active election do not leak into Completed election'
    );

    // Test 3: Zero-vote & zero-eligible election handled safely without division by zero
    $zeroRes = getElectionAggregateResults($testPdo, $zeroVoteId);
    assertResult(
        $zeroRes !== null &&
        $zeroRes['total_eligible'] === 0 &&
        $zeroRes['total_votes_cast'] === 0 &&
        $zeroRes['pending_voters'] === 0 &&
        $zeroRes['turnout_percentage'] === 0.0 &&
        $zeroRes['candidates'][0]['percentage'] === 0.0,
        'Zero-Vote Handling: Safe 0.0% turnout and candidate share without division by zero'
    );

    // Test 4: Student cannot see active or completed-unpublished results
    assertResult(
        canStudentViewPublishedResults($activeRes['election']) === false &&
        canStudentViewPublishedResults($endedRes['election']) === false,
        'Student Access: Active and unpublished completed elections are blocked'
    );

    // Test 5: Active election and future-end completed election cannot be published
    $pubActive = publishElectionResults($testPdo, $activeId, $adminId, '127.0.0.1');
    $pubFuture = publishElectionResults($testPdo, $completedFutureId, $adminId, '127.0.0.1');
    assertResult(
        $pubActive['success'] === false && $pubFuture['success'] === false,
        'Publication Guard: Active and not-yet-ended elections cannot be published'
    );

    // Test 6: Completed & ended election publishes cleanly and logs audit entry
    $pubOk = publishElectionResults($testPdo, $completedEndedId, $adminId, '127.0.0.1');
    assertResult($pubOk['success'] === true, 'Publication: Completed ended election publishes successfully');

    // Test 7: Duplicate publication rejected
    $pubDup = publishElectionResults($testPdo, $completedEndedId, $adminId, '127.0.0.1');
    assertResult($pubDup['success'] === false, 'Publication Guard: Duplicate publication rejected');

    // Test 8: Student can now view published results
    $publishedRes = getElectionAggregateResults($testPdo, $completedEndedId);
    assertResult(
        $publishedRes !== null && canStudentViewPublishedResults($publishedRes['election']) === true,
        'Student Access: Published ended election is viewable by students'
    );

    // Test 9: Audit log recorded `results_published`
    $auditRow = $testPdo->query("SELECT * FROM audit_logs WHERE action = 'results_published' AND entity_id = {$completedEndedId} LIMIT 1")->fetch();
    assertResult(
        $auditRow !== false && (int) $auditRow['admin_user_id'] === $adminId,
        'Audit Log: results_published recorded with correct admin_user_id and entity_id'
    );

    // Test 10: Verify role & CSRF guards in endpoints
    $adminIdxSrc  = file_get_contents(__DIR__ . '/../admin/results/index.php');
    $adminViewSrc = file_get_contents(__DIR__ . '/../admin/results/view.php');
    $pubSrc       = file_get_contents(__DIR__ . '/../admin/results/publish.php');
    $stuResSrc    = file_get_contents(__DIR__ . '/../student/results.php');

    assertResult(
        is_string($adminIdxSrc) && str_contains($adminIdxSrc, "requireRole('admin'") &&
        is_string($adminViewSrc) && str_contains($adminViewSrc, "requireRole('admin'"),
        'Access Control: Admin results pages enforce requireRole(\'admin\')'
    );
    assertResult(
        is_string($pubSrc) && str_contains($pubSrc, "requireRole('admin'") && str_contains($pubSrc, 'verifyCsrfToken'),
        'Publication Security: publish.php enforces admin role and CSRF validation'
    );
    assertResult(
        is_string($stuResSrc) && str_contains($stuResSrc, "requireRole('student'") && str_contains($stuResSrc, 'canStudentViewPublishedResults'),
        'Student Results Security: student/results.php enforces student role and publication gate'
    );
} catch (Throwable $e) {
    $failed++;
    fwrite(STDERR, "[FAIL] Phase 5 test exception: " . $e->getMessage() . "\n");
} finally {
    if ($rootPdo instanceof PDO) {
        @$rootPdo->exec("DROP DATABASE IF EXISTS `{$testDbName}`");
    }
}

fwrite(STDOUT, "\nPhase 5 Summary: {$passed} passed, {$failed} failed.\n");
exit($failed > 0 ? 1 : 0);
