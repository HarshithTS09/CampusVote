<?php
/**
 * CampusVote - Phase 4 Automated Audit Logging & Security Test Suite (CLI Only)
 *
 * Uses an isolated temporary database (`campusvote_audit_test_*`) and drops it
 * in `finally`. Never modifies or truncates the real `campusvote` database.
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("Forbidden: CLI only.\n");
}

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/audit_helpers.php';

$passed = 0;
$failed = 0;

function assertAudit(bool $condition, string $name): void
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

$testDbName = 'campusvote_audit_test_' . bin2hex(random_bytes(4));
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

    // Seed an admin user
    $hash = password_hash('AdminPass123456', PASSWORD_DEFAULT);
    $insAdmin = $testPdo->prepare("INSERT INTO users (full_name, usn, email, password_hash, department_id, role, is_active) VALUES ('Test Admin', NULL, 'admin@audit.local', ?, NULL, 'admin', 1)");
    $insAdmin->execute([$hash]);
    $adminId = (int) $testPdo->lastInsertId();

    // 1. Audit record creation & correct admin ID / action / entity / IP
    $ok = recordAdminAuditLog($testPdo, $adminId, 'election_created', 'election', 42, 'Status: draft', '127.0.0.1');
    assertAudit($ok === true, 'Audit: recordAdminAuditLog returns true on valid input');

    $row = $testPdo->query('SELECT * FROM audit_logs ORDER BY id DESC LIMIT 1')->fetch();
    assertAudit(
        $row !== false &&
        (int) $row['admin_user_id'] === $adminId &&
        $row['action'] === 'election_created' &&
        $row['entity_type'] === 'election' &&
        (int) $row['entity_id'] === 42 &&
        $row['ip_address'] === '127.0.0.1',
        'Audit: Admin ID, action, entity_type, entity_id, and IP recorded accurately'
    );

    // 2. Invalid or missing audit data handled safely without throwing
    $bad1 = recordAdminAuditLog($testPdo, $adminId, '', 'election', 1);
    $bad2 = recordAdminAuditLog($testPdo, $adminId, 'election_updated', '', 1);
    $badIp = recordAdminAuditLog($testPdo, $adminId, 'admin_login_success', 'auth', $adminId, 'Signed in', 'not-an-ip');
    assertAudit($bad1 === false && $bad2 === false, 'Audit: Empty action or entity_type rejected safely');
    assertAudit($badIp === true, 'Audit: Invalid IP sanitized to NULL without failing');

    $sanitizedRow = $testPdo->query('SELECT ip_address FROM audit_logs ORDER BY id DESC LIMIT 1')->fetch();
    assertAudit($sanitizedRow !== false && $sanitizedRow['ip_address'] === null, 'Audit: Invalid IP stored as NULL');

    // 3. Schema check: no password, token, ballot reference, or candidate choice columns
    $cols = $testPdo->query('SHOW COLUMNS FROM audit_logs')->fetchAll(PDO::FETCH_COLUMN);
    $forbidden = ['password', 'password_hash', 'session_id', 'csrf_token', 'anonymous_ballot_reference', 'candidate_id'];
    $hasForbidden = count(array_intersect($cols, $forbidden)) > 0;
    assertAudit(!$hasForbidden, 'Audit Schema: No password, token, ballot reference, or candidate choice columns');

    // 4. Student access denied on admin/audit_logs.php (verify role guard present & no edit/delete)
    $auditPageSrc = file_get_contents(__DIR__ . '/../admin/audit_logs.php');
    assertAudit(
        is_string($auditPageSrc) && str_contains($auditPageSrc, "requireRole('admin'"),
        'Access Control: admin/audit_logs.php enforces requireRole(\'admin\')'
    );
    assertAudit(
        is_string($auditPageSrc) && !preg_match('/\b(UPDATE|DELETE)\s+(FROM\s+)?audit_logs\b/i', $auditPageSrc),
        'Immutability: admin/audit_logs.php contains no UPDATE or DELETE on audit_logs'
    );
} catch (Throwable $e) {
    $failed++;
    fwrite(STDERR, "[FAIL] Phase 4 test exception: " . $e->getMessage() . "\n");
} finally {
    if ($rootPdo instanceof PDO) {
        @$rootPdo->exec("DROP DATABASE IF EXISTS `{$testDbName}`");
    }
}

fwrite(STDOUT, "\nPhase 4 Summary: {$passed} passed, {$failed} failed.\n");
exit($failed > 0 ? 1 : 0);
