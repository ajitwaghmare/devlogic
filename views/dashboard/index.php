<?php
/**
 * Dashboard View (Enhanced)
 *
 * Comprehensive admin dashboard with summary cards, charts, breakdown tables,
 * agent performance, and recent leads.
 *
 * Variables: $totalLeads, $newLeadsToday, $newLeadsYesterday, $convertedCount,
 *            $lostCount, $conversionRate, $lossRate, $leadsThisWeek, $leadsThisMonth,
 *            $trendPercent, $lastMonthTotal, $statusCounts, $sourceCounts,
 *            $captureSourceCounts, $priorityCounts, $agentPerformance,
 *            $statusLabels, $statusData, $statusColorsJs, $sourceLabels, $sourceData,
 *            $trendLabels, $trendValues, $priorityLabels, $priorityData,
 *            $recentLeads, $csrfToken, $pageTitle, $currentPage.
 *
 * @package LeadManagement\Views\Dashboard
 */

// Helper function for safe output
$e = function ($val) {
    return htmlspecialchars((string) $val, ENT_QUOTES, 'UTF-8');
};

// Priority badge class helper
$priorityBadge = function (string $priority) {
    $map = ['Low' => 'badge-low', 'Medium' => 'badge-medium', 'High' => 'badge-high', 'Urgent' => 'badge-urgent'];
    return $map[$priority] ?? 'badge-low';
};

// Score bar color helper
$scoreColor = function (int $score) {
    if ($score >= 76) return 'bar-success';
    if ($score >= 51) return 'bar-info';
    if ($score >= 26) return 'bar-warning';
    return 'bar-danger';
};

// Start output buffering so we can inject into layout
ob_start();
?>

<!-- Assignment Alert -->
<?php if (!empty($assignmentStats) && ($assignmentStats['unassigned_count'] ?? 0) > 0): ?>
<div class="unassigned-alert">
    <span class="count"><?php echo (int) $assignmentStats['unassigned_count']; ?></span>
    <div>
        <strong>Leads Need Assignment</strong><br>
        <small>
            <?php echo (int) $assignmentStats['assigned_today']; ?> assigned today
            &middot;
            <a href="<?php echo url('/assignments/unassigned'); ?>">View Unassigned</a>
            &middot;
            <a href="<?php echo url('/assignments'); ?>">Assignment Dashboard</a>
        </small>
    </div>
</div>
<?php endif; ?>

<!-- ============================================================
     Summary Cards (6 cards)
     ============================================================ -->
<div class="dashboard-cards">
    <div class="card card-primary">
        <div class="card-icon">&#9733;</div>
        <div class="card-body">
            <h3><?php echo $e($totalLeads); ?></h3>
            <p>Total Leads</p>
            <?php if ($trendPercent > 0): ?>
                <span class="card-trend up">&#9650; <?php echo $e($trendPercent); ?>% vs last month</span>
            <?php elseif ($trendPercent < 0): ?>
                <span class="card-trend down">&#9660; <?php echo $e(abs($trendPercent)); ?>% vs last month</span>
            <?php else: ?>
                <span class="card-trend neutral">&#8212; No change vs last month</span>
            <?php endif; ?>
        </div>
    </div>
    <div class="card card-info">
        <div class="card-icon">&#9728;</div>
        <div class="card-body">
            <h3><?php echo $e($newLeadsToday); ?></h3>
            <p>New Today</p>
            <span class="card-trend neutral">Yesterday: <?php echo $e($newLeadsYesterday); ?></span>
        </div>
    </div>
    <div class="card card-success">
        <div class="card-icon">&#10003;</div>
        <div class="card-body">
            <h3><?php echo $e($convertedCount); ?></h3>
            <p>Converted</p>
            <span class="card-trend up"><?php echo $e($conversionRate); ?>% conversion rate</span>
        </div>
    </div>
    <div class="card card-danger">
        <div class="card-icon">&#10007;</div>
        <div class="card-body">
            <h3><?php echo $e($lostCount); ?></h3>
            <p>Lost</p>
            <span class="card-trend down"><?php echo $e($lossRate); ?>% loss rate</span>
        </div>
    </div>
    <div class="card card-warning">
        <div class="card-icon">&#128197;</div>
        <div class="card-body">
            <h3><?php echo $e($leadsThisWeek); ?></h3>
            <p>This Week</p>
        </div>
    </div>
    <div class="card card-dark">
        <div class="card-icon">&#128200;</div>
        <div class="card-body">
            <h3><?php echo $e($leadsThisMonth); ?></h3>
            <p>This Month</p>
        </div>
    </div>
</div>

<!-- ============================================================
     Quick Stats Row
     ============================================================ -->
<div class="stats-row">
    <div class="stat-item">
        <span class="stat-value"><?php echo $e($conversionRate); ?>%</span>
        <span class="stat-label">Conversion Rate</span>
    </div>
    <div class="stat-item">
        <span class="stat-value"><?php echo $e($leadsThisWeek); ?></span>
        <span class="stat-label">This Week</span>
    </div>
    <div class="stat-item">
        <span class="stat-value"><?php echo $e($leadsThisMonth); ?></span>
        <span class="stat-label">This Month</span>
    </div>
