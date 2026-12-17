<?php
/**
 * CampusVote - Reusable Admin Sidebar
 *
 * Expects $basePath (string) and $adminSection (string) to be set.
 */

declare(strict_types=1);

$basePath     = rtrim($basePath ?? '..', '/');
$adminSection = $adminSection ?? 'dashboard';
?>
<aside class="admin-sidebar" aria-label="Admin Navigation">
    <div class="admin-sidebar-header">
        <span class="admin-sidebar-eyebrow">Admin Panel</span>
        <h2 class="admin-sidebar-title">Election Control</h2>
    </div>

    <nav class="admin-nav">
        <a href="<?= e($basePath) ?>/admin/dashboard.php" class="admin-nav-link <?= $adminSection === 'dashboard' ? 'is-active' : '' ?>">
            Overview
        </a>
        <a href="<?= e($basePath) ?>/admin/elections/index.php" class="admin-nav-link <?= $adminSection === 'elections' ? 'is-active' : '' ?>">
            Elections
        </a>
        <a href="<?= e($basePath) ?>/admin/candidates/index.php" class="admin-nav-link <?= $adminSection === 'candidates' ? 'is-active' : '' ?>">
            Candidates
        </a>
        <a href="<?= e($basePath) ?>/admin/eligibility/index.php" class="admin-nav-link <?= $adminSection === 'eligibility' ? 'is-active' : '' ?>">
            Voter Eligibility
        </a>
        <a href="<?= e($basePath) ?>/admin/results/index.php" class="admin-nav-link <?= $adminSection === 'results' ? 'is-active' : '' ?>">
            Results
        </a>
        <a href="<?= e($basePath) ?>/admin/audit_logs.php" class="admin-nav-link <?= $adminSection === 'audit_logs' ? 'is-active' : '' ?>">
            Audit Logs
        </a>
    </nav>
</aside>
