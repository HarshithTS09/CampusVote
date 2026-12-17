<?php
/**
 * CampusVote - Admin Publish Election Results Endpoint (POST-only)
 *
 * Enforces POST, CSRF validation, admin role verification, and server-side
 * election state checks before transitioning status to `published`.
 */

declare(strict_types=1);

require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/results_helpers.php';
require_once __DIR__ . '/../../config/database.php';

requireRole('admin', '../..');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('index.php');
}

$submittedToken = $_POST['csrf_token'] ?? null;
$electionId     = filter_var($_POST['election_id'] ?? '', FILTER_VALIDATE_INT);

if (!verifyCsrfToken(is_string($submittedToken) ? $submittedToken : null)) {
    if ($electionId !== false && $electionId > 0) {
        redirect('view.php?id=' . $electionId . '&error=' . urlencode('Invalid security token. Please try again.'));
    }
    redirect('index.php');
}

if ($electionId === false || $electionId <= 0) {
    redirect('index.php');
}

try {
    $pdo       = getDatabaseConnection();
    $adminUser = currentUser();
    $result    = publishElectionResults($pdo, (int) $electionId, (int) $adminUser['id'], getClientIpAddress());

    if ($result['success']) {
        redirect('view.php?id=' . $electionId . '&published=1');
    }

    redirect('view.php?id=' . $electionId . '&error=' . urlencode($result['error'] ?? 'Unable to publish results.'));
} catch (Throwable $e) {
    error_log('[CampusVote Publish Results Error] ' . $e->getMessage());
    redirect('view.php?id=' . $electionId . '&error=' . urlencode('Unable to publish results right now.'));
}
