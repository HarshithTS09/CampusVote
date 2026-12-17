<?php
/**
 * CampusVote - Admin Individual Election Analytics & Publication
 *
 * Displays aggregate turnout and candidate-wise tallies with Chart.js graphs.
 * Never exposes individual ballots, ballot references, or voter identities.
 */

declare(strict_types=1);

require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/admin_helpers.php';
require_once __DIR__ . '/../../includes/results_helpers.php';
require_once __DIR__ . '/../../config/database.php';

requireRole('admin', '../..');

$electionId = filter_var($_GET['id'] ?? '', FILTER_VALIDATE_INT);
if ($electionId === false || $electionId <= 0) {
    redirect('index.php');
}

$results = null;
$dbError = null;

try {
    $pdo     = getDatabaseConnection();
    $results = getElectionAggregateResults($pdo, $electionId);
    if ($results === null) {
        redirect('index.php');
    }
} catch (Throwable $e) {
    error_log('[CampusVote Admin Election Analytics Error] ' . $e->getMessage());
    $dbError = 'Unable to load election analytics right now.';
}

$election   = $results['election'] ?? null;
$candidates = $results['candidates'] ?? [];
$canPublish = $election !== null
    && $election['status'] === 'completed'
    && (string) $election['db_now'] > (string) $election['end_datetime'];

$chartLabels = array_map(static fn (array $c): string => $c['candidate_name'], $candidates);
$chartCounts = array_map(static fn (array $c): int => $c['vote_count'], $candidates);

$pageTitle    = ($election ? $election['title'] . ' – Analytics' : 'Election Analytics') . ' – CampusVote';
$activePage   = 'dashboard';
$adminSection = 'results';
$basePath     = '../..';

require_once __DIR__ . '/../../includes/header.php';
?>

