<?php
/**
 * CampusVote - Administrator Login Page
 *
 * Authenticates administrators specifically (role = 'admin'),
 * checks is_active, regenerates session ID, and redirects to admin/dashboard.php.
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/audit_helpers.php';
require_once __DIR__ . '/../config/database.php';

startSecureSession();
redirectIfAuthenticated('..');

$errors = [];
$email  = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $submittedToken = $_POST['csrf_token'] ?? null;

    if (!verifyCsrfToken(is_string($submittedToken) ? $submittedToken : null)) {
        $errors[] = 'Invalid security token. Please refresh the page and try again.';
    }

    $email    = strtolower(trim((string) ($_POST['email'] ?? '')));
    $password = (string) ($_POST['password'] ?? '');

    if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || $password === '') {
        $errors[] = 'Please enter a valid administrator email and password.';
    }

    if (empty($errors)) {
        try {
            $pdo = getDatabaseConnection();
            $clientIp = getClientIpAddress();

            $rateLimitError = checkLoginRateLimit($pdo, $email, $clientIp);
            if ($rateLimitError !== null) {
                $errors[] = $rateLimitError;
            } else {
                $stmt = $pdo->prepare(
                    'SELECT id, full_name, usn, email, password_hash, department_id, role, is_active
                     FROM users
                     WHERE email = :email AND role = :role
                     LIMIT 1'
                );
                $stmt->execute([
                    ':email' => $email,
                    ':role'  => 'admin',
                ]);
                $admin = $stmt->fetch();

                if (!$admin || !password_verify($password, (string) $admin['password_hash'])) {
                    recordFailedLoginAttempt($pdo, $email, $clientIp);
                    recordAdminAuditLog($pdo, $admin ? (int) $admin['id'] : null, 'admin_login_failed', 'auth', $admin ? (int) $admin['id'] : null, 'Failed administrator login attempt', $clientIp);
                    $errors[] = 'Invalid administrator credentials.';
                } elseif ((int) $admin['is_active'] !== 1) {
                    recordFailedLoginAttempt($pdo, $email, $clientIp);
                    recordAdminAuditLog($pdo, (int) $admin['id'], 'admin_login_failed', 'auth', (int) $admin['id'], 'Inactive administrator login attempt', $clientIp);
                    $errors[] = 'This administrator account is inactive.';
                } else {
                    clearLoginAttempts($pdo, $email, $clientIp);

                    if (password_needs_rehash((string) $admin['password_hash'], PASSWORD_DEFAULT)) {
                        $newHash = password_hash($password, PASSWORD_DEFAULT);
                        $rehashStmt = $pdo->prepare('UPDATE users SET password_hash = :hash WHERE id = :id LIMIT 1');
                        $rehashStmt->execute([
                            ':hash' => $newHash,
                            ':id'   => (int) $admin['id'],
                        ]);
                    }

                    loginUserSession($admin);
                    recordAdminAuditLog($pdo, (int) $admin['id'], 'admin_login_success', 'auth', (int) $admin['id'], 'Administrator signed in', $clientIp);
                    redirect('dashboard.php');
                }
            }
        } catch (Throwable $e) {
            error_log('[CampusVote Admin Login Error] ' . $e->getMessage());
            $errors[] = 'Unable to sign in right now. Please try again later.';
        }
    }
}

$pageTitle  = 'Admin Login – CampusVote';
$activePage = 'login';
$basePath   = '..';

require_once __DIR__ . '/../includes/header.php';
?>

<main class="auth-section">
    <div class="container">
        <div class="auth-wrapper">
            <div class="auth-card">
                <div class="auth-header">
                    <span class="auth-eyebrow">Administration</span>
                    <h1 class="auth-title">Admin Sign In</h1>
                    <p class="auth-subtitle">Authorized election administrators only.</p>
                </div>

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
                        <label for="email" class="form-label">Administrator Email</label>
                        <input
                            type="email"
                            id="email"
                            name="email"
                            class="form-control"
                            value="<?= e($email) ?>"
                            placeholder="admin@college.edu"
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
                            placeholder="Enter administrator password"
                            required
                        >
                    </div>

                    <button type="submit" class="btn btn-primary btn-block">Sign In as Admin</button>
                </form>

                <div class="auth-footer">
                    Student voter? <a href="../login.php" class="auth-link">Use Student Login</a>
                </div>
            </div>
        </div>
    </div>
</main>

<?php
require_once __DIR__ . '/../includes/footer.php';
?>
