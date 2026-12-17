<?php
/**
 * CampusVote - Logout Handler
 *
 * Destroys the authenticated session on POST with a valid CSRF token.
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

startSecureSession();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('index.php');
}

$submittedToken = $_POST['csrf_token'] ?? null;
if (!verifyCsrfToken(is_string($submittedToken) ? $submittedToken : null)) {
    redirect('index.php');
}

logoutUserSession();
redirect('login.php?logged_out=1');