<div class="admin-shell">
    <?php require_once __DIR__ . '/../../includes/admin_sidebar.php'; ?>

    <main class="admin-main">
        <div class="admin-page-header">
            <div>
                <h1 class="dashboard-title"><?= e($election['title'] ?? 'Election Analytics') ?></h1>
                <p class="dashboard-subtitle">
                    Status:
                    <span class="status-badge <?= e(getStatusBadgeClass($election['status'] ?? 'draft')) ?>">
                        <?= e(ucfirst($election['status'] ?? 'draft')) ?>
                    </span>
                    &middot; Window: <?= e($election['start_datetime'] ?? '') ?> to <?= e($election['end_datetime'] ?? '') ?>
                </p>
            </div>
            <div class="admin-header-actions">
                <?php if ($canPublish): ?>
                    <form action="publish.php" method="post" class="inline-form">
                        <?= csrfField() ?>
                        <input type="hidden" name="election_id" value="<?= e((string) $electionId) ?>">
                        <button
                            type="submit"
                            class="btn btn-primary btn-sm"
                            data-confirm="Publish official results for this election? Students will be able to view the final tallies."
                        >
                            Publish Official Results
                        </button>
                    </form>
                <?php endif; ?>
                <a href="index.php" class="btn btn-outline btn-sm">All Results</a>
            </div>
        </div>

        <?php if (isset($_GET['published']) && $_GET['published'] === '1'): ?>
            <div class="alert alert-success" role="status">
                Official results have been published. Eligible and registered students can now view them.
            </div>
        <?php endif; ?>

        <?php if (isset($_GET['error']) && $_GET['error'] !== ''): ?>
            <div class="alert alert-error" role="alert"><?= e((string) $_GET['error']) ?></div>
        <?php endif; ?>

        <?php if ($dbError !== null): ?>
            <div class="alert alert-error" role="alert"><?= e($dbError) ?></div>
        <?php endif; ?>

        <?php if ($results !== null): ?>
            <div class="stats-grid-4">
                <article class="info-card">
                    <div class="info-label">Total Eligible Voters</div>
                    <div class="stat-number"><?= e((string) $results['total_eligible']) ?></div>
                </article>
                <article class="info-card">
                    <div class="info-label">Total Votes Cast</div>
                    <div class="stat-number stat-accent"><?= e((string) $results['total_votes_cast']) ?></div>
                </article>
                <article class="info-card">
                    <div class="info-label">Pending Voters</div>
                    <div class="stat-number"><?= e((string) $results['pending_voters']) ?></div>
                </article>
                <article class="info-card">
                    <div class="info-label">Voter Turnout</div>
                    <div class="stat-number"><?= e(number_format($results['turnout_percentage'], 2)) ?>%</div>
                </article>
            </div>

            <?php if ($election['status'] === 'active'): ?>
                <div class="alert alert-info">
                    <strong>Live Aggregate View:</strong> This election is currently active. Results are visible only to administrators and are hidden from students until completed, ended, and published.
                </div>
            <?php endif; ?>

            <div class="charts-grid">
                <section class="panel-card">
                    <div class="panel-header">
                        <h2 class="panel-title">Candidate Vote Distribution (Bar)</h2>
                    </div>
                    <?php if (empty($candidates)): ?>
                        <p class="empty-state">No candidates registered for this election.</p>
                    <?php else: ?>
                        <div class="chart-container">
                            <canvas id="candidateBarChart"></canvas>
                        </div>
                    <?php endif; ?>
                </section>

                <section class="panel-card">
                    <div class="panel-header">
                        <h2 class="panel-title">Vote Share (Doughnut)</h2>
                    </div>
                    <?php if (empty($candidates) || $results['total_votes_cast'] === 0): ?>
                        <p class="empty-state">No votes recorded yet to render share chart.</p>
                    <?php else: ?>
                        <div class="chart-container">
                            <canvas id="candidateDoughnutChart"></canvas>
                        </div>
                    <?php endif; ?>
                </section>
            </div>

            <section class="panel-card">
                <div class="panel-header">
                    <h2 class="panel-title">Candidate-Wise Breakdown</h2>
                </div>

                <?php if (empty($candidates)): ?>
                    <p class="empty-state">No candidates registered for this election.</p>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="data-table">
                            <thead>
                                <tr>
                                    <th>Candidate</th>
                                    <th>Votes</th>
                                    <th>Vote Share</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($candidates as $cand): ?>
                                    <tr>
                                        <td>
                                            <div class="candidate-row">
                                                <?php if (!empty($cand['photo'])): ?>
                                                    <img src="../../<?= e($cand['photo']) ?>" alt="" class="candidate-thumb">
                                                <?php else: ?>
                                                    <span class="candidate-placeholder"><?= e(strtoupper(substr($cand['candidate_name'], 0, 1))) ?></span>
                                                <?php endif; ?>
                                                <strong><?= e($cand['candidate_name']) ?></strong>
                                            </div>
                                        </td>
                                        <td><strong><?= e((string) $cand['vote_count']) ?></strong></td>
                                        <td>
                                            <div class="progress-wrap">
                                                <div class="progress-bar" style="width: <?= e((string) min(100, $cand['percentage'])) ?>%;"></div>
                                            </div>
                                            <span class="form-hint"><?= e(number_format($cand['percentage'], 2)) ?>%</span>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </section>
        <?php endif; ?>
    </main>
</div>

<?php if (!empty($candidates)): ?>
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.4/dist/chart.umd.min.js"></script>
    <script>
        (function () {
            const labels = <?= json_encode($chartLabels, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;
            const counts = <?= json_encode($chartCounts, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;
            const palette = ['#2563EB', '#0F172A', '#3B82F6', '#1E293B', '#60A5FA', '#334155', '#93C5FD'];

            const barCanvas = document.getElementById('candidateBarChart');
            if (barCanvas && typeof Chart !== 'undefined') {
                new Chart(barCanvas, {
                    type: 'bar',
                    data: {
                        labels: labels,
                        datasets: [{
                            label: 'Votes',
                            data: counts,
                            backgroundColor: '#2563EB',
                            borderRadius: 6
                        }]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        plugins: { legend: { display: false } },
                        scales: {
                            y: { beginAtZero: true, ticks: { precision: 0 } }
                        }
                    }
                });
            }

            const doughnutCanvas = document.getElementById('candidateDoughnutChart');
            if (doughnutCanvas && typeof Chart !== 'undefined') {
                new Chart(doughnutCanvas, {
                    type: 'doughnut',
                    data: {
                        labels: labels,
                        datasets: [{
                            data: counts,
                            backgroundColor: labels.map((_, idx) => palette[idx % palette.length]),
                            borderWidth: 2,
                            borderColor: '#FFFFFF'
                        }]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        plugins: {
                            legend: { position: 'bottom' }
                        }
                    }
                });
            }
        })();
    </script>
<?php endif; ?>

<?php
require_once __DIR__ . '/../../includes/footer.php';
?>