</div>

<!-- ============================================================
     Charts Row 1: Status + Source
     ============================================================ -->
<div class="charts-row">
    <div class="chart-container">
        <h3>Leads by Status</h3>
        <canvas id="statusChart" width="400" height="300"></canvas>
    </div>
    <div class="chart-container">
        <h3>Leads by Source</h3>
        <canvas id="sourceChart" width="400" height="300"></canvas>
    </div>
</div>

<!-- ============================================================
     Trend Chart (full width)
     ============================================================ -->
<div class="section-card" style="margin-bottom: 25px;">
    <div class="section-header">
        <h3>Lead Trend &mdash; Last 30 Days</h3>
    </div>
    <canvas id="trendChart" width="800" height="250"></canvas>
</div>

<!-- ============================================================
     Charts Row 2: Priority + Capture Channel
     ============================================================ -->
<div class="charts-row">
    <div class="chart-container">
        <h3>Priority Distribution</h3>
        <canvas id="priorityChart" width="400" height="300"></canvas>
    </div>
    <div class="chart-container">
        <h3>Leads by Capture Channel</h3>
        <?php if (!empty($captureSourceCounts)): ?>
        <div class="dashboard-cards" style="margin-bottom: 0;">
            <?php
            $channelIcons = [
                'manual'     => '&#9998;',
                'web_form'   => '&#127760;',
                'api'        => '&#128268;',
                'csv_import' => '&#128196;',
            ];
            $channelLabels = [
                'manual'     => 'Manual Entry',
                'web_form'   => 'Web Form',
                'api'        => 'API',
                'csv_import' => 'CSV Import',
            ];
            $channelColors = [
                'manual'     => 'card-primary',
                'web_form'   => 'card-info',
                'api'        => 'card-success',
                'csv_import' => 'card-danger',
            ];
            foreach ($captureSourceCounts as $channel => $count): ?>
            <div class="card <?php echo $channelColors[$channel] ?? 'card-primary'; ?>" style="padding: 12px 15px;">
                <div class="card-icon" style="font-size: 1.4rem; width: 36px; height: 36px;"><?php echo $channelIcons[$channel] ?? '&#9679;'; ?></div>
                <div class="card-body">
                    <h3 style="font-size: 1.2rem;"><?php echo $e($count); ?></h3>
                    <p><?php echo $e($channelLabels[$channel] ?? ucfirst($channel)); ?></p>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
        <?php else: ?>
        <p class="text-muted">No capture data available.</p>
        <?php endif; ?>
    </div>
</div>

<!-- ============================================================
     Summary Tables: Status + Source Breakdown
     ============================================================ -->
<div class="summary-tables-row">
    <!-- Status Breakdown -->
    <div class="section-card">
        <div class="section-header">
            <h3>Leads by Status</h3>
        </div>
        <table class="summary-table">
            <thead>
                <tr>
                    <th>Status</th>
                    <th>Count</th>
                    <th class="pct-cell">Distribution</th>
                </tr>
            </thead>
            <tbody>
                <?php if (!empty($statusCounts)):
                    foreach ($statusCounts as $status => $count):
                        $pct = $totalLeads > 0 ? round(($count / $totalLeads) * 100, 1) : 0;
                ?>
                <tr>
                    <td><span class="badge badge-<?php echo strtolower($e($status)); ?>"><?php echo $e($status); ?></span></td>
                    <td><?php echo $e($count); ?></td>
                    <td class="pct-cell">
                        <div class="pct-bar-wrapper">
                            <div class="progress-bar-container">
                                <div class="progress-bar bar-info" style="width: <?php echo $pct; ?>%"></div>
                            </div>
                            <span class="pct-text"><?php echo $e($pct); ?>%</span>
                        </div>
                    </td>
                </tr>
                <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>

    <!-- Source Breakdown -->
    <div class="section-card">
        <div class="section-header">
            <h3>Leads by Source</h3>
        </div>
        <table class="summary-table">
            <thead>
                <tr>
                    <th>Source</th>
                    <th>Count</th>
                    <th class="pct-cell">Distribution</th>
                </tr>
            </thead>
            <tbody>
                <?php if (!empty($sourceCounts)):
                    foreach ($sourceCounts as $source => $count):
                        $pct = $totalLeads > 0 ? round(($count / $totalLeads) * 100, 1) : 0;
                ?>
                <tr>
                    <td><?php echo $e($source); ?></td>
                    <td><?php echo $e($count); ?></td>
                    <td class="pct-cell">
                        <div class="pct-bar-wrapper">
                            <div class="progress-bar-container">
                                <div class="progress-bar" style="width: <?php echo $pct; ?>%"></div>
                            </div>
                            <span class="pct-text"><?php echo $e($pct); ?>%</span>
                        </div>
                    </td>
                </tr>
                <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- ============================================================
     Top Performing Agents Table
     ============================================================ -->
