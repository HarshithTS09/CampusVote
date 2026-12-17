<?php
/**
 * CampusVote - CLI-Only Administrator Password Reset Script
 *
 * Usage (from XAMPP Shell or terminal):
 *   C:\xampp\php\php.exe scripts/reset_admin_password.php
 *
 * Security:
 * - CLI-only: rejects execution over HTTP/web requests.
 * - Updates only an existing user with role = 'admin'.
 * - Uses hidden terminal input where supported and never prints or logs passwords.
 * - Requires at least 12 characters and hashes with password_hash(..., PASSWORD_DEFAULT).
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("Forbidden: This script can only be run from the command line.\n");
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

/**
 * Reads a password interactively without echoing characters when supported.
 */
function promptHiddenPassword(string $label): string
{
    fwrite(STDOUT, $label);

    $isTty = function_exists('stream_isatty') && stream_isatty(STDIN);

    if ($isTty && PHP_OS_FAMILY === 'Windows') {
        $psCommand = 'powershell -NoProfile -Command "$p = Read-Host -AsSecureString; '
            . '$b = [Runtime.InteropServices.Marshal]::SecureStringToBSTR($p); '
            . 'try { [Runtime.InteropServices.Marshal]::PtrToStringAuto($b) } '
            . 'finally { [Runtime.InteropServices.Marshal]::ZeroFreeBSTR($b) }"';

        $output = [];
        $exitCode = 1;
        @exec($psCommand, $output, $exitCode);
        fwrite(STDOUT, PHP_EOL);

        if ($exitCode === 0 && isset($output[0])) {
            return rtrim((string) $output[0], "\r\n");
        }
    } elseif ($isTty && PHP_OS_FAMILY !== 'Windows') {
        @system('stty -echo');
        $line = fgets(STDIN);
        @system('stty echo');
        fwrite(STDOUT, PHP_EOL);
        return $line === false ? '' : rtrim($line, "\r\n");
    }

    // Fallback when terminal echo suppression is unavailable
    $line = fgets(STDIN);
    return $line === false ? '' : rtrim($line, "\r\n");
}

try {
    $pdo = getDatabaseConnection();

    fwrite(STDOUT, "=== CampusVote Administrator Password Reset ===\n\n");

    $email = strtolower(promptLine('Administrator Email: '));
    if ($email === '' || mb_strlen($email) > 191 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        fwrite(STDERR, "Error: Please enter a valid administrator email address.\n");
        exit(1);
    }

    $lookupStmt = $pdo->prepare(
        "SELECT id, email FROM users WHERE email = :email AND role = 'admin' LIMIT 1"
    );
    $lookupStmt->execute([':email' => $email]);
    $admin = $lookupStmt->fetch();

    if (!$admin) {
        fwrite(STDERR, "Error: No administrator account found for that email address.\n");
        exit(1);
    }

    $newPassword = promptHiddenPassword('New Password (min. 12 characters): ');
    if (strlen($newPassword) < 12) {
        fwrite(STDERR, "Error: Password must be at least 12 characters long.\n");
        exit(1);
    }

    $confirmPassword = promptHiddenPassword('Confirm New Password: ');
    if (!hash_equals($newPassword, $confirmPassword)) {
        fwrite(STDERR, "Error: Passwords do not match.\n");
        exit(1);
    }

    $passwordHash = password_hash($newPassword, PASSWORD_DEFAULT);

    // Clear plaintext variables from memory
    $newPassword     = '';
    $confirmPassword = '';

    $updateStmt = $pdo->prepare(
        "UPDATE users SET password_hash = :password_hash WHERE id = :id AND role = 'admin' LIMIT 1"
    );
    $updateStmt->execute([
        ':password_hash' => $passwordHash,
        ':id'            => (int) $admin['id'],
    ]);

    if ($updateStmt->rowCount() === 0) {
        // Note: rowCount() is 1 because password_hash() uses a random salt
        fwrite(STDERR, "Error: Administrator password could not be updated.\n");
        exit(1);
    }

    fwrite(STDOUT, "\nSuccess: Administrator password updated for {$admin['email']}.\n");
    exit(0);
} catch (Throwable $e) {
    error_log('[CampusVote Admin Password Reset Error] ' . $e->getMessage());
    fwrite(STDERR, "Error: Unable to reset administrator password. Check database connectivity and try again.\n");
    exit(1);
}
