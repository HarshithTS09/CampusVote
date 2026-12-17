<?php
/**
 * CampusVote - Authentication, Session, Rate-Limiting & Authorization Helpers
 *
 * Provides hardened PHP session management, 30-minute idle timeout,
 * live database role/active-status revalidation, CSRF protection,
 * and login rate-limiting helpers.
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';

const SESSION_IDLE_TIMEOUT = 1800; // 30 minutes
const LOGIN_MAX_ATTEMPTS   = 5;
const LOGIN_WINDOW_MINUTES = 15;

/**
 * Starts a PHP session with hardened cookie settings and enforces idle timeout.
 */
function startSecureSession(): void
{
    ini_set('display_errors', '0');
    ini_set('display_startup_errors', '0');
    ini_set('log_errors', '1');

    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    $isHttps = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';

    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');

    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'domain'   => '',
        'secure'   => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);

    session_start();

    // Enforce 30-minute idle timeout for authenticated sessions
    if (
        isset($_SESSION['user_id'], $_SESSION['last_activity']) &&
        (time() - (int) $_SESSION['last_activity']) > SESSION_IDLE_TIMEOUT
    ) {
        logoutUserSession();
        session_start();
        $_SESSION['session_timed_out'] = true;
        return;
    }

    $_SESSION['last_activity'] = time();
}

/**
 * Escapes text for safe HTML output.
 */
