<?php
/**
 * CampusVote - Reusable Page Header & Navigation Bar
 *
 * Optional variables before including this file:
 *   $pageTitle  (string) - Document <title>
 *   $activePage (string) - Current navigation identifier ('home', etc.)
 *   $basePath   (string) - Relative path to project root (default '.')
 */

declare(strict_types=1);

require_once __DIR__ . '/auth.php';
startSecureSession();

$pageTitle  = $pageTitle ?? 'CampusVote – Student Voting, Administration & Results';
$activePage = $activePage ?? 'home';
$basePath   = rtrim($basePath ?? '.', '/');
$authUser   = currentUser();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="CampusVote is a secure, transparent student election platform for college voting, administration, and real-time results.">
    <title><?= htmlspecialchars($pageTitle, ENT_QUOTES, 'UTF-8') ?></title>
    <link rel="icon" type="image/svg+xml" href="<?= htmlspecialchars($basePath, ENT_QUOTES, 'UTF-8') ?>/assets/images/logo-mark.svg">
    <link rel="stylesheet" href="<?= htmlspecialchars($basePath, ENT_QUOTES, 'UTF-8') ?>/assets/css/style.css">
</head>
<body>
    <header class="site-header">
        <div class="container nav-container">
            <a href="<?= htmlspecialchars($basePath, ENT_QUOTES, 'UTF-8') ?>/index.php" class="brand" aria-label="CampusVote Home">
                <img src="<?= htmlspecialchars($basePath, ENT_QUOTES, 'UTF-8') ?>/assets/images/logo-mark.svg" alt="" class="brand-icon" width="32" height="32">
                <span class="brand-text">Campus<span class="brand-accent">Vote</span></span>
            </a>

            <button
                type="button"
                class="nav-toggle"
                id="navToggle"
                aria-label="Toggle navigation menu"
                aria-expanded="false"
                aria-controls="primaryNav"
            >
                <span class="nav-toggle-bar"></span>
                <span class="nav-toggle-bar"></span>
                <span class="nav-toggle-bar"></span>
            </button>

            <nav class="primary-nav" id="primaryNav" aria-label="Primary Navigation">
                <ul class="nav-links">
                    <li>
                        <a href="<?= htmlspecialchars($basePath, ENT_QUOTES, 'UTF-8') ?>/index.php" class="nav-link <?= $activePage === 'home' ? 'is-active' : '' ?>">Home</a>
                    </li>
                    <li>
                        <a href="<?= htmlspecialchars($basePath, ENT_QUOTES, 'UTF-8') ?>/index.php#how-it-works" class="nav-link">How It Works</a>
                    </li>
                    <li>
                        <a href="<?= htmlspecialchars($basePath, ENT_QUOTES, 'UTF-8') ?>/index.php#features" class="nav-link">Features</a>
                    </li>
                </ul>

                <div class="nav-actions">
                    <?php if ($authUser !== null): ?>
                        <?php $dashboardPath = $authUser['role'] === 'admin' ? '/admin/dashboard.php' : '/student/dashboard.php'; ?>
                        <a href="<?= e($basePath . $dashboardPath) ?>" class="btn btn-outline btn-sm">Dashboard</a>
                        <form action="<?= e($basePath) ?>/logout.php" method="post" class="inline-form">
                            <?= csrfField() ?>
                            <button type="submit" class="btn btn-primary btn-sm">Logout</button>
                        </form>
                    <?php else: ?>
                        <a href="<?= e($basePath) ?>/login.php" class="btn btn-outline btn-sm <?= $activePage === 'login' ? 'is-active' : '' ?>">Login</a>
                        <a href="<?= e($basePath) ?>/register.php" class="btn btn-primary btn-sm <?= $activePage === 'register' ? 'is-active' : '' ?>">Register</a>
                    <?php endif; ?>
                </div>
            </nav>
        </div>
    </header>
