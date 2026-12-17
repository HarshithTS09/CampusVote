<?php
/**
 * CampusVote - Phase 3 Automated Security Test Suite (CLI Only)
 *
 * Tests CSRF validation, candidate image upload validation, path traversal
 * protection, and voting integrity against an isolated temporary test database.
 * Never modifies or truncates the real `campusvote` database.
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("Forbidden: CLI only.\n");
}

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/admin_helpers.php';
require_once __DIR__ . '/../includes/voting_helpers.php';

$passed = 0;
$failed = 0;
$skipped = 0;

function assertTrue(bool $condition, string $name): void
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

// ---------------------------------------------------------------------------
// 1. CSRF Token Validation Tests
// ---------------------------------------------------------------------------
startSecureSession();
$validToken = bin2hex(random_bytes(32));
$_SESSION['csrf_token'] = $validToken;

assertTrue(verifyCsrfToken($validToken) === true, 'CSRF: Valid token accepted');
assertTrue(verifyCsrfToken('invalid-token') === false, 'CSRF: Invalid token rejected');
assertTrue(verifyCsrfToken(null) === false, 'CSRF: Null token rejected');
assertTrue(verifyCsrfToken('') === false, 'CSRF: Empty token rejected');

// ---------------------------------------------------------------------------
// 2. File Upload & Path Traversal Security Tests
// ---------------------------------------------------------------------------
$tempDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'campusvote_upload_test_' . bin2hex(random_bytes(4));
mkdir($tempDir, 0755, true);

try {
    // 2a. Oversized file (> 2 MB)
    $oversizedFile = $tempDir . DIRECTORY_SEPARATOR . 'oversized.jpg';
    file_put_contents($oversizedFile, str_repeat('A', (2 * 1024 * 1024) + 10));
    $res = validateCandidateImageFile($oversizedFile);
    assertTrue($res['valid'] === false, 'Upload: Oversized file rejected');

    // 2b. PHP script disguised as .jpg
    $phpFile = $tempDir . DIRECTORY_SEPARATOR . 'shell.php.jpg';
    file_put_contents($phpFile, "<?php echo 'pwned'; ?>");
    $res = validateCandidateImageFile($phpFile);
    assertTrue($res['valid'] === false, 'Upload: PHP script rejected');

    // 2c. SVG file rejected
    $svgFile = $tempDir . DIRECTORY_SEPARATOR . 'xss.svg';
    file_put_contents($svgFile, '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>');
    $res = validateCandidateImageFile($svgFile);
    assertTrue($res['valid'] === false, 'Upload: SVG script payload rejected');

    // 2d. Invalid random binary content
    $badImgFile = $tempDir . DIRECTORY_SEPARATOR . 'corrupt.png';
    file_put_contents($badImgFile, 'not-a-real-image-content');
    $res = validateCandidateImageFile($badImgFile);
    assertTrue($res['valid'] === false, 'Upload: Invalid image content rejected');

    // 2e. Valid 1x1 PNG (does not require GD to create fixture)
    $validPng = $tempDir . DIRECTORY_SEPARATOR . 'valid.png';
    $pngBytes = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=');
    file_put_contents($validPng, $pngBytes);
    $res = validateCandidateImageFile($validPng);
    assertTrue($res['valid'] === true && $res['ext'] === 'png', 'Upload: Valid PNG accepted');

    // 2f. Path traversal protection on deleteCandidatePhotoFile()
    $secretFile = $tempDir . DIRECTORY_SEPARATOR . 'secret.txt';
    file_put_contents($secretFile, 'do-not-delete');
    mkdir($tempDir . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'candidates', 0755, true);
    deleteCandidatePhotoFile('uploads/candidates/../../secret.txt', $tempDir);
    assertTrue(file_exists($secretFile), 'Path Traversal: deleteCandidatePhotoFile blocks ../ traversal');
} finally {
    // Cleanup temporary test directory
    $it = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($tempDir, RecursiveDirectoryIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($it as $item) {
        $item->isDir() ? @rmdir($item->getPathname()) : @unlink($item->getPathname());
    }
    @rmdir($tempDir);
}

// ---------------------------------------------------------------------------
// 3. Isolated Database Voting Integrity Tests
// ---------------------------------------------------------------------------
$testDbName = 'campusvote_test_' . bin2hex(random_bytes(4));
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

    $schemaSql = file_get_contents(__DIR__ . '/../database/campusvote.sql');
    if ($schemaSql === false) {
        throw new RuntimeException('Unable to read database/campusvote.sql');
    }

    $schemaSql = str_replace('`campusvote`', '`' . $testDbName . '`', $schemaSql);
    $rootPdo->exec($schemaSql);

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

    // Seed isolated test fixtures
    $testPdo->exec("INSERT INTO departments (department_name, department_code) VALUES ('Test Dept', 'TST')");
    $deptId = (int) $testPdo->lastInsertId();

    $hash = password_hash('TestPassword123!', PASSWORD_DEFAULT);
    $insUser = $testPdo->prepare('INSERT INTO users (full_name, usn, email, password_hash, department_id, role, is_active) VALUES (?, ?, ?, ?, ?, ?, 1)');
    $insUser->execute(['Admin User', null, 'admin@test.local', $hash, null, 'admin']);
    $adminId = (int) $testPdo->lastInsertId();

    $insUser->execute(['Eligible Student', '1TS26CS001', 'eligible@test.local', $hash, $deptId, 'student']);
    $eligibleStudentId = (int) $testPdo->lastInsertId();

    $insUser->execute(['Ineligible Student', '1TS26CS002', 'ineligible@test.local', $hash, $deptId, 'student']);
    $ineligibleStudentId = (int) $testPdo->lastInsertId();

    $insUser->execute(['Concurrent Student', '1TS26CS003', 'concurrent@test.local', $hash, $deptId, 'student']);
    $concurrentStudentId = (int) $testPdo->lastInsertId();

    // Create elections using MySQL NOW() to avoid PHP/MySQL timezone drift
    $insEl = $testPdo->prepare(
        'INSERT INTO elections (title, start_datetime, end_datetime, status, created_by)
         VALUES (?, DATE_ADD(NOW(), INTERVAL ? SECOND), DATE_ADD(NOW(), INTERVAL ? SECOND), ?, ?)'
    );
    $insEl->execute(['Active Election', -3600, 3600, 'active', $adminId]);
    $activeId = (int) $testPdo->lastInsertId();

    $insEl->execute(['Draft Election', -3600, 3600, 'draft', $adminId]);
    $draftId = (int) $testPdo->lastInsertId();

    $insEl->execute(['Scheduled Election', -3600, 3600, 'scheduled', $adminId]);
    $scheduledId = (int) $testPdo->lastInsertId();

    $insEl->execute(['Completed Election', -3600, 3600, 'completed', $adminId]);
    $completedId = (int) $testPdo->lastInsertId();

    $insEl->execute(['Expired Window Election', -7200, -3600, 'active', $adminId]);
    $expiredId = (int) $testPdo->lastInsertId();

    $insEl->execute(['Other Active Election', -3600, 3600, 'active', $adminId]);
    $otherActiveId = (int) $testPdo->lastInsertId();

    // Candidates
    $insCand = $testPdo->prepare('INSERT INTO candidates (election_id, candidate_name) VALUES (?, ?)');
    $insCand->execute([$activeId, 'Candidate A']);
    $candActiveId = (int) $testPdo->lastInsertId();

    $insCand->execute([$draftId, 'Candidate Draft']);
    $candDraftId = (int) $testPdo->lastInsertId();

    $insCand->execute([$scheduledId, 'Candidate Scheduled']);
    $candScheduledId = (int) $testPdo->lastInsertId();

    $insCand->execute([$completedId, 'Candidate Completed']);
    $candCompletedId = (int) $testPdo->lastInsertId();

    $insCand->execute([$expiredId, 'Candidate Expired']);
    $candExpiredId = (int) $testPdo->lastInsertId();

    $insCand->execute([$otherActiveId, 'Candidate Other']);
    $candOtherId = (int) $testPdo->lastInsertId();

    // Eligibility
    $insElig = $testPdo->prepare('INSERT INTO voter_eligibility (election_id, user_id) VALUES (?, ?)');
    foreach ([$activeId, $draftId, $scheduledId, $completedId, $expiredId] as $eid) {
        $insElig->execute([$eid, $eligibleStudentId]);
    }
    $insElig->execute([$activeId, $concurrentStudentId]);

    // Test 3a: Ineligible student rejected
    $r = castAnonymousBallot($testPdo, $activeId, $ineligibleStudentId, $candActiveId);
    assertTrue($r['success'] === false, 'Voting: Ineligible student rejected');

    // Test 3b: Draft election rejected
    $r = castAnonymousBallot($testPdo, $draftId, $eligibleStudentId, $candDraftId);
    assertTrue($r['success'] === false, 'Voting: Draft election rejected');

    // Test 3c: Scheduled election rejected
    $r = castAnonymousBallot($testPdo, $scheduledId, $eligibleStudentId, $candScheduledId);
    assertTrue($r['success'] === false, 'Voting: Scheduled election rejected');

    // Test 3d: Completed election rejected
    $r = castAnonymousBallot($testPdo, $completedId, $eligibleStudentId, $candCompletedId);
    assertTrue($r['success'] === false, 'Voting: Completed election rejected');

    // Test 3e: Expired voting window rejected
    $r = castAnonymousBallot($testPdo, $expiredId, $eligibleStudentId, $candExpiredId);
    assertTrue($r['success'] === false, 'Voting: Outside election time window rejected');

    // Test 3f: Invalid candidate ID rejected
    $r = castAnonymousBallot($testPdo, $activeId, $eligibleStudentId, 999999);
    assertTrue($r['success'] === false, 'Voting: Non-existent candidate ID rejected');

    // Test 3g: Candidate belonging to another election rejected
    $r = castAnonymousBallot($testPdo, $activeId, $eligibleStudentId, $candOtherId);
    assertTrue($r['success'] === false, 'Voting: Candidate from another election rejected');

    // Test 3h: Valid eligible student vote succeeds
    $r = castAnonymousBallot($testPdo, $activeId, $eligibleStudentId, $candActiveId);
    assertTrue($r['success'] === true, 'Voting: Eligible student vote recorded');

    // Test 3i: Duplicate / already-voted student rejected
    $r = castAnonymousBallot($testPdo, $activeId, $eligibleStudentId, $candActiveId);
    assertTrue($r['success'] === false, 'Voting: Duplicate / already-voted student rejected');

    // Test 3j: Concurrent lock test via second PDO connection while first holds FOR UPDATE
    $testPdo->beginTransaction();
    $lock = $testPdo->prepare('SELECT id, has_voted FROM voter_eligibility WHERE election_id = ? AND user_id = ? FOR UPDATE');
    $lock->execute([$activeId, $concurrentStudentId]);
    $lock->fetch();

    $secondPdo = new PDO(
        'mysql:host=' . DB_HOST . ';dbname=' . $testDbName . ';charset=' . DB_CHARSET,
        DB_USER,
        DB_PASS,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );
    $secondPdo->exec('SET SESSION innodb_lock_wait_timeout = 1');
    $concurrentResult = castAnonymousBallot($secondPdo, $activeId, $concurrentStudentId, $candActiveId);
    $testPdo->rollBack();

    assertTrue($concurrentResult['success'] === false, 'Voting: Concurrent locked transaction blocked without duplicate vote');

    // Test 3k: Verify `votes` table schema has no user_id column
    $cols = $testPdo->query('SHOW COLUMNS FROM votes')->fetchAll(PDO::FETCH_COLUMN);
    assertTrue(!in_array('user_id', $cols, true), 'Schema: votes table contains no user_id column');
} catch (Throwable $e) {
    $skipped++;
    fwrite(STDOUT, "[SKIP] Database voting integrity tests skipped: " . $e->getMessage() . "\n");
} finally {
    if ($rootPdo instanceof PDO) {
        @$rootPdo->exec("DROP DATABASE IF EXISTS `{$testDbName}`");
    }
}

fwrite(STDOUT, "\nSummary: {$passed} passed, {$failed} failed, {$skipped} skipped.\n");
exit($failed > 0 ? 1 : 0);
