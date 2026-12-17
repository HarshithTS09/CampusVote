<?php
/**
 * CampusVote - Reusable Page Footer
 *
 * Uses $basePath if defined by the parent page or header.
 */

declare(strict_types=1);

$basePath = rtrim($basePath ?? '.', '/');
$currentYear = date('Y');
?>
    <footer class="site-footer">
        <div class="container footer-grid">
            <div class="footer-brand">
                <a href="<?= htmlspecialchars($basePath, ENT_QUOTES, 'UTF-8') ?>/index.php" class="brand brand-footer">
                    <img src="<?= htmlspecialchars($basePath, ENT_QUOTES, 'UTF-8') ?>/assets/images/logo-mark.svg" alt="" class="brand-icon" width="28" height="28">
                    <span class="brand-text">Campus<span class="brand-accent">Vote</span></span>
                </a>
                <p class="footer-description">
                    A secure, transparent student election platform built for campus governance, fair balloting, and verifiable results.
                </p>
            </div>

            <div class="footer-column">
                <h3 class="footer-heading">Platform</h3>
                <ul class="footer-links">
                    <li><a href="<?= htmlspecialchars($basePath, ENT_QUOTES, 'UTF-8') ?>/index.php">Home</a></li>
                    <li><a href="<?= htmlspecialchars($basePath, ENT_QUOTES, 'UTF-8') ?>/index.php#how-it-works">How Voting Works</a></li>
                    <li><a href="<?= htmlspecialchars($basePath, ENT_QUOTES, 'UTF-8') ?>/index.php#features">Platform Features</a></li>
                </ul>
            </div>

            <div class="footer-column">
                <h3 class="footer-heading">Student Portal</h3>
                <ul class="footer-links">
                    <li><a href="<?= htmlspecialchars($basePath, ENT_QUOTES, 'UTF-8') ?>/index.php#portal-access">Student Login</a></li>
                    <li><a href="<?= htmlspecialchars($basePath, ENT_QUOTES, 'UTF-8') ?>/index.php#portal-access">Voter Registration</a></li>
                    <li><a href="<?= htmlspecialchars($basePath, ENT_QUOTES, 'UTF-8') ?>/index.php#portal-access">Election Schedule</a></li>
                </ul>
            </div>
        </div>

        <div class="footer-bottom">
            <div class="container footer-bottom-inner">
                <p>&copy; <?= htmlspecialchars($currentYear, ENT_QUOTES, 'UTF-8') ?> CampusVote. College Mini-Project.</p>
                <p class="footer-tech">Built with Core PHP, PDO &amp; MySQL</p>
            </div>
        </div>
    </footer>

    <script src="<?= htmlspecialchars($basePath, ENT_QUOTES, 'UTF-8') ?>/assets/js/app.js"></script>
</body>
</html>
