<?php
/**
 * CampusVote - Landing Page
 *
 * Introduces the student election platform, voting workflow,
 * and core capabilities using reusable layout components.
 */

declare(strict_types=1);

$pageTitle  = 'CampusVote – Student Voting, Administration & Results';
$activePage = 'home';
$basePath   = '.';

require_once __DIR__ . '/includes/header.php';
?>

<main>
    <!-- Hero Section -->
    <section class="hero">
        <div class="container hero-grid">
            <div class="hero-content">
                <span class="hero-badge">Campus Election Platform</span>
                <h1 class="hero-title">Transparent, Secure Student Elections Built for Campus</h1>
                <p class="hero-subtitle">
                    CampusVote streamlines college elections from student verification to ballot casting and official result publication—replacing paper ballots with a fast, auditable digital workflow.
                </p>

                <div class="hero-actions">
                    <a href="#how-it-works" class="btn btn-primary">How Voting Works</a>
                    <a href="#features" class="btn btn-outline-light">Explore Features</a>
                </div>

                <div class="hero-metrics">
                    <div>
                        <span class="metric-value">1 Vote</span>
                        <span class="metric-label">Per verified student</span>
                    </div>
                    <div>
                        <span class="metric-value">PDO + MySQL</span>
                        <span class="metric-label">Prepared-statement security</span>
                    </div>
                    <div>
                        <span class="metric-value">Real-Time</span>
                        <span class="metric-label">Admin &amp; result tracking</span>
                    </div>
                </div>
            </div>

            <aside class="hero-card" aria-label="Platform Overview">
                <div class="hero-card-header">
                    <h2 class="hero-card-title">Election Integrity Checklist</h2>
                    <span class="status-pill">Foundation Ready</span>
                </div>

                <ul class="checklist">
                    <li class="checklist-item">
                        <span class="checklist-icon" aria-hidden="true">1</span>
                        <div>
                            <strong>Server-Side Session Control</strong>
                            <span>No browser LocalStorage for authentication or ballot state.</span>
                        </div>
                    </li>
                    <li class="checklist-item">
                        <span class="checklist-icon" aria-hidden="true">2</span>
                        <div>
                            <strong>Hashed Credential Storage</strong>
                            <span>Passwords stored securely with PHP password hashing.</span>
                        </div>
                    </li>
                    <li class="checklist-item">
                        <span class="checklist-icon" aria-hidden="true">3</span>
                        <div>
                            <strong>Prepared SQL Queries</strong>
                            <span>All database operations routed through PDO prepared statements.</span>
                        </div>
                    </li>
                </ul>
            </aside>
        </div>
    </section>

    <!-- How Voting Works Section -->
    <section id="how-it-works" class="section">
        <div class="container">
            <div class="section-header">
                <span class="section-eyebrow">Workflow</span>
                <h2 class="section-title">How CampusVote Works</h2>
                <p class="section-subtitle">
                    A clear three-step process designed for students and election administrators.
                </p>
            </div>

            <div class="steps-grid">
                <article class="card">
                    <div class="step-number">01</div>
                    <h3 class="card-title">Verify &amp; Sign In</h3>
                    <p class="card-text">
                        Eligible students register with their campus credentials and sign in through a secure server-side session before accessing active elections.
                    </p>
                </article>

                <article class="card">
                    <div class="step-number">02</div>
                    <h3 class="card-title">Review &amp; Cast Ballot</h3>
                    <p class="card-text">
                        Voters review official candidate profiles and manifestos for each position, then submit a single encrypted ballot per election.
                    </p>
                </article>

                <article class="card">
                    <div class="step-number">03</div>
                    <h3 class="card-title">Verify &amp; Publish Results</h3>
                    <p class="card-text">
                        Administrators monitor turnout, close polls on schedule, and publish accurate, tamper-resistant vote counts for the campus community.
                    </p>
                </article>
            </div>
        </div>
    </section>

    <!-- Platform Features Section -->
    <section id="features" class="section section-muted">
        <div class="container">
            <div class="section-header">
                <span class="section-eyebrow">Capabilities</span>
                <h2 class="section-title">Designed for Modern Campus Governance</h2>
                <p class="section-subtitle">
                    Core PHP architecture built with clean separation of configuration, reusable templates, and responsive UI.
                </p>
            </div>

            <div class="features-grid">
                <article class="card">
                    <div class="feature-icon" aria-hidden="true">&#10003;</div>
                    <h3 class="card-title">One Student, One Vote</h3>
                    <p class="card-text">
                        Database-enforced voter eligibility checks prevent duplicate submissions across every active election cycle.
                    </p>
                </article>

                <article class="card">
                    <div class="feature-icon" aria-hidden="true">&#9881;</div>
                    <h3 class="card-title">Election Administration</h3>
                    <p class="card-text">
                        Dedicated administrative controls to configure election windows, manage positions, and approve candidate nominations.
                    </p>
                </article>

                <article class="card">
                    <div class="feature-icon" aria-hidden="true">&#9733;</div>
                    <h3 class="card-title">Candidate Profiles</h3>
                    <p class="card-text">
                        Structured candidate cards give every student clear visibility into nominees, departments, and campaign statements.
                    </p>
                </article>

                <article class="card">
                    <div class="feature-icon" aria-hidden="true">&#9636;</div>
                    <h3 class="card-title">Accurate Results</h3>
                    <p class="card-text">
                        Automated vote aggregation eliminates manual counting errors and presents clear position-by-position outcomes.
                    </p>
                </article>

                <article class="card">
                    <div class="feature-icon" aria-hidden="true">&#128274;</div>
                    <h3 class="card-title">PDO Security</h3>
                    <p class="card-text">
                        Centralized database configuration using PDO prepared statements and strict error handling to protect election data.
                    </p>
                </article>

                <article class="card">
                    <div class="feature-icon" aria-hidden="true">&#9783;</div>
                    <h3 class="card-title">Responsive Design</h3>
                    <p class="card-text">
                        Clean, accessible interface that adapts seamlessly across desktop browsers, tablets, and mobile phones.
                    </p>
                </article>
            </div>
        </div>
    </section>

    <!-- Student Portal Access -->
    <section id="portal-access" class="section">
        <div class="container">
            <div class="portal-banner">
                <div>
                    <h2>Student &amp; Administrator Portal</h2>
                    <p>
                        Sign in to access your role-specific dashboard or register as a student voter using your USN and institutional email. Election management and ballot casting modules will be added in upcoming tasks.
                    </p>
                </div>

                <div class="portal-status-box">
                    <h3>Quick Portal Access</h3>
                    <div class="portal-links-row">
                        <a href="login.php" class="btn btn-primary btn-sm">Student Login</a>
                        <a href="register.php" class="btn btn-outline-light btn-sm">Register</a>
                        <a href="admin/login.php" class="btn btn-outline-light btn-sm">Admin Login</a>
                    </div>
                </div>
            </div>
        </div>
    </section>
</main>

<?php
require_once __DIR__ . '/includes/footer.php';
?>