<div class="section-card">
    <div class="section-header">
        <h3>Top Performing Agents</h3>
    </div>
    <div class="table-responsive">
        <table>
            <thead>
                <tr>
                    <th>Agent</th>
                    <th>Assigned Leads</th>
                    <th>Converted</th>
                    <th>Conversion Rate</th>
                    <th>Avg Score</th>
                </tr>
            </thead>
            <tbody>
                <?php if (!empty($agentPerformance)): ?>
                    <?php foreach ($agentPerformance as $agent):
                        $agentConvRate = (int) $agent['assigned_count'] > 0
                            ? round(((int) $agent['converted_count'] / (int) $agent['assigned_count']) * 100, 1)
                            : 0;
                    ?>
                    <tr>
                        <td><strong><?php echo $e($agent['username']); ?></strong></td>
                        <td><?php echo $e($agent['assigned_count']); ?></td>
                        <td><?php echo $e($agent['converted_count']); ?></td>
                        <td>
                            <div class="pct-bar-wrapper">
                                <div class="progress-bar-container">
                                    <div class="progress-bar bar-success" style="width: <?php echo $agentConvRate; ?>%"></div>
                                </div>
                                <span class="pct-text"><?php echo $e($agentConvRate); ?>%</span>
                            </div>
                        </td>
                        <td>
                            <div class="score-bar-wrapper">
                                <span class="score-value"><?php echo $e($agent['avg_score'] ?? 0); ?></span>
                                <div class="progress-bar-container">
                                    <div class="progress-bar <?php echo $scoreColor((int) ($agent['avg_score'] ?? 0)); ?>" style="width: <?php echo min(100, (float) ($agent['avg_score'] ?? 0)); ?>%"></div>
                                </div>
                            </div>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                <?php else: ?>
                    <tr><td colspan="5" class="text-center text-muted">No agent performance data available.</td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- ============================================================
     Recent Leads Table (Enhanced)
     ============================================================ -->
<div class="section-card">
    <div class="section-header">
        <h3>Recent Leads</h3>
        <a href="<?php echo url('/leads'); ?>" class="btn btn-sm btn-outline">View All</a>
    </div>
    <div class="table-responsive">
        <table>
            <thead>
                <tr>
                    <th>Name</th>
                    <th>Email</th>
                    <th>Company</th>
                    <th>Status</th>
                    <th>Source</th>
                    <th>Priority</th>
                    <th>Score</th>
                    <th>Created</th>
                </tr>
            </thead>
            <tbody>
                <?php if (!empty($recentLeads)): ?>
                    <?php foreach ($recentLeads as $lead): ?>
                    <tr>
                        <td>
                            <a href="<?php echo url('/leads/view/' . (int) $lead['id']); ?>">
                                <?php echo $e(trim(($lead['first_name'] ?? '') . ' ' . ($lead['last_name'] ?? ''))); ?>
                            </a>
                        </td>
                        <td><?php echo $e($lead['email']); ?></td>
                        <td><?php echo $e($lead['company'] ?? '-'); ?></td>
                        <td><span class="badge badge-<?php echo strtolower($lead['status_name'] ?? ''); ?>"><?php echo $e($lead['status_name'] ?? '-'); ?></span></td>
                        <td><?php echo $e($lead['source_name'] ?? '-'); ?></td>
                        <td><span class="badge <?php echo $priorityBadge($lead['priority'] ?? 'Medium'); ?>"><?php echo $e($lead['priority'] ?? '-'); ?></span></td>
                        <td>
                            <?php $score = (int) ($lead['score'] ?? 0); ?>
                            <div class="score-bar-wrapper">
                                <span class="score-value"><?php echo $e($score); ?></span>
                                <div class="progress-bar-container">
                                    <div class="progress-bar <?php echo $scoreColor($score); ?>" style="width: <?php echo $score; ?>%"></div>
                                </div>
                            </div>
                        </td>
                        <td><?php echo $e(date('M d, Y', strtotime($lead['created_at']))); ?></td>
                    </tr>
                    <?php endforeach; ?>
                <?php else: ?>
                    <tr><td colspan="8" class="text-center text-muted">No leads yet. <a href="<?php echo url('/leads/create'); ?>">Add your first lead</a>.</td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- ============================================================
     Chart initialization data (passed to app.js)
     ============================================================ -->
<script>
    window.dashboardData = {
        statusLabels: <?php echo $statusLabels; ?>,
        statusData: <?php echo $statusData; ?>,
        statusColors: <?php echo $statusColorsJs; ?>,
        sourceLabels: <?php echo $sourceLabels; ?>,
        sourceData: <?php echo $sourceData; ?>,
        trendLabels: <?php echo $trendLabels; ?>,
        trendData: <?php echo $trendValues; ?>,
        priorityLabels: <?php echo $priorityLabels; ?>,
        priorityData: <?php echo $priorityData; ?>,
        totalLeads: <?php echo (int) $totalLeads; ?>
    };
</script>

<?php
$content = ob_get_clean();
require __DIR__ . '/../layouts/main.php';
?>
