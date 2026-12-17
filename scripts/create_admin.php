<?php
/**
 * CampusVote - One-Time CLI Script to Create the Initial Administrator
 *
 * Usage (from XAMPP Shell or terminal):
 *   php scripts/create_admin.php
 *
 * Security:
 * - CLI-only: refuses execution over HTTP/web requests.
 * - Prevents duplicate admin creation if an admin account already exists.
 * - Uses interactive prompts and password_hash() with no hardcoded password.
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("Forbidden: This setup script can only be run from the command line.\n");
}

require_once __DIR__ . '/../config/database.php';

/**
 * Reads a trimmed line from STDIN.
 */
function promptLine(string $label): string
{
    fwrite(STDOUT, $label);
    $line = fgets(STDIN);
    return $line === false ? '' : trim($line);
}

try {
    $pdo = getDatabaseConnection();

    // Prevent accidental duplicate admin creation
    $adminCount = (int) $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'admin'")->fetchColumn();
    if ($adminCount > 0) {
        fwrite(STDOUT, "An administrator account already exists ({$adminCount} found). Aborting.\n");
        exit(0);
    }

    fwrite(STDOUT, "=== CampusVote Initial Administrator Setup ===\n\n");

    $fullName = promptLine('Full Name: ');
    if ($fullName === '' || mb_strlen($fullName) < 2 || mb_strlen($fullName) > 120) {
        fwrite(STDERR, "Error: Full name must be between 2 and 120 characters.\n");
        exit(1);
    }

    $email = strtolower(promptLine('Administrator Email: '));
    if ($email === '' || mb_strlen($email) > 191 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        fwrite(STDERR, "Error: Please provide a valid email address.\n");
        exit(1);
    }

    $dupStmt = $pdo->prepare('SELECT id FROM users WHERE email = :email LIMIT 1');
    $dupStmt->execute([':email' => $email]);
    if ($dupStmt->fetch()) {
        fwrite(STDERR, "Error: A user with this email already exists.\n");
        exit(1);
    }

    $password = promptLine('Password (min. 8 characters): ');
    if (strlen($password) < 8) {
        fwrite(STDERR, "Error: Password must be at least 8 characters long.\n");
        exit(1);
    }

    $confirmPassword = promptLine('Confirm Password: ');
    if ($password !== $confirmPassword) {
        fwrite(STDERR, "Error: Passwords do not match.\n");
        exit(1);
    }

    $passwordHash = password_hash($password, PASSWORD_DEFAULT);

    $insertStmt = $pdo->prepare(
        'INSERT INTO users (full_name, usn, email, password_hash, department_id, role, is_active)
         VALUES (:full_name, NULL, :email, :password_hash, NULL, :role, :is_active)'
    );
    $insertStmt->execute([
        ':full_name'     => $fullName,
        ':email'         => $email,
        ':password_hash' => $passwordHash,
        ':role'          => 'admin',
        ':is_active'     => 1,
    ]);

    fwrite(STDOUT, "\nAdministrator account created successfully for {$email}.\n");
    fwrite(STDOUT, "You can now sign in at admin/login.php (or login.php).\n");
} catch (Throwable $e) {
    fwrite(STDERR, "Setup failed: " . $e->getMessage() . "\n");
    exit(1);
}
