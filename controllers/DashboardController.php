<?php

/**
 * Dashboard Controller
 *
 * Provides data aggregation for the admin dashboard.
 * Collects lead statistics, charts data, and recent activity.
 *
 * @package LeadManagement\Controllers
 */

require_once __DIR__ . '/../models/Lead.php';
require_once __DIR__ . '/../models/LeadAssignment.php';
require_once __DIR__ . '/../controllers/AuthController.php';

class DashboardController
{
    /** @var Lead Lead model instance */
    private $leadModel;

    /** @var PDO Database connection */
    private $db;

    /**
     * Constructor.
     *
     * @param PDO $db
     */
    public function __construct(PDO $db)
    {
        $this->db = $db;
        $this->leadModel = new Lead($db);
    }

    /**
     * Display the admin dashboard with stats and charts.
     *
     * @return void
     */
    public function index(): void
    {
        AuthController::requireAuth();

        // Summary card data
        $totalLeads     = $this->leadModel->getTotalCount();
        $newLeadsToday  = $this->leadModel->getNewLeadsToday();
        $leadsThisWeek  = $this->leadModel->getLeadsThisWeek();
        $leadsThisMonth = $this->leadModel->getLeadsThisMonth();
        $conversionRate = $this->leadModel->getConversionRate();

        // Enhanced summary card data
        $newLeadsYesterday = $this->leadModel->getNewLeadsYesterday();
        $lastMonthTotal    = $this->leadModel->getLastMonthTotalCount();
        $lossRate          = $this->leadModel->getLossRate();

        // Trend percentage (month-over-month growth)
        $trendPercent = $lastMonthTotal > 0
            ? round((($totalLeads - $lastMonthTotal) / $lastMonthTotal) * 100, 1)
            : 0;

        // Chart data
        $statusCounts        = $this->leadModel->getCountByStatus();
        $sourceCounts        = $this->leadModel->getCountBySource();
        $captureSourceCounts = $this->leadModel->getCountByCaptureSource();
        $statusColors        = $this->leadModel->getStatusColors();
        $priorityCounts      = $this->leadModel->getCountByPriority();
        $trendData           = $this->leadModel->getLeadsTrendDaily(30);

        // Derived stats
        $convertedCount = $statusCounts['Converted'] ?? 0;
        $lostCount      = $statusCounts['Lost'] ?? 0;

        // Agent performance
        $agentPerformance = $this->leadModel->getAgentPerformance();

        // Recent leads
        $recentLeads = $this->leadModel->getRecentLeads(10);

        // JSON-encode chart data for JavaScript
        $statusLabels   = json_encode(array_keys($statusCounts));
        $statusData     = json_encode(array_values($statusCounts));
        $statusColorsJs = json_encode(array_values(
            // Map status colors in same order as statusCounts keys
            array_map(function ($name) use ($statusColors) {
                return $statusColors[$name] ?? '#6c757d';
            }, array_keys($statusCounts))
        ));
        $sourceLabels   = json_encode(array_keys($sourceCounts));
        $sourceData     = json_encode(array_values($sourceCounts));
        $trendLabels    = json_encode(array_column($trendData, 'date'));
        $trendValues    = json_encode(array_column($trendData, 'count'));
        $priorityLabels = json_encode(array_keys($priorityCounts));
        $priorityData   = json_encode(array_values($priorityCounts));

        // CSRF token for any forms
        $csrfToken = AuthController::generateCsrfToken();

        // Assignment overview data
        $assignmentStats = [];
        if (AccessControl::hasPermission('leads.assign')) {
            $assignmentModel = new LeadAssignment($this->db);
            $assignmentStats = $assignmentModel->getAssignmentStats();
        }

        // Page meta
        $pageTitle = 'Dashboard';
        $currentPage = 'dashboard';

        require __DIR__ . '/../views/dashboard/index.php';
    }
}
