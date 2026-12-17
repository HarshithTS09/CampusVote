<?php
/**
 * CampusVote - Student Registration Page
 *
 * Validates student details, checks for duplicate USN/email,
 * hashes passwords with password_hash(), and stores new student accounts.
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/config/database.php';

startSecureSession();
redirectIfAuthenticated('.');

$errors = [];
$departments = [];
$formData = [
    'full_name'     => '',
    'usn'           => '',
    'email'         => '',
    'department_id' => '',
];

try {
    $pdo = getDatabaseConnection();
    $deptStmt = $pdo->query('SELECT id, department_name, department_code FROM departments ORDER BY department_name ASC');
    $departments = $deptStmt->fetchAll();
} catch (Throwable $e) {
    error_log('[CampusVote Register Dept Load Error] ' . $e->getMessage());
    $errors[] = 'Unable to load registration form data right now. Please try again later.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $submittedToken = $_POST['csrf_token'] ?? null;

    if (!verifyCsrfToken(is_string($submittedToken) ? $submittedToken : null)) {
        $errors[] = 'Invalid security token. Please refresh the page and try again.';
    }

    $fullName        = trim((string) ($_POST['full_name'] ?? ''));
    $usn             = strtoupper(trim((string) ($_POST['usn'] ?? '')));
    $email           = strtolower(trim((string) ($_POST['email'] ?? '')));
    $departmentInput = trim((string) ($_POST['department_id'] ?? ''));
    $password        = (string) ($_POST['password'] ?? '');
    $confirmPassword = (string) ($_POST['confirm_password'] ?? '');

    $formData['full_name']     = $fullName;
    $formData['usn']           = $usn;
    $formData['email']         = $email;
    $formData['department_id'] = $departmentInput;

    if ($fullName === '' || mb_strlen($fullName) < 2 || mb_strlen($fullName) > 120) {
        $errors[] = 'Full name must be between 2 and 120 characters.';
    }

    if ($usn === '' || !preg_match('/^[A-Z0-9\-_]{3,30}$/', $usn)) {
        $errors[] = 'USN must be 3 to 30 characters and contain only letters, numbers, hyphens, or underscores.';
    }

    if ($email === '' || mb_strlen($email) > 191 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Please enter a valid email address.';
    }

    $departmentId = filter_var($departmentInput, FILTER_VALIDATE_INT);
    if ($departmentId === false || $departmentId <= 0) {
        $errors[] = 'Please select a valid department.';
    }

    if (strlen($password) < 8) {
        $errors[] = 'Password must be at least 8 characters long.';
    }

    if ($password !== $confirmPassword) {
        $errors[] = 'Password and confirm password do not match.';
    }

    if (empty($errors)) {
        try {
            $pdo = getDatabaseConnection();

            // Verify selected department exists
            $deptCheck = $pdo->prepare('SELECT id FROM departments WHERE id = :id LIMIT 1');
            $deptCheck->execute([':id' => $departmentId]);
            if (!$deptCheck->fetch()) {
                $errors[] = 'Selected department does not exist.';
            }

            // Check duplicate USN or email
            if (empty($errors)) {
                $dupStmt = $pdo->prepare('SELECT usn, email FROM users WHERE usn = :usn OR email = :email LIMIT 1');
                $dupStmt->execute([
                    ':usn'   => $usn,
                    ':email' => $email,
                ]);
                $existing = $dupStmt->fetch();

                if ($existing) {
                    if (strcasecmp((string) $existing['usn'], $usn) === 0) {
                        $errors[] = 'An account with this USN is already registered.';
                    }
                    if (strcasecmp((string) $existing['email'], $email) === 0) {
                        $errors[] = 'An account with this email address is already registered.';
                    }
                }
            }

            if (empty($errors)) {
                $passwordHash = password_hash($password, PASSWORD_DEFAULT);

                $insertStmt = $pdo->prepare(
                    'INSERT INTO users (full_name, usn, email, password_hash, department_id, role, is_active)
                     VALUES (:full_name, :usn, :email, :password_hash, :department_id, :role, :is_active)'
                );

                $insertStmt->execute([
                    ':full_name'     => $fullName,
                    ':usn'           => $usn,
                    ':email'         => $email,
                    ':password_hash' => $passwordHash,
                    ':department_id' => $departmentId,
                    ':role'          => 'student',
                    ':is_active'     => 1,
                ]);

                redirect('login.php?registered=1');
            }
        } catch (Throwable $e) {
            error_log('[CampusVote Registration Error] ' . $e->getMessage());
            $errors[] = 'Registration could not be completed due to a server error. Please try again later.';
        }
    }
}

$pageTitle  = 'Student Registration – CampusVote';
$activePage = 'register';
$basePath   = '.';

require_once __DIR__ . '/includes/header.php';
?>

<main class="auth-section">
    <div class="container">
        <div class="auth-wrapper">
            <div class="auth-card">
                <div class="auth-header">
                    <span class="auth-eyebrow">Student Portal</span>
                    <h1 class="auth-title">Create Voter Account</h1>
                    <p class="auth-subtitle">Register with your university USN and campus email to participate in elections.</p>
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

                <?php if (empty($departments)): ?>
                    <div class="alert alert-info">
                        No departments are currently configured in the database. Please ask an administrator to add departments before registering.
                    </div>
                <?php endif; ?>

                <form action="register.php" method="post" class="auth-form" novalidate>
                    <?= csrfField() ?>

                    <div class="form-group">
                        <label for="full_name" class="form-label">Full Name</label>
                        <input
                            type="text"
                            id="full_name"
                            name="full_name"
                            class="form-control"
                            value="<?= e($formData['full_name']) ?>"
                            placeholder="e.g., Aarav Sharma"
                            required
                            maxlength="120"
                        >
                    </div>

                    <div class="form-row-2">
                        <div class="form-group">
                            <label for="usn" class="form-label">USN</label>
                            <input
                                type="text"
                                id="usn"
                                name="usn"
                                class="form-control"
                                value="<?= e($formData['usn']) ?>"
                                placeholder="e.g., 1RV23CS001"
                                required
                                maxlength="30"
                            >
                        </div>

                        <div class="form-group">
                            <label for="department_id" class="form-label">Department</label>
                            <select id="department_id" name="department_id" class="form-control" required>
                                <option value="">Select department</option>
                                <?php foreach ($departments as $dept): ?>
                                    <option
                                        value="<?= e((string) $dept['id']) ?>"
                                        <?= $formData['department_id'] === (string) $dept['id'] ? 'selected' : '' ?>
                                    >
                                        <?= e($dept['department_name']) ?> (<?= e($dept['department_code']) ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>

                    <div class="form-group">
                        <label for="email" class="form-label">Email Address</label>
                        <input
                            type="email"
                            id="email"
                            name="email"
                            class="form-control"
                            value="<?= e($formData['email']) ?>"
                            placeholder="you@college.edu"
                            required
                            maxlength="191"
                        >
                    </div>

                    <div class="form-row-2">
                        <div class="form-group">
                            <label for="password" class="form-label">Password</label>
                            <input
                                type="password"
                                id="password"
                                name="password"
                                class="form-control"
                                placeholder="Min. 8 characters"
                                required
                                minlength="8"
                            >
                        </div>

                        <div class="form-group">
                            <label for="confirm_password" class="form-label">Confirm Password</label>
                            <input
                                type="password"
                                id="confirm_password"
                                name="confirm_password"
                                class="form-control"
                                placeholder="Re-enter password"
                                required
                                minlength="8"
                            >
                        </div>
                    </div>

                    <button type="submit" class="btn btn-primary btn-block" <?= empty($departments) ? 'disabled' : '' ?>>
                        Register Student Account
                    </button>
                </form>

                <div class="auth-footer">
                    Already registered? <a href="login.php" class="auth-link">Sign in here</a>
                </div>
            </div>
        </div>
    </div>
</main>

<?php
require_once __DIR__ . '/includes/footer.php';
?>