function e(?string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

/**
 * Returns the active CSRF token, generating one if absent.
 */
function generateCsrfToken(): string
{
    startSecureSession();

    if (empty($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['csrf_token'];
}

/**
 * Verifies a submitted CSRF token against the session token.
 */
function verifyCsrfToken(?string $submittedToken): bool
{
    startSecureSession();

    if (
        empty($_SESSION['csrf_token']) ||
        !is_string($_SESSION['csrf_token']) ||
        empty($submittedToken)
    ) {
        return false;
    }

    return hash_equals($_SESSION['csrf_token'], $submittedToken);
}

/**
 * Outputs a hidden CSRF input field for HTML forms.
 */
function csrfField(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(generateCsrfToken()) . '">';
}

/**
 * Checks whether a user is currently authenticated.
 */
function isLoggedIn(): bool
{
    startSecureSession();
    return isset($_SESSION['user_id'], $_SESSION['user_role']) && is_int($_SESSION['user_id']);
}

/**
 * Returns the authenticated user's session data, or null if not logged in.
 */
function currentUser(): ?array
{
    if (!isLoggedIn()) {
        return null;
    }

    return [
        'id'            => $_SESSION['user_id'],
        'full_name'     => $_SESSION['user_name'] ?? '',
        'usn'           => $_SESSION['user_usn'] ?? null,
        'email'         => $_SESSION['user_email'] ?? '',
        'role'          => $_SESSION['user_role'],
        'department_id' => $_SESSION['user_department_id'] ?? null,
    ];
}

/**
 * Stores authenticated user details in the session and regenerates the session ID
 * to prevent session fixation attacks.
 */
function loginUserSession(array $user): void
{
    startSecureSession();
    session_regenerate_id(true);

    unset($_SESSION['session_timed_out']);
    $_SESSION['user_id']            = (int) $user['id'];
    $_SESSION['user_name']          = (string) $user['full_name'];
    $_SESSION['user_usn']           = $user['usn'] !== null ? (string) $user['usn'] : null;
    $_SESSION['user_email']         = (string) $user['email'];
    $_SESSION['user_role']          = (string) $user['role'];
    $_SESSION['user_department_id'] = $user['department_id'] !== null ? (int) $user['department_id'] : null;
    $_SESSION['last_activity']      = time();

    // Rotate CSRF token after privilege/session change
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

/**
 * Destroys the current user session and clears the session cookie.
 */
function logoutUserSession(): void
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        session_start();
    }

    $_SESSION = [];

    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(
            session_name(),
            '',
            time() - 42000,
            $params['path'],
            $params['domain'],
            (bool) $params['secure'],
            (bool) $params['httponly']
        );
    }

    session_destroy();
}

/**
 * Redirects to the specified relative or absolute URL and terminates execution.
 */
function redirect(string $url): never
{
    header('Location: ' . $url);
    exit;
}

/**
 * Revalidates the current session user's role and is_active status against MySQL.
 * Immediately terminates sessions for inactive users or changed roles.
 */
function revalidateAuthenticatedUser(string $basePath = '.'): void
{
    $basePath = rtrim($basePath, '/');

    try {
        $pdo = getDatabaseConnection();
        $stmt = $pdo->prepare('SELECT role, is_active FROM users WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => (int) $_SESSION['user_id']]);
        $dbUser = $stmt->fetch();

        if (!$dbUser || (int) $dbUser['is_active'] !== 1) {
            logoutUserSession();
            redirect($basePath . '/login.php?inactive=1');
        }

        if ((string) $dbUser['role'] !== (string) ($_SESSION['user_role'] ?? '')) {
            logoutUserSession();
            redirect($basePath . '/login.php');
        }
    } catch (Throwable $e) {
        error_log('[CampusVote Session Revalidation Error] ' . $e->getMessage());
        logoutUserSession();
        redirect($basePath . '/login.php');
    }
}

/**
 * Requires an authenticated user; otherwise redirects to the login page.
 */
function requireAuth(string $basePath = '.'): void
{
    $basePath = rtrim($basePath, '/');
    startSecureSession();

    if (!empty($_SESSION['session_timed_out'])) {
        unset($_SESSION['session_timed_out']);
        redirect($basePath . '/login.php?timeout=1');
    }

    if (!isLoggedIn()) {
        redirect($basePath . '/login.php');
    }

    revalidateAuthenticatedUser($basePath);
}

/**
 * Requires both authentication and a specific role ('student' or 'admin').
 * Prevents students from accessing admin routes and vice versa.
 */
function requireRole(string $requiredRole, string $basePath = '.'): void
{
    $basePath = rtrim($basePath, '/');
    requireAuth($basePath);

    $userRole = $_SESSION['user_role'] ?? '';

    if ($userRole !== $requiredRole) {
        if ($userRole === 'admin') {
            redirect($basePath . '/admin/dashboard.php');
        }

        if ($userRole === 'student') {
            redirect($basePath . '/student/dashboard.php');
        }

        logoutUserSession();
        redirect($basePath . '/login.php');
    }
}

/**
 * Redirects already-authenticated users to their role-specific dashboard.
 */
function redirectIfAuthenticated(string $basePath = '.'): void
{
    $basePath = rtrim($basePath, '/');

    if (!isLoggedIn()) {
        return;
    }

    if (($_SESSION['user_role'] ?? '') === 'admin') {
        redirect($basePath . '/admin/dashboard.php');
    }

    redirect($basePath . '/student/dashboard.php');
}

/**
 * Returns the validated client IP address.
 */
function getClientIpAddress(): string
{
    $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
    return filter_var($ip, FILTER_VALIDATE_IP) !== false ? $ip : '0.0.0.0';
}

/**
 * Produces a fixed-length SHA-256 hash for a normalized login identifier.
 */
function hashLoginIdentifier(string $identifier): string
{
    return hash('sha256', strtolower(trim($identifier)));
}

/**
 * Checks whether the identifier + IP (or IP overall) is currently rate-limited.
 * Returns a safe error message if locked out, or null if login may proceed.
 */
function checkLoginRateLimit(PDO $pdo, string $identifier, string $ip): ?string
{
    try {
        $identHash = hashLoginIdentifier($identifier);

        $stmt = $pdo->prepare(
            'SELECT failed_attempts, first_failed_at, locked_until, NOW() AS db_now
             FROM login_attempts
             WHERE identifier_hash = :ident_hash AND ip_address = :ip
             LIMIT 1'
        );
        $stmt->execute([
            ':ident_hash' => $identHash,
            ':ip'         => $ip,
        ]);
        $row = $stmt->fetch();

        if ($row) {
            if ($row['locked_until'] !== null && $row['locked_until'] > $row['db_now']) {
                return 'Too many failed login attempts. Please wait 15 minutes before trying again.';
            }

            $windowStart = strtotime((string) $row['db_now']) - (LOGIN_WINDOW_MINUTES * 60);
            if (
                strtotime((string) $row['first_failed_at']) >= $windowStart &&
                (int) $row['failed_attempts'] >= LOGIN_MAX_ATTEMPTS
            ) {
                return 'Too many failed login attempts. Please wait 15 minutes before trying again.';
            }
        }

        // Secondary IP-wide check to mitigate credential stuffing across accounts
        $ipStmt = $pdo->prepare(
            'SELECT COALESCE(SUM(failed_attempts), 0)
             FROM login_attempts
             WHERE ip_address = :ip
               AND last_failed_at >= DATE_SUB(NOW(), INTERVAL :window MINUTE)'
        );
        $ipStmt->bindValue(':ip', $ip, PDO::PARAM_STR);
        $ipStmt->bindValue(':window', LOGIN_WINDOW_MINUTES, PDO::PARAM_INT);
        $ipStmt->execute();
        $ipFailures = (int) $ipStmt->fetchColumn();

        if ($ipFailures >= (LOGIN_MAX_ATTEMPTS * 3)) {
            return 'Too many failed login attempts from your network. Please wait 15 minutes before trying again.';
        }
    } catch (Throwable $e) {
        error_log('[CampusVote Rate Limit Check Error] ' . $e->getMessage());
    }

    return null;
}

/**
 * Records a failed login attempt for the given identifier and IP address.
 */
function recordFailedLoginAttempt(PDO $pdo, string $identifier, string $ip): void
{
    try {
        $identHash = hashLoginIdentifier($identifier);

        $stmt = $pdo->prepare(
            'SELECT id, failed_attempts, first_failed_at, NOW() AS db_now
             FROM login_attempts
             WHERE identifier_hash = :ident_hash AND ip_address = :ip
             LIMIT 1'
        );
        $stmt->execute([
            ':ident_hash' => $identHash,
            ':ip'         => $ip,
        ]);
        $row = $stmt->fetch();

        if (!$row) {
            $ins = $pdo->prepare(
                'INSERT INTO login_attempts (identifier_hash, ip_address, failed_attempts, first_failed_at, last_failed_at, locked_until)
                 VALUES (:ident_hash, :ip, 1, NOW(), NOW(), NULL)'
            );
            $ins->execute([
                ':ident_hash' => $identHash,
                ':ip'         => $ip,
            ]);
            return;
        }

        $windowStart = strtotime((string) $row['db_now']) - (LOGIN_WINDOW_MINUTES * 60);
        $isExpiredWindow = strtotime((string) $row['first_failed_at']) < $windowStart;

        if ($isExpiredWindow) {
            $upd = $pdo->prepare(
                'UPDATE login_attempts
                 SET failed_attempts = 1, first_failed_at = NOW(), last_failed_at = NOW(), locked_until = NULL
                 WHERE id = :id'
            );
            $upd->execute([':id' => (int) $row['id']]);
            return;
        }

        $newAttempts = (int) $row['failed_attempts'] + 1;
        $shouldLock  = $newAttempts >= LOGIN_MAX_ATTEMPTS;

        $upd = $pdo->prepare(
            'UPDATE login_attempts
             SET failed_attempts = :attempts,
                 last_failed_at = NOW(),
                 locked_until = CASE WHEN :should_lock = 1 THEN DATE_ADD(NOW(), INTERVAL :lock_minutes MINUTE) ELSE NULL END
             WHERE id = :id'
        );
        $upd->bindValue(':attempts', $newAttempts, PDO::PARAM_INT);
        $upd->bindValue(':should_lock', $shouldLock ? 1 : 0, PDO::PARAM_INT);
        $upd->bindValue(':lock_minutes', LOGIN_WINDOW_MINUTES, PDO::PARAM_INT);
        $upd->bindValue(':id', (int) $row['id'], PDO::PARAM_INT);
        $upd->execute();
    } catch (Throwable $e) {
        error_log('[CampusVote Record Failed Login Error] ' . $e->getMessage());
    }
}

/**
 * Clears failed login attempts for the identifier + IP after successful login.
 */
function clearLoginAttempts(PDO $pdo, string $identifier, string $ip): void
{
    try {
        $stmt = $pdo->prepare(
            'DELETE FROM login_attempts WHERE identifier_hash = :ident_hash AND ip_address = :ip'
        );
        $stmt->execute([
            ':ident_hash' => hashLoginIdentifier($identifier),
            ':ip'         => $ip,
        ]);
    } catch (Throwable $e) {
        error_log('[CampusVote Clear Login Attempts Error] ' . $e->getMessage());
    }
}
