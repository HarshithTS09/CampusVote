<?php
/**
 * CampusVote - User Login Page
 *
 * Authenticates students (by email or USN) and admins (by email)
 * using password_verify(), checks is_active, regenerates session ID,
 * and redirects to the appropriate role dashboard.
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/audit_helpers.php';
require_once __DIR__ . '/config/database.php';

startSecureSession();
redirectIfAuthenticated('.');

$errors = [];
$identifier = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $submittedToken = $_POST['csrf_token'] ?? null;

    if (!verifyCsrfToken(is_string($submittedToken) ? $submittedToken : null)) {
        $errors[] = 'Invalid security token. Please refresh the page and try again.';
    }

    $identifier = trim((string) ($_POST['identifier'] ?? ''));
    $password   = (string) ($_POST['password'] ?? '');

    if ($identifier === '' || $password === '') {
        $errors[] = 'Please enter your email or USN and your password.';
    }

    if (empty($errors)) {
        try {
            $pdo = getDatabaseConnection();
            $clientIp = getClientIpAddress();

            $rateLimitError = checkLoginRateLimit($pdo, $identifier, $clientIp);
            if ($rateLimitError !== null) {
                $errors[] = $rateLimitError;
            } else {
                $stmt = $pdo->prepare(
                    'SELECT id, full_name, usn, email, password_hash, department_id, role, is_active
                     FROM users
                     WHERE email = :email OR usn = :usn
                     LIMIT 1'
                );
                $stmt->execute([
                    ':email' => strtolower($identifier),
                    ':usn'   => strtoupper($identifier),
                ]);
                $user = $stmt->fetch();

                if (!$user || !password_verify($password, (string) $user['password_hash'])) {
                    recordFailedLoginAttempt($pdo, $identifier, $clientIp);
                    $errors[] = 'Invalid login credentials.';
                } elseif ((int) $user['is_active'] !== 1) {
                    recordFailedLoginAttempt($pdo, $identifier, $clientIp);
                    $errors[] = 'Your account is currently inactive. Please contact an administrator.';
                } else {
                    clearLoginAttempts($pdo, $identifier, $clientIp);

                    if (password_needs_rehash((string) $user['password_hash'], PASSWORD_DEFAULT)) {
                        $newHash = password_hash($password, PASSWORD_DEFAULT);
                        $rehashStmt = $pdo->prepare('UPDATE users SET password_hash = :hash WHERE id = :id LIMIT 1');
                        $rehashStmt->execute([
                            ':hash' => $newHash,
                            ':id'   => (int) $user['id'],
                        ]);
                    }

                    loginUserSession($user);

                    if ($user['role'] === 'admin') {
                        recordAdminAuditLog($pdo, (int) $user['id'], 'admin_login_success', 'auth', (int) $user['id'], 'Administrator signed in', $clientIp);
                        redirect('admin/dashboard.php');
                    }

                    redirect('student/dashboard.php');
                }
            }
        } catch (Throwable $e) {
            error_log('[CampusVote Login Error] ' . $e->getMessage());
            $errors[] = 'Unable to sign in right now. Please try again later.';
        }
    }
}

$pageTitle  = 'Login – CampusVote';
$activePage = 'login';
$basePath   = '.';

require_once __DIR__ . '/includes/header.php';
?>

<main class="auth-section">
    <div class="container">
        <div class="auth-wrapper">
            <div class="auth-card">
                <div class="auth-header">
                    <span class="auth-eyebrow">CampusVote Portal</span>
                    <h1 class="auth-title">Sign In</h1>
                    <p class="auth-subtitle">Enter your registered email or USN and password to access your dashboard.</p>
                </div>

                <?php if (isset($_GET['registered']) && $_GET['registered'] === '1'): ?>
                    <div class="alert alert-success" role="status">
                        Registration successful! You can now sign in with your credentials.
                    </div>
                <?php endif; ?>

                <?php if (isset($_GET['logged_out']) && $_GET['logged_out'] === '1'): ?>
                    <div class="alert alert-info" role="status">
                        You have been signed out securely.
                    </div>
                <?php endif; ?>

                <?php if (isset($_GET['timeout']) && $_GET['timeout'] === '1'): ?>
                    <div class="alert alert-info" role="status">
                        Your session expired after 30 minutes of inactivity. Please sign in again.
                    </div>
                <?php endif; ?>

                <?php if (isset($_GET['inactive']) && $_GET['inactive'] === '1'): ?>
                    <div class="alert alert-error" role="alert">
                        Your session was ended because your account is currently inactive.
                    </div>
                <?php endif; ?>

                <?php if (!empty($errors)): ?>
                    <div class="alert alert-error" role="alert">
                        <ul class="alert-list">
                            <?php foreach ($errors as $error): ?>
                                <li><?= e($error) ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                <?php endif; ?>

                <form action="login.php" method="post" class="auth-form" novalidate>
                    <?= csrfField() ?>

                    <div class="form-group">
                        <label for="identifier" class="form-label">Email or USN</label>
                        <input
                            type="text"
                            id="identifier"
                            name="identifier"
                            class="form-control"
                            value="<?= e($identifier) ?>"
                            placeholder="you@college.edu or 1RV23CS001"
                            required
                            autofocus
                        >
                    </div>

                    <div class="form-group">
                        <label for="password" class="form-label">Password</label>
                        <input
                            type="password"
                            id="password"
                            name="password"
                            class="form-control"
                            placeholder="Enter your password"
                            required
                        >
                    </div>

                    <button type="submit" class="btn btn-primary btn-block">Sign In</button>
                </form>

                <div class="auth-footer">
                    New student? <a href="register.php" class="auth-link">Create an account</a>
                    &middot;
                    <a href="admin/login.php" class="auth-link">Admin Login</a>
                </div>
            </div>
        </div>
    </div>
</main>

<?php
require_once __DIR__ . '/includes/footer.php';
?>
