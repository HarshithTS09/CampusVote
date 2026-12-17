<?php
/**
 * CampusVote - Student Published Results Page
 *
 * Strictly enforces that students can view results ONLY when:
 *   1. Election status === 'published'
 *   2. Current DB time is strictly past end_datetime
 * Never queries or renders unpublished vote counts in HTML or JS.
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/results_helpers.php';
require_once __DIR__ . '/../config/database.php';

requireRole('student', '..');

$electionId = filter_var($_GET['election_id'] ?? '', FILTER_VALIDATE_INT);
$hasParam   = isset($_GET['election_id']) && $_GET['election_id'] !== '';

$electionList     = [];
$publishedResults = null;
$notPublishedMsg  = null;
$dbError          = null;

try {
    $pdo = getDatabaseConnection();

    if ($hasParam) {
        if ($electionId === false || $electionId <= 0) {
            $notPublishedMsg = 'Results have not yet been published.';
        } else {
            $elStmt = $pdo->prepare(
                'SELECT id, title, description, start_datetime, end_datetime, status, NOW() AS db_now
                 FROM elections
                 WHERE id = :id
                 LIMIT 1'
            );
            $elStmt->execute([':id' => $electionId]);
            $election = $elStmt->fetch();

            if (!$election || !canStudentViewPublishedResults($election)) {
                // Do not query votes or candidate tallies for unpublished elections
                $notPublishedMsg = 'Results have not yet been published.';
            } else {
                $publishedResults = getElectionAggregateResults($pdo, (int) $electionId);
            }
        }
    } else {
        $electionList = $pdo->query(
            "SELECT id, title, description, start_datetime, end_datetime, status, NOW() AS db_now
             FROM elections
             WHERE status <> 'draft'
             ORDER BY end_datetime DESC"
        )->fetchAll();
    }
} catch (Throwable $e) {
    error_log('[CampusVote Student Results Error] ' . $e->getMessage());
    $dbError = 'Unable to load election results right now.';
}

$pageTitle  = 'Election Results – CampusVote';
$activePage = 'dashboard';
$basePath   = '..';

require_once __DIR__ . '/../includes/header.php';
?>

<main class="dashboard-section">
    <div class="container">
        <div class="dashboard-header">
            <div>
                <h1 class="dashboard-title">
                    <?= $publishedResults !== null ? e($publishedResults['election']['title']) . ' – Results' : 'Official Election Results' ?>
                </h1>
                <p class="dashboard-subtitle">Published campus election outcomes</p>
            </div>
            <div class="admin-header-actions">
                <?php if ($hasParam): ?>
                    <a href="results.php" class="btn btn-outline btn-sm">All Elections</a>
                <?php endif; ?>
                <a href="dashboard.php" class="btn btn-outline btn-sm">Back to Dashboard</a>
            </div>
        </div>

        <?php if ($dbError !== null): ?>
            <div class="alert alert-error" role="alert"><?= e($dbError) ?></div>
        <?php endif; ?>

        <?php if ($notPublishedMsg !== null): ?>
            <section class="panel-card">
                <div class="panel-header">
                    <h2 class="panel-title">Results Unavailable</h2>
                    <span class="status-badge badge-slate">Unpublished</span>
                </div>
                <p class="card-text"><?= e($notPublishedMsg) ?></p>
            </section>
        <?php elseif ($publishedResults !== null): ?>
            <?php
            $candidates  = $publishedResults['candidates'];
            $chartLabels = array_map(static fn (array $c): string => $c['candidate_name'], $candidates);
            $chartCounts = array_map(static fn (array $c): int => $c['vote_count'], $candidates);
            ?>
            <div class="stats-grid-4">
                <article class="info-card">
                    <div class="info-label">Eligible Voters</div>
                    <div class="stat-number"><?= e((string) $publishedResults['total_eligible']) ?></div>
                </article>
                <article class="info-card">
                    <div class="info-label">Total Votes Cast</div>
                    <div class="stat-number stat-accent"><?= e((string) $publishedResults['total_votes_cast']) ?></div>
                </article>
                <article class="info-card">
                    <div class="info-label">Pending Voters</div>
                    <div class="stat-number"><?= e((string) $publishedResults['pending_voters']) ?></div>
                </article>
                <article class="info-card">
                    <div class="info-label">Voter Turnout</div>
                    <div class="stat-number"><?= e(number_format($publishedResults['turnout_percentage'], 2)) ?>%</div>
                </article>
            </div>

            <?php if (!empty($candidates)): ?>
                <section class="panel-card">
                    <div class="panel-header">
                        <h2 class="panel-title">Vote Distribution</h2>
                    </div>
                    <div class="chart-container">
                        <canvas id="studentResultsChart"></canvas>
                    </div>
                </section>
            <?php endif; ?>

            <section class="panel-card">
                <div class="panel-header">
                    <h2 class="panel-title">Candidate Tallies</h2>
                    <span class="status-badge badge-navy">Published</span>
                </div>

                <?php if (empty($candidates)): ?>
                    <p class="empty-state">No candidates were registered for this election.</p>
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
                                                    <img src="../<?= e($cand['photo']) ?>" alt="" class="candidate-thumb">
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

            <?php if (!empty($candidates)): ?>
                <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.4/dist/chart.umd.min.js"></script>
                <script>
                    (function () {
                        const labels = <?= json_encode($chartLabels, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;
                        const counts = <?= json_encode($chartCounts, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;
                        const canvas = document.getElementById('studentResultsChart');
                        if (canvas && typeof Chart !== 'undefined') {
                            new Chart(canvas, {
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
                    })();
                </script>
            <?php endif; ?>
        <?php else: ?>
            <section class="panel-card">
                <?php if (empty($electionList)): ?>
                    <p class="empty-state">No elections available.</p>
                <?php else: ?>
                    <div class="election-cards-grid">
                        <?php foreach ($electionList as $el): ?>
                            <?php $isPublished = canStudentViewPublishedResults($el); ?>
                            <article class="election-card">
                                <div class="election-card-top">
                                    <div>
                                        <h2 class="election-card-title"><?= e($el['title']) ?></h2>
                                        <p class="form-hint">Ended: <?= e($el['end_datetime']) ?></p>
                                    </div>
                                    <?php if ($isPublished): ?>
                                        <span class="status-badge badge-navy">Published</span>
                                    <?php else: ?>
                                        <span class="status-badge badge-slate">Unpublished</span>
                                    <?php endif; ?>
                                </div>

                                <div class="election-card-footer">
                                    <?php if ($isPublished): ?>
                                        <p class="form-hint">Official results are available.</p>
                                        <a href="results.php?election_id=<?= e((string) $el['id']) ?>" class="btn btn-primary btn-sm">View Results</a>
                                    <?php else: ?>
                                        <p class="form-hint">Results have not yet been published.</p>
                                    <?php endif; ?>
                                </div>
                            </article>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </section>
        <?php endif; ?>
    </div>
</main>

<?php
require_once __DIR__ . '/../includes/footer.php';
?>
