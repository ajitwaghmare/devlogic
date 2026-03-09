<?php

/**
 * Dashboard Enhancement Feature Tests
 *
 * Comprehensive automation tests for the Enhanced Lead Management Dashboard covering:
 *
 * A. New Lead Model Methods (getNewLeadsYesterday, getLastMonthTotalCount, getLossRate,
 *    getLeadsTrendDaily, getCountByPriority, getAgentPerformance, getStatusColors)
 * B. Enhanced Summary Cards (6 cards: Total, New Today, Converted, Lost, This Week, This Month)
 * C. Trend Indicators (month-over-month percentage, yesterday comparison, conversion/loss rates)
 * D. Chart Data Preparation (status/source/trend/priority JSON encoding, statusColors from DB)
 * E. DashboardController Data Aggregation (all variables passed to view)
 * F. View Structure Integrity (dashboard view, layout, sidebar, CSS, JS files)
 * G. Agent Performance Table (assigned, converted, conversion rate, avg score)
 * H. Summary Breakdown Tables (status & source percentage distribution)
 * I. Recent Leads Table Enhancement (priority badges, score bars, 8 columns)
 * J. Chart Canvas Elements (statusChart, sourceChart, trendChart, priorityChart)
 * K. JavaScript Chart Initialization Logic (null safety, data labels, center text)
 * L. CSS Styles for New Components (card-trend, card-warning, card-dark, progress-bar, etc.)
 * M. Lead Trend Daily Gap Filling (zero-fill missing dates, sorted ASC)
 * N. Priority Distribution Ordering (Low, Medium, High, Urgent)
 * O. Status Colors from Database (hex format, mapped by name)
 * P. Loss Rate Calculation (edge cases: zero, 100%, decimal)
 * Q. Agent Performance Edge Cases (inactive users, unassigned leads, multiple agents)
 * R. Dashboard Data JSON Contract (window.dashboardData structure)
 * S. Capture Channel Cards (manual, web_form, api, csv_import)
 * T. Quick Stats Row (conversion rate, this week, this month)
 * U. Schema Integrity (lead_statuses.color column, lead_statuses.is_won/is_lost flags)
 *
 * PHP 7.2 compatible — no arrow functions or typed properties.
 *
 * @package LeadManagement\Tests\Unit
 */

use PHPUnit\Framework\TestCase;

class DashboardEnhancementTest extends TestCase
{
    /** @var PDO */
    private static $db;

    /** @var Lead */
    private $leadModel;

    /** @var int */
    private $testUserId;

    /** @var int */
    private $secondUserId;

    public static function setUpBeforeClass(): void
    {
        self::$db = getTestConnection();
    }

    protected function setUp(): void
    {
        cleanTestDatabase(self::$db);
        $this->leadModel = new Lead(self::$db);

        // Create primary test user
        $userModel = new User(self::$db);
        $this->testUserId = $userModel->create('dashagent1', 'dash1@test.com', 'password', 'admin');

        // Create secondary test user
        $this->secondUserId = $userModel->create('dashagent2', 'dash2@test.com', 'password', 'sales_manager');
    }

    /**
     * Helper: create a lead with sensible defaults.
     */
    private function createLead(array $overrides = []): int
    {
        return $this->leadModel->create(array_merge([
            'first_name' => 'Dash',
            'last_name'  => 'Test',
            'email'      => 'dash-' . uniqid() . '@test.com',
            'source'     => 'Website',
            'status'     => 'New',
            'priority'   => 'Medium',
            'score'      => 50,
            'created_by' => $this->testUserId,
        ], $overrides));
    }

    /**
     * Helper: create a lead with a specific past creation date.
     */
    private function createLeadWithDate(string $date, array $overrides = []): int
    {
        $id = $this->createLead($overrides);
        self::$db->prepare("UPDATE leads SET created_at = ? WHERE id = ?")
            ->execute([$date . ' 12:00:00', $id]);
        return $id;
    }

    // ==================================================================
    // A. New Lead Model Methods — getNewLeadsYesterday
    // ==================================================================

    /** @test A1 */
    public function testNewLeadsYesterdayReturnsZeroWhenNoLeads(): void
    {
        $this->assertEquals(0, $this->leadModel->getNewLeadsYesterday());
    }

    /** @test A2 */
    public function testNewLeadsYesterdayDoesNotCountTodayLeads(): void
    {
        $this->createLead();
        $this->createLead();
        $this->assertEquals(0, $this->leadModel->getNewLeadsYesterday());
    }

    /** @test A3 */
    public function testNewLeadsYesterdayCountsYesterdayLeads(): void
    {
        $yesterday = date('Y-m-d', strtotime('-1 day'));
        $this->createLeadWithDate($yesterday);
        $this->createLeadWithDate($yesterday);
        $this->createLeadWithDate($yesterday);

        $this->assertEquals(3, $this->leadModel->getNewLeadsYesterday());
    }

    /** @test A4 */
    public function testNewLeadsYesterdayExcludesOlderLeads(): void
    {
        $twoDaysAgo = date('Y-m-d', strtotime('-2 days'));
        $yesterday = date('Y-m-d', strtotime('-1 day'));
        $this->createLeadWithDate($twoDaysAgo);
        $this->createLeadWithDate($yesterday);

        $this->assertEquals(1, $this->leadModel->getNewLeadsYesterday());
    }

    /** @test A5 */
    public function testNewLeadsYesterdayExcludesSoftDeleted(): void
    {
        $yesterday = date('Y-m-d', strtotime('-1 day'));
        $id = $this->createLeadWithDate($yesterday);
        $this->createLeadWithDate($yesterday);

        $this->leadModel->delete($id);

        $this->assertEquals(1, $this->leadModel->getNewLeadsYesterday());
    }

    // ==================================================================
    // A. getLastMonthTotalCount
    // ==================================================================

    /** @test A6 */
    public function testLastMonthTotalReturnsZeroWhenNoLeads(): void
    {
        $this->assertEquals(0, $this->leadModel->getLastMonthTotalCount());
    }

    /** @test A7 */
    public function testLastMonthTotalExcludesCurrentMonthLeads(): void
    {
        // Leads created today are in the current month
        $this->createLead();
        $this->createLead();

        $this->assertEquals(0, $this->leadModel->getLastMonthTotalCount());
    }

    /** @test A8 */
    public function testLastMonthTotalCountsLeadsBeforeThisMonth(): void
    {
        $lastMonth = date('Y-m-d', strtotime('first day of last month'));
        $this->createLeadWithDate($lastMonth);
        $this->createLeadWithDate($lastMonth);
        $this->createLead(); // today — excluded

        $this->assertEquals(2, $this->leadModel->getLastMonthTotalCount());
    }

    /** @test A9 */
    public function testLastMonthTotalIncludesAllMonthsBefore(): void
    {
        $twoMonthsAgo = date('Y-m-d', strtotime('first day of -2 months'));
        $lastMonth = date('Y-m-d', strtotime('first day of last month'));
        $this->createLeadWithDate($twoMonthsAgo);
        $this->createLeadWithDate($lastMonth);

        $this->assertEquals(2, $this->leadModel->getLastMonthTotalCount());
    }

    /** @test A10 */
    public function testLastMonthTotalExcludesSoftDeleted(): void
    {
        $lastMonth = date('Y-m-d', strtotime('first day of last month'));
        $id = $this->createLeadWithDate($lastMonth);
        $this->createLeadWithDate($lastMonth);

        $this->leadModel->delete($id);

        $this->assertEquals(1, $this->leadModel->getLastMonthTotalCount());
    }

    // ==================================================================
    // A. getLossRate
    // ==================================================================

    /** @test A11 */
    public function testLossRateZeroWithNoLeads(): void
    {
        $this->assertEquals(0.0, $this->leadModel->getLossRate());
    }

    /** @test A12 */
    public function testLossRateZeroWhenNoLostLeads(): void
    {
        $this->createLead(['status' => 'New']);
        $this->createLead(['status' => 'Converted']);

        $this->assertEquals(0.0, $this->leadModel->getLossRate());
    }

    /** @test A13 */
    public function testLossRateCalculatesCorrectly(): void
    {
        // 2 out of 5 = 40.0%
        $this->createLead(['status' => 'New']);
        $this->createLead(['status' => 'Contacted']);
        $this->createLead(['status' => 'Converted']);
        $this->createLead(['status' => 'Lost']);
        $this->createLead(['status' => 'Lost']);

        $this->assertEquals(40.0, $this->leadModel->getLossRate());
    }

    /** @test A14 */
    public function testLossRateHundredPercent(): void
    {
        $this->createLead(['status' => 'Lost']);
        $this->createLead(['status' => 'Lost']);

        $this->assertEquals(100.0, $this->leadModel->getLossRate());
    }

    /** @test A15 */
    public function testLossRateWithDecimalPrecision(): void
    {
        // 1 out of 3 = 33.3%
        $this->createLead(['status' => 'New']);
        $this->createLead(['status' => 'Converted']);
        $this->createLead(['status' => 'Lost']);

        $this->assertEquals(33.3, $this->leadModel->getLossRate());
    }

    /** @test A16 */
    public function testLossRateExcludesSoftDeletedLeads(): void
    {
        $id = $this->createLead(['status' => 'Lost']);
        $this->createLead(['status' => 'New']);
        $this->createLead(['status' => 'Lost']);

        $this->leadModel->delete($id);

        // 1 lost out of 2 active = 50.0%
        $this->assertEquals(50.0, $this->leadModel->getLossRate());
    }

    // ==================================================================
    // B. getLeadsTrendDaily
    // ==================================================================

    /** @test B1 */
    public function testTrendDailyReturnsCorrectNumberOfDays(): void
    {
        $trend = $this->leadModel->getLeadsTrendDaily(30);
        // Should return 31 entries (today + 30 days back)
        $this->assertGreaterThanOrEqual(30, count($trend));
        $this->assertLessThanOrEqual(32, count($trend));
    }

    /** @test B2 */
    public function testTrendDailyWith7Days(): void
    {
        $trend = $this->leadModel->getLeadsTrendDaily(7);
        $this->assertGreaterThanOrEqual(7, count($trend));
    }

    /** @test B3 */
    public function testTrendDailyFillsZeroCountGaps(): void
    {
        // Create only one lead today
        $this->createLead();

        $trend = $this->leadModel->getLeadsTrendDaily(7);

        // Each entry must have 'date' and 'count' keys
        foreach ($trend as $entry) {
            $this->assertArrayHasKey('date', $entry);
            $this->assertArrayHasKey('count', $entry);
            $this->assertIsInt($entry['count']);
            $this->assertGreaterThanOrEqual(0, $entry['count']);
        }

        // Days without leads should have count=0
        $zeroCountDays = array_filter($trend, function ($e) {
            return $e['count'] === 0;
        });
        // At least some days should be zero (we only created 1 lead today)
        $this->assertGreaterThan(0, count($zeroCountDays));
    }

    /** @test B4 */
    public function testTrendDailyDatesAreSortedAscending(): void
    {
        $this->createLead();
        $trend = $this->leadModel->getLeadsTrendDaily(7);

        $dates = array_column($trend, 'date');
        $sorted = $dates;
        sort($sorted);
        $this->assertEquals($sorted, $dates);
    }

    /** @test B5 */
    public function testTrendDailyIncludesToday(): void
    {
        $this->createLead();
        $trend = $this->leadModel->getLeadsTrendDaily(7);

        $today = date('Y-m-d');
        $todayEntries = array_filter($trend, function ($e) use ($today) {
            return $e['date'] === $today;
        });
        $this->assertNotEmpty($todayEntries);
        $todayEntry = array_values($todayEntries)[0];
        $this->assertGreaterThanOrEqual(1, $todayEntry['count']);
    }

    /** @test B6 */
    public function testTrendDailyDateFormatIsYMD(): void
    {
        $trend = $this->leadModel->getLeadsTrendDaily(5);
        foreach ($trend as $entry) {
            $this->assertRegExp('/^\d{4}-\d{2}-\d{2}$/', $entry['date']);
        }
    }

    /** @test B7 */
    public function testTrendDailyCountsMultipleLeadsPerDay(): void
    {
        $this->createLead();
        $this->createLead();
        $this->createLead();

        $trend = $this->leadModel->getLeadsTrendDaily(1);
        $today = date('Y-m-d');
        $todayEntries = array_filter($trend, function ($e) use ($today) {
            return $e['date'] === $today;
        });
        if (!empty($todayEntries)) {
            $this->assertGreaterThanOrEqual(3, array_values($todayEntries)[0]['count']);
        }
    }

    /** @test B8 */
    public function testTrendDailyExcludesSoftDeleted(): void
    {
        $id1 = $this->createLead();
        $this->createLead();
        $this->leadModel->delete($id1);

        $trend = $this->leadModel->getLeadsTrendDaily(1);
        $today = date('Y-m-d');
        $todayEntries = array_filter($trend, function ($e) use ($today) {
            return $e['date'] === $today;
        });
        if (!empty($todayEntries)) {
            // Only 1 active lead
            $this->assertEquals(1, array_values($todayEntries)[0]['count']);
        }
    }

    /** @test B9 */
    public function testTrendDailyReturnsArrayOfAssociativeArrays(): void
    {
        $trend = $this->leadModel->getLeadsTrendDaily(3);
        $this->assertIsArray($trend);
        if (!empty($trend)) {
            $first = $trend[0];
            $this->assertIsArray($first);
            $this->assertArrayHasKey('date', $first);
            $this->assertArrayHasKey('count', $first);
        }
    }

    // ==================================================================
    // C. getCountByPriority
    // ==================================================================

    /** @test C1 */
    public function testCountByPriorityWithNoLeads(): void
    {
        $counts = $this->leadModel->getCountByPriority();
        $this->assertIsArray($counts);
        $this->assertEmpty($counts);
    }

    /** @test C2 */
    public function testCountByPriorityReturnsAssociativeArray(): void
    {
        $this->createLead(['priority' => 'Low']);
        $this->createLead(['priority' => 'Medium']);
        $this->createLead(['priority' => 'High']);
        $this->createLead(['priority' => 'Urgent']);

        $counts = $this->leadModel->getCountByPriority();

        $this->assertIsArray($counts);
        $this->assertArrayHasKey('Low', $counts);
        $this->assertArrayHasKey('Medium', $counts);
        $this->assertArrayHasKey('High', $counts);
        $this->assertArrayHasKey('Urgent', $counts);
    }

    /** @test C3 */
    public function testCountByPriorityCountsCorrectly(): void
    {
        $this->createLead(['priority' => 'Low']);
        $this->createLead(['priority' => 'Medium']);
        $this->createLead(['priority' => 'Medium']);
        $this->createLead(['priority' => 'High']);
        $this->createLead(['priority' => 'High']);
        $this->createLead(['priority' => 'High']);
        $this->createLead(['priority' => 'Urgent']);

        $counts = $this->leadModel->getCountByPriority();

        $this->assertEquals(1, $counts['Low']);
        $this->assertEquals(2, $counts['Medium']);
        $this->assertEquals(3, $counts['High']);
        $this->assertEquals(1, $counts['Urgent']);
    }

    /** @test C4 */
    public function testCountByPriorityExcludesSoftDeleted(): void
    {
        $id = $this->createLead(['priority' => 'High']);
        $this->createLead(['priority' => 'High']);

        $this->leadModel->delete($id);

        $counts = $this->leadModel->getCountByPriority();
        $this->assertEquals(1, $counts['High']);
    }

    /** @test C5 */
    public function testCountByPriorityOrderedByField(): void
    {
        $this->createLead(['priority' => 'Urgent']);
        $this->createLead(['priority' => 'Low']);
        $this->createLead(['priority' => 'High']);
        $this->createLead(['priority' => 'Medium']);

        $counts = $this->leadModel->getCountByPriority();
        $keys = array_keys($counts);

        // Should be ordered: Low, Medium, High, Urgent
        $expectedOrder = ['Low', 'Medium', 'High', 'Urgent'];
        $this->assertEquals($expectedOrder, $keys);
    }

    /** @test C6 */
    public function testCountByPriorityCanBeJsonEncoded(): void
    {
        $this->createLead(['priority' => 'High']);
        $counts = $this->leadModel->getCountByPriority();

        $labels = json_encode(array_keys($counts));
        $data = json_encode(array_values($counts));

        $this->assertJson($labels);
        $this->assertJson($data);
    }

    // ==================================================================
    // D. getAgentPerformance
    // ==================================================================

    /** @test D1 */
    public function testAgentPerformanceEmptyWhenNoAssignedLeads(): void
    {
        // Create leads without assignment
        $this->createLead();
        $this->createLead();

        $performance = $this->leadModel->getAgentPerformance();
        $this->assertEmpty($performance);
    }

    /** @test D2 */
    public function testAgentPerformanceBasicCounts(): void
    {
        $this->createLead(['status' => 'New', 'assigned_to' => $this->testUserId]);
        $this->createLead(['status' => 'Contacted', 'assigned_to' => $this->testUserId]);
        $this->createLead(['status' => 'Converted', 'assigned_to' => $this->testUserId]);

        $performance = $this->leadModel->getAgentPerformance();

        $this->assertNotEmpty($performance);
        $agent = $performance[0];
        $this->assertEquals('dashagent1', $agent['username']);
        $this->assertEquals(3, (int) $agent['assigned_count']);
        $this->assertEquals(1, (int) $agent['converted_count']);
    }

    /** @test D3 */
    public function testAgentPerformanceMultipleAgents(): void
    {
        $this->createLead(['status' => 'New', 'assigned_to' => $this->testUserId]);
        $this->createLead(['status' => 'Converted', 'assigned_to' => $this->testUserId]);
        $this->createLead(['status' => 'Converted', 'assigned_to' => $this->testUserId]);

        $this->createLead(['status' => 'New', 'assigned_to' => $this->secondUserId]);
        $this->createLead(['status' => 'Contacted', 'assigned_to' => $this->secondUserId]);

        $performance = $this->leadModel->getAgentPerformance();

        $this->assertCount(2, $performance);

        // First agent should have more conversions
        $this->assertEquals(2, (int) $performance[0]['converted_count']);
        $this->assertEquals(0, (int) $performance[1]['converted_count']);
    }

    /** @test D4 */
    public function testAgentPerformanceAvgScore(): void
    {
        $this->createLead(['assigned_to' => $this->testUserId, 'score' => 80]);
        $this->createLead(['assigned_to' => $this->testUserId, 'score' => 60]);

        $performance = $this->leadModel->getAgentPerformance();
        $this->assertNotEmpty($performance);
        $this->assertEquals(70.0, (float) $performance[0]['avg_score']);
    }

    /** @test D5 */
    public function testAgentPerformanceExcludesInactiveUsers(): void
    {
        // Deactivate second user
        self::$db->prepare("UPDATE users SET is_active = 0 WHERE id = ?")
            ->execute([$this->secondUserId]);

        $this->createLead(['assigned_to' => $this->testUserId]);
        $this->createLead(['assigned_to' => $this->secondUserId]);

        $performance = $this->leadModel->getAgentPerformance();

        // Only active user should appear
        $this->assertCount(1, $performance);
        $this->assertEquals('dashagent1', $performance[0]['username']);
    }

    /** @test D6 */
    public function testAgentPerformanceExcludesDeletedUsers(): void
    {
        self::$db->prepare("UPDATE users SET deleted_at = NOW() WHERE id = ?")
            ->execute([$this->secondUserId]);

        $this->createLead(['assigned_to' => $this->testUserId]);
        $this->createLead(['assigned_to' => $this->secondUserId]);

        $performance = $this->leadModel->getAgentPerformance();

        $this->assertCount(1, $performance);
        $this->assertEquals('dashagent1', $performance[0]['username']);
    }

    /** @test D7 */
    public function testAgentPerformanceExcludesDeletedLeads(): void
    {
        $id = $this->createLead(['assigned_to' => $this->testUserId]);
        $this->createLead(['assigned_to' => $this->testUserId]);

        $this->leadModel->delete($id);

        $performance = $this->leadModel->getAgentPerformance();
        $this->assertNotEmpty($performance);
        $this->assertEquals(1, (int) $performance[0]['assigned_count']);
    }

    /** @test D8 */
    public function testAgentPerformanceSortedByConvertedDesc(): void
    {
        // Agent 1: 0 conversions
        $this->createLead(['status' => 'New', 'assigned_to' => $this->testUserId]);

        // Agent 2: 2 conversions
        $this->createLead(['status' => 'Converted', 'assigned_to' => $this->secondUserId]);
        $this->createLead(['status' => 'Converted', 'assigned_to' => $this->secondUserId]);

        $performance = $this->leadModel->getAgentPerformance();

        $this->assertCount(2, $performance);
        $this->assertEquals('dashagent2', $performance[0]['username']);
        $this->assertEquals('dashagent1', $performance[1]['username']);
    }

    /** @test D9 */
    public function testAgentPerformanceReturnsCorrectStructure(): void
    {
        $this->createLead(['assigned_to' => $this->testUserId, 'score' => 75]);

        $performance = $this->leadModel->getAgentPerformance();
        $agent = $performance[0];

        $this->assertArrayHasKey('username', $agent);
        $this->assertArrayHasKey('assigned_count', $agent);
        $this->assertArrayHasKey('converted_count', $agent);
        $this->assertArrayHasKey('avg_score', $agent);
    }

    // ==================================================================
    // E. getStatusColors
    // ==================================================================

    /** @test E1 */
    public function testStatusColorsReturnsAssociativeArray(): void
    {
        $colors = $this->leadModel->getStatusColors();
        $this->assertIsArray($colors);
        $this->assertNotEmpty($colors);
    }

    /** @test E2 */
    public function testStatusColorsContainsAllSeededStatuses(): void
    {
        $colors = $this->leadModel->getStatusColors();

        $this->assertArrayHasKey('New', $colors);
        $this->assertArrayHasKey('Contacted', $colors);
        $this->assertArrayHasKey('Qualified', $colors);
        $this->assertArrayHasKey('Proposal', $colors);
        $this->assertArrayHasKey('Negotiation', $colors);
        $this->assertArrayHasKey('Converted', $colors);
        $this->assertArrayHasKey('Lost', $colors);
    }

    /** @test E3 */
    public function testStatusColorsAreValidHex(): void
    {
        $colors = $this->leadModel->getStatusColors();

        foreach ($colors as $name => $color) {
            $this->assertRegExp(
                '/^#[0-9a-fA-F]{6}$/',
                $color,
                "Color for status '$name' is not valid hex: $color"
            );
        }
    }

    /** @test E4 */
    public function testStatusColorsMatchSeededValues(): void
    {
        $colors = $this->leadModel->getStatusColors();

        // Verify against the seeded values in bootstrap
        $this->assertEquals('#17a2b8', $colors['New']);
        $this->assertEquals('#ffc107', $colors['Contacted']);
        $this->assertEquals('#007bff', $colors['Qualified']);
        $this->assertEquals('#6f42c1', $colors['Proposal']);
        $this->assertEquals('#fd7e14', $colors['Negotiation']);
        $this->assertEquals('#28a745', $colors['Converted']);
        $this->assertEquals('#dc3545', $colors['Lost']);
    }

    /** @test E5 */
    public function testStatusColorsCanBeJsonEncoded(): void
    {
        $colors = $this->leadModel->getStatusColors();
        $json = json_encode(array_values($colors));
        $this->assertJson($json);
    }

    /** @test E6 */
    public function testStatusColorsMappedInPipelineOrder(): void
    {
        $colors = $this->leadModel->getStatusColors();
        $keys = array_keys($colors);

        // Should follow pipeline_order from seeded data
        $expectedOrder = ['New', 'Contacted', 'Qualified', 'Proposal', 'Negotiation', 'Converted', 'Lost'];
        $this->assertEquals($expectedOrder, $keys);
    }

    // ==================================================================
    // F. Enhanced Summary Cards — Trend Percentage Calculation
    // ==================================================================

    /** @test F1 */
    public function testTrendPercentPositiveGrowth(): void
    {
        // Simulate: lastMonthTotal=80, current total=100 → +25%
        $lastMonthTotal = 80;
        $totalLeads = 100;
        $trendPercent = $lastMonthTotal > 0
            ? round((($totalLeads - $lastMonthTotal) / $lastMonthTotal) * 100, 1)
            : 0;

        $this->assertEquals(25.0, $trendPercent);
    }

    /** @test F2 */
    public function testTrendPercentNegativeDecline(): void
    {
        $lastMonthTotal = 100;
        $totalLeads = 75;
        $trendPercent = $lastMonthTotal > 0
            ? round((($totalLeads - $lastMonthTotal) / $lastMonthTotal) * 100, 1)
            : 0;

        $this->assertEquals(-25.0, $trendPercent);
    }

    /** @test F3 */
    public function testTrendPercentZeroWhenNoLastMonthData(): void
    {
        $lastMonthTotal = 0;
        $totalLeads = 50;
        $trendPercent = $lastMonthTotal > 0
            ? round((($totalLeads - $lastMonthTotal) / $lastMonthTotal) * 100, 1)
            : 0;

        $this->assertEquals(0, $trendPercent);
    }

    /** @test F4 */
    public function testTrendPercentZeroWhenNoChange(): void
    {
        $lastMonthTotal = 50;
        $totalLeads = 50;
        $trendPercent = $lastMonthTotal > 0
            ? round((($totalLeads - $lastMonthTotal) / $lastMonthTotal) * 100, 1)
            : 0;

        $this->assertEquals(0.0, $trendPercent);
    }

    /** @test F5 */
    public function testSixSummaryCardsDataRetrieval(): void
    {
        // Create diverse leads to ensure all 6 cards have data
        $this->createLead(['status' => 'New']);
        $this->createLead(['status' => 'Converted']);
        $this->createLead(['status' => 'Lost']);

        $totalLeads = $this->leadModel->getTotalCount();
        $newToday = $this->leadModel->getNewLeadsToday();
        $thisWeek = $this->leadModel->getLeadsThisWeek();
        $thisMonth = $this->leadModel->getLeadsThisMonth();
        $statusCounts = $this->leadModel->getCountByStatus();

        $this->assertEquals(3, $totalLeads);
        $this->assertEquals(3, $newToday);
        $this->assertGreaterThanOrEqual(3, $thisWeek);
        $this->assertGreaterThanOrEqual(3, $thisMonth);
        $this->assertEquals(1, $statusCounts['Converted']);
        $this->assertEquals(1, $statusCounts['Lost']);
    }

    /** @test F6 */
    public function testConversionRateSubtext(): void
    {
        $this->createLead(['status' => 'New']);
        $this->createLead(['status' => 'Converted']);

        $conversionRate = $this->leadModel->getConversionRate();
        $this->assertEquals(50.0, $conversionRate);
    }

    /** @test F7 */
    public function testLossRateSubtext(): void
    {
        $this->createLead(['status' => 'New']);
        $this->createLead(['status' => 'Lost']);

        $lossRate = $this->leadModel->getLossRate();
        $this->assertEquals(50.0, $lossRate);
    }

    // ==================================================================
    // G. Chart Data JSON Encoding
    // ==================================================================

    /** @test G1 */
    public function testStatusChartDataJsonEncoding(): void
    {
        $this->createLead(['status' => 'New']);
        $this->createLead(['status' => 'Contacted']);

        $statusCounts = $this->leadModel->getCountByStatus();
        $statusLabels = json_encode(array_keys($statusCounts));
        $statusData = json_encode(array_values($statusCounts));

        $this->assertJson($statusLabels);
        $this->assertJson($statusData);
        $this->assertContains('New', json_decode($statusLabels, true));
        $this->assertContains('Contacted', json_decode($statusLabels, true));
    }

    /** @test G2 */
    public function testSourceChartDataJsonEncoding(): void
    {
        $this->createLead(['source' => 'Website']);
        $this->createLead(['source' => 'Referral']);

        $sourceCounts = $this->leadModel->getCountBySource();
        $labels = json_encode(array_keys($sourceCounts));
        $data = json_encode(array_values($sourceCounts));

        $this->assertJson($labels);
        $this->assertJson($data);
    }

    /** @test G3 */
    public function testTrendChartDataJsonEncoding(): void
    {
        $this->createLead();
        $trendData = $this->leadModel->getLeadsTrendDaily(7);

        $trendLabels = json_encode(array_column($trendData, 'date'));
        $trendValues = json_encode(array_column($trendData, 'count'));

        $this->assertJson($trendLabels);
        $this->assertJson($trendValues);
    }

    /** @test G4 */
    public function testPriorityChartDataJsonEncoding(): void
    {
        $this->createLead(['priority' => 'Low']);
        $this->createLead(['priority' => 'High']);

        $priorityCounts = $this->leadModel->getCountByPriority();
        $labels = json_encode(array_keys($priorityCounts));
        $data = json_encode(array_values($priorityCounts));

        $this->assertJson($labels);
        $this->assertJson($data);
    }

    /** @test G5 */
    public function testStatusColorsJsonMappedToStatusOrder(): void
    {
        $this->createLead(['status' => 'New']);
        $this->createLead(['status' => 'Lost']);

        $statusCounts = $this->leadModel->getCountByStatus();
        $statusColors = $this->leadModel->getStatusColors();

        // Map colors in same order as statusCounts keys
        $colorsForChart = array_map(function ($name) use ($statusColors) {
            return $statusColors[$name] ?? '#6c757d';
        }, array_keys($statusCounts));

        $json = json_encode(array_values($colorsForChart));
        $this->assertJson($json);

        // Each color should be a valid hex
        foreach ($colorsForChart as $color) {
            $this->assertRegExp('/^#[0-9a-fA-F]{6}$/', $color);
        }
    }

    // ==================================================================
    // H. DashboardController — Method Existence & Data Flow
    // ==================================================================

    /** @test H1 */
    public function testDashboardControllerClassExists(): void
    {
        require_once __DIR__ . '/../../controllers/DashboardController.php';
        $this->assertTrue(class_exists('DashboardController'));
    }

    /** @test H2 */
    public function testDashboardControllerHasIndexMethod(): void
    {
        require_once __DIR__ . '/../../controllers/DashboardController.php';
        $this->assertTrue(method_exists('DashboardController', 'index'));
    }

    /** @test H3 */
    public function testDashboardControllerAcceptsPDO(): void
    {
        require_once __DIR__ . '/../../controllers/DashboardController.php';
        $controller = new DashboardController(self::$db);
        $this->assertInstanceOf('DashboardController', $controller);
    }

    // ==================================================================
    // I. View & File Structure Integrity
    // ==================================================================

    /** @test I1 */
    public function testDashboardViewFileExists(): void
    {
        $this->assertFileExists(__DIR__ . '/../../views/dashboard/index.php');
    }

    /** @test I2 */
    public function testMainLayoutFileExists(): void
    {
        $this->assertFileExists(__DIR__ . '/../../views/layouts/main.php');
    }

    /** @test I3 */
    public function testSidebarPartialFileExists(): void
    {
        $this->assertFileExists(__DIR__ . '/../../views/partials/sidebar.php');
    }

    /** @test I4 */
    public function testAppJsFileExists(): void
    {
        $this->assertFileExists(__DIR__ . '/../../assets/js/app.js');
    }

    /** @test I5 */
    public function testStyleCssFileExists(): void
    {
        $this->assertFileExists(__DIR__ . '/../../assets/css/style.css');
    }

    /** @test I6 */
    public function testDashboardControllerFileExists(): void
    {
        $this->assertFileExists(__DIR__ . '/../../controllers/DashboardController.php');
    }

    /** @test I7 */
    public function testLeadModelFileExists(): void
    {
        $this->assertFileExists(__DIR__ . '/../../models/Lead.php');
    }

    // ==================================================================
    // J. View Content — Dashboard Elements
    // ==================================================================

    /** @test J1 */
    public function testDashboardViewContainsSixSummaryCards(): void
    {
        $content = file_get_contents(__DIR__ . '/../../views/dashboard/index.php');
        // 6 cards: primary, info, success, danger, warning, dark
        $this->assertContains('card-primary', $content);
        $this->assertContains('card-info', $content);
        $this->assertContains('card-success', $content);
        $this->assertContains('card-danger', $content);
        $this->assertContains('card-warning', $content);
        $this->assertContains('card-dark', $content);
    }

    /** @test J2 */
    public function testDashboardViewContainsTrendIndicators(): void
    {
        $content = file_get_contents(__DIR__ . '/../../views/dashboard/index.php');
        $this->assertContains('card-trend', $content);
        $this->assertContains('trendPercent', $content);
    }

    /** @test J3 */
    public function testDashboardViewContainsYesterdayComparison(): void
    {
        $content = file_get_contents(__DIR__ . '/../../views/dashboard/index.php');
        $this->assertContains('Yesterday', $content);
        $this->assertContains('newLeadsYesterday', $content);
    }

    /** @test J4 */
    public function testDashboardViewContainsConversionRateSubtext(): void
    {
        $content = file_get_contents(__DIR__ . '/../../views/dashboard/index.php');
        $this->assertContains('conversion rate', $content);
        $this->assertContains('conversionRate', $content);
    }

    /** @test J5 */
    public function testDashboardViewContainsLossRateSubtext(): void
    {
        $content = file_get_contents(__DIR__ . '/../../views/dashboard/index.php');
        $this->assertContains('loss rate', $content);
        $this->assertContains('lossRate', $content);
    }

    /** @test J6 */
    public function testDashboardViewContainsFourChartCanvases(): void
    {
        $content = file_get_contents(__DIR__ . '/../../views/dashboard/index.php');
        $this->assertContains('id="statusChart"', $content);
        $this->assertContains('id="sourceChart"', $content);
        $this->assertContains('id="trendChart"', $content);
        $this->assertContains('id="priorityChart"', $content);
    }

    /** @test J7 */
    public function testDashboardViewHasQuickStatsRow(): void
    {
        $content = file_get_contents(__DIR__ . '/../../views/dashboard/index.php');
        $this->assertContains('stats-row', $content);
        $this->assertContains('Conversion Rate', $content);
        $this->assertContains('This Week', $content);
        $this->assertContains('This Month', $content);
    }

    /** @test J8 */
    public function testDashboardViewHasStatusBreakdownTable(): void
    {
        $content = file_get_contents(__DIR__ . '/../../views/dashboard/index.php');
        $this->assertContains('summary-table', $content);
        $this->assertContains('statusCounts', $content);
        $this->assertContains('progress-bar', $content);
    }

    /** @test J9 */
    public function testDashboardViewHasSourceBreakdownTable(): void
    {
        $content = file_get_contents(__DIR__ . '/../../views/dashboard/index.php');
        $this->assertContains('sourceCounts', $content);
    }

    /** @test J10 */
    public function testDashboardViewHasAgentPerformanceTable(): void
    {
        $content = file_get_contents(__DIR__ . '/../../views/dashboard/index.php');
        $this->assertContains('agentPerformance', $content);
        $this->assertContains('Assigned Leads', $content);
        $this->assertContains('Conversion Rate', $content);
        $this->assertContains('Avg Score', $content);
    }

    /** @test J11 */
    public function testDashboardViewHasRecentLeadsTableWith8Columns(): void
    {
        $content = file_get_contents(__DIR__ . '/../../views/dashboard/index.php');
        $this->assertContains('Recent Leads', $content);
        // Must include columns: Name, Email, Company, Status, Source, Priority, Score, Created
        $this->assertContains('Name', $content);
        $this->assertContains('Email', $content);
        $this->assertContains('Company', $content);
        $this->assertContains('Status', $content);
        $this->assertContains('Source', $content);
        $this->assertContains('Priority', $content);
        $this->assertContains('Score', $content);
        $this->assertContains('Created', $content);
    }

    /** @test J12 */
    public function testDashboardViewContainsCaptureChannelCards(): void
    {
        $content = file_get_contents(__DIR__ . '/../../views/dashboard/index.php');
        $this->assertContains('captureSourceCounts', $content);
        $this->assertContains('Manual Entry', $content);
        $this->assertContains('Web Form', $content);
        $this->assertContains('API', $content);
        $this->assertContains('CSV Import', $content);
    }

    /** @test J13 */
    public function testDashboardViewHasWindowDashboardData(): void
    {
        $content = file_get_contents(__DIR__ . '/../../views/dashboard/index.php');
        $this->assertContains('window.dashboardData', $content);
        $this->assertContains('statusLabels', $content);
        $this->assertContains('statusData', $content);
        $this->assertContains('statusColors', $content);
        $this->assertContains('sourceLabels', $content);
        $this->assertContains('sourceData', $content);
        $this->assertContains('trendLabels', $content);
        $this->assertContains('trendData', $content);
        $this->assertContains('priorityLabels', $content);
        $this->assertContains('priorityData', $content);
        $this->assertContains('totalLeads', $content);
    }

    /** @test J14 */
    public function testViewUsesOutputBuffering(): void
    {
        $content = file_get_contents(__DIR__ . '/../../views/dashboard/index.php');
        $this->assertContains('ob_start()', $content);
        $this->assertContains('ob_get_clean()', $content);
        $this->assertContains('layouts/main.php', $content);
    }

    /** @test J15 */
    public function testViewUsesHtmlspecialcharsForXSS(): void
    {
        $content = file_get_contents(__DIR__ . '/../../views/dashboard/index.php');
        // The view uses the $e() helper which wraps htmlspecialchars
        $this->assertContains('htmlspecialchars', $content);
    }

    // ==================================================================
    // K. JavaScript — Chart Initialization
    // ==================================================================

    /** @test K1 */
    public function testJsContainsChartNullSafetyChecks(): void
    {
        $content = file_get_contents(__DIR__ . '/../../assets/js/app.js');
        // Each chart canvas is checked with getElementById before initialization
        $this->assertContains("getElementById('statusChart')", $content);
        $this->assertContains("getElementById('sourceChart')", $content);
        $this->assertContains("getElementById('trendChart')", $content);
        $this->assertContains("getElementById('priorityChart')", $content);
    }

    /** @test K2 */
    public function testJsContainsDashboardDataCheck(): void
    {
        $content = file_get_contents(__DIR__ . '/../../assets/js/app.js');
        $this->assertContains('window.dashboardData', $content);
    }

    /** @test K3 */
    public function testJsStatusChartUsesDoughnutType(): void
    {
        $content = file_get_contents(__DIR__ . '/../../assets/js/app.js');
        // Find the doughnut chart type
        $this->assertContains("type: 'doughnut'", $content);
    }

    /** @test K4 */
    public function testJsStatusChartUsesDbColors(): void
    {
        $content = file_get_contents(__DIR__ . '/../../assets/js/app.js');
        $this->assertContains('statusColors', $content);
    }

    /** @test K5 */
    public function testJsStatusChartHasCenterTextPlugin(): void
    {
        $content = file_get_contents(__DIR__ . '/../../assets/js/app.js');
        $this->assertContains('centerText', $content);
    }

    /** @test K6 */
    public function testJsSourceChartIsHorizontalBar(): void
    {
        $content = file_get_contents(__DIR__ . '/../../assets/js/app.js');
        $this->assertContains("indexAxis: 'y'", $content);
    }

    /** @test K7 */
    public function testJsTrendChartIsLineType(): void
    {
        $content = file_get_contents(__DIR__ . '/../../assets/js/app.js');
        $this->assertContains("type: 'line'", $content);
        $this->assertContains('trendLabels', $content);
        $this->assertContains('trendData', $content);
    }

    /** @test K8 */
    public function testJsTrendChartHasFillAndTension(): void
    {
        $content = file_get_contents(__DIR__ . '/../../assets/js/app.js');
        $this->assertContains('fill: true', $content);
        $this->assertContains('tension:', $content);
    }

    /** @test K9 */
    public function testJsPriorityChartIsPieType(): void
    {
        $content = file_get_contents(__DIR__ . '/../../assets/js/app.js');
        $this->assertContains("type: 'pie'", $content);
        $this->assertContains('priorityLabels', $content);
        $this->assertContains('priorityData', $content);
    }

    /** @test K10 */
    public function testJsPriorityChartUsesCorrectColors(): void
    {
        $content = file_get_contents(__DIR__ . '/../../assets/js/app.js');
        // Priority colors: gray, info, warning, danger
        $this->assertContains('#adb5bd', $content); // Low (gray)
        $this->assertContains('#17a2b8', $content); // Medium (info)
        $this->assertContains('#f39c12', $content); // High (warning)
        $this->assertContains('#e74c3c', $content); // Urgent (danger)
    }

    /** @test K11 */
    public function testJsSourceChartHasDataLabels(): void
    {
        $content = file_get_contents(__DIR__ . '/../../assets/js/app.js');
        // Data labels drawn via animation.onComplete callback
        $this->assertContains('fillText', $content);
    }

    /** @test K12 */
    public function testJsStatusChartLegendShowsCounts(): void
    {
        $content = file_get_contents(__DIR__ . '/../../assets/js/app.js');
        $this->assertContains('generateLabels', $content);
    }

    // ==================================================================
    // L. CSS — New Dashboard Styles
    // ==================================================================

    /** @test L1 */
    public function testCssHasCardTrendStyles(): void
    {
        $content = file_get_contents(__DIR__ . '/../../assets/css/style.css');
        $this->assertContains('.card-trend', $content);
        $this->assertContains('.card-trend.up', $content);
        $this->assertContains('.card-trend.down', $content);
    }

    /** @test L2 */
    public function testCssHasCardWarningAndDarkVariants(): void
    {
        $content = file_get_contents(__DIR__ . '/../../assets/css/style.css');
        $this->assertContains('.card-warning', $content);
        $this->assertContains('.card-dark', $content);
    }

    /** @test L3 */
    public function testCssHasProgressBarStyles(): void
    {
        $content = file_get_contents(__DIR__ . '/../../assets/css/style.css');
        $this->assertContains('.progress-bar-container', $content);
        $this->assertContains('.progress-bar', $content);
        $this->assertContains('.bar-success', $content);
        $this->assertContains('.bar-info', $content);
        $this->assertContains('.bar-warning', $content);
        $this->assertContains('.bar-danger', $content);
    }

    /** @test L4 */
    public function testCssHasScoreBarStyles(): void
    {
        $content = file_get_contents(__DIR__ . '/../../assets/css/style.css');
        $this->assertContains('.score-bar-wrapper', $content);
        $this->assertContains('.score-value', $content);
    }

    /** @test L5 */
    public function testCssHasSummaryTableStyles(): void
    {
        $content = file_get_contents(__DIR__ . '/../../assets/css/style.css');
        $this->assertContains('.summary-table', $content);
        $this->assertContains('.summary-tables-row', $content);
    }

    /** @test L6 */
    public function testCssHasCardTrendNeutralStyle(): void
    {
        $content = file_get_contents(__DIR__ . '/../../assets/css/style.css');
        $this->assertContains('.card-trend.neutral', $content);
    }

    /** @test L7 */
    public function testCssUsesVariablesForColors(): void
    {
        $content = file_get_contents(__DIR__ . '/../../assets/css/style.css');
        $this->assertContains('var(--warning)', $content);
        $this->assertContains('var(--dark)', $content);
        $this->assertContains('var(--success)', $content);
        $this->assertContains('var(--danger)', $content);
    }

    // ==================================================================
    // M. Recent Leads Table Enhancement
    // ==================================================================

    /** @test M1 */
    public function testRecentLeadsIncludesStatusName(): void
    {
        $this->createLead(['status' => 'Qualified']);
        $recent = $this->leadModel->getRecentLeads(1);

        $this->assertNotEmpty($recent);
        $this->assertArrayHasKey('status_name', $recent[0]);
        $this->assertEquals('Qualified', $recent[0]['status_name']);
    }

    /** @test M2 */
    public function testRecentLeadsIncludesSourceName(): void
    {
        $this->createLead(['source' => 'Referral']);
        $recent = $this->leadModel->getRecentLeads(1);

        $this->assertNotEmpty($recent);
        $this->assertArrayHasKey('source_name', $recent[0]);
        $this->assertEquals('Referral', $recent[0]['source_name']);
    }

    /** @test M3 */
    public function testRecentLeadsIncludesStatusColor(): void
    {
        $this->createLead(['status' => 'New']);
        $recent = $this->leadModel->getRecentLeads(1);

        $this->assertNotEmpty($recent);
        $this->assertArrayHasKey('status_color', $recent[0]);
        $this->assertRegExp('/^#[0-9a-fA-F]{6}$/', $recent[0]['status_color']);
    }

    /** @test M4 */
    public function testRecentLeadsIncludesPriority(): void
    {
        $this->createLead(['priority' => 'Urgent']);
        $recent = $this->leadModel->getRecentLeads(1);

        $this->assertNotEmpty($recent);
        $this->assertArrayHasKey('priority', $recent[0]);
        $this->assertEquals('Urgent', $recent[0]['priority']);
    }

    /** @test M5 */
    public function testRecentLeadsIncludesScore(): void
    {
        $this->createLead(['score' => 85]);
        $recent = $this->leadModel->getRecentLeads(1);

        $this->assertNotEmpty($recent);
        $this->assertArrayHasKey('score', $recent[0]);
        $this->assertEquals(85, (int) $recent[0]['score']);
    }

    /** @test M6 */
    public function testRecentLeadsIncludesCreatedAt(): void
    {
        $this->createLead();
        $recent = $this->leadModel->getRecentLeads(1);

        $this->assertNotEmpty($recent);
        $this->assertArrayHasKey('created_at', $recent[0]);
    }

    /** @test M7 */
    public function testRecentLeadsIncludesCompany(): void
    {
        $this->createLead(['company' => 'TestCorp']);
        $recent = $this->leadModel->getRecentLeads(1);

        $this->assertNotEmpty($recent);
        $this->assertArrayHasKey('company', $recent[0]);
        $this->assertEquals('TestCorp', $recent[0]['company']);
    }

    /** @test M8 */
    public function testRecentLeadsNullCompanyHandled(): void
    {
        $this->createLead(); // company is null by default
        $recent = $this->leadModel->getRecentLeads(1);

        $this->assertNotEmpty($recent);
        $this->assertArrayHasKey('company', $recent[0]);
        // null company is valid — view renders as "-"
    }

    /** @test M9 */
    public function testRecentLeadsAssignedUsername(): void
    {
        $this->createLead(['assigned_to' => $this->testUserId]);
        $recent = $this->leadModel->getRecentLeads(1);

        $this->assertNotEmpty($recent);
        $this->assertArrayHasKey('assigned_username', $recent[0]);
        $this->assertEquals('dashagent1', $recent[0]['assigned_username']);
    }

    /** @test M10 */
    public function testRecentLeadsSortedByCreatedAtDesc(): void
    {
        $older = $this->createLead(['first_name' => 'First']);
        $newer = $this->createLead(['first_name' => 'Second']);

        $recent = $this->leadModel->getRecentLeads(10);

        $this->assertCount(2, $recent);
        // Newer lead should be first
        $this->assertEquals('Second', $recent[0]['first_name']);
        $this->assertEquals('First', $recent[1]['first_name']);
    }

    // ==================================================================
    // N. Score Bar Color Logic (tested via view helper)
    // ==================================================================

    /** @test N1 */
    public function testScoreBarColorDangerForLowScore(): void
    {
        // 0-25 = danger
        $score = 20;
        $color = $this->getScoreColor($score);
        $this->assertEquals('bar-danger', $color);
    }

    /** @test N2 */
    public function testScoreBarColorWarningForMidLowScore(): void
    {
        // 26-50 = warning
        $score = 40;
        $color = $this->getScoreColor($score);
        $this->assertEquals('bar-warning', $color);
    }

    /** @test N3 */
    public function testScoreBarColorInfoForMidHighScore(): void
    {
        // 51-75 = info
        $score = 60;
        $color = $this->getScoreColor($score);
        $this->assertEquals('bar-info', $color);
    }

    /** @test N4 */
    public function testScoreBarColorSuccessForHighScore(): void
    {
        // 76-100 = success
        $score = 85;
        $color = $this->getScoreColor($score);
        $this->assertEquals('bar-success', $color);
    }

    /** @test N5 */
    public function testScoreBarColorBoundaryAt25(): void
    {
        $this->assertEquals('bar-danger', $this->getScoreColor(25));
    }

    /** @test N6 */
    public function testScoreBarColorBoundaryAt26(): void
    {
        $this->assertEquals('bar-warning', $this->getScoreColor(26));
    }

    /** @test N7 */
    public function testScoreBarColorBoundaryAt50(): void
    {
        $this->assertEquals('bar-warning', $this->getScoreColor(50));
    }

    /** @test N8 */
    public function testScoreBarColorBoundaryAt51(): void
    {
        $this->assertEquals('bar-info', $this->getScoreColor(51));
    }

    /** @test N9 */
    public function testScoreBarColorBoundaryAt75(): void
    {
        $this->assertEquals('bar-info', $this->getScoreColor(75));
    }

    /** @test N10 */
    public function testScoreBarColorBoundaryAt76(): void
    {
        $this->assertEquals('bar-success', $this->getScoreColor(76));
    }

    /** @test N11 */
    public function testScoreBarColorAtZero(): void
    {
        $this->assertEquals('bar-danger', $this->getScoreColor(0));
    }

    /** @test N12 */
    public function testScoreBarColorAt100(): void
    {
        $this->assertEquals('bar-success', $this->getScoreColor(100));
    }

    /**
     * Replicates the view helper for score color.
     */
    private function getScoreColor(int $score): string
    {
        if ($score >= 76) return 'bar-success';
        if ($score >= 51) return 'bar-info';
        if ($score >= 26) return 'bar-warning';
        return 'bar-danger';
    }

    // ==================================================================
    // O. Status & Source Breakdown Percentage Calculation
    // ==================================================================

    /** @test O1 */
    public function testStatusBreakdownPercentageCalculation(): void
    {
        $this->createLead(['status' => 'New']);
        $this->createLead(['status' => 'New']);
        $this->createLead(['status' => 'Converted']);
        $this->createLead(['status' => 'Lost']);

        $statusCounts = $this->leadModel->getCountByStatus();
        $total = $this->leadModel->getTotalCount();

        // New = 2/4 = 50%
        $newPct = $total > 0 ? round(($statusCounts['New'] / $total) * 100, 1) : 0;
        $this->assertEquals(50.0, $newPct);

        // Converted = 1/4 = 25%
        $convertedPct = $total > 0 ? round(($statusCounts['Converted'] / $total) * 100, 1) : 0;
        $this->assertEquals(25.0, $convertedPct);
    }

    /** @test O2 */
    public function testSourceBreakdownPercentageCalculation(): void
    {
        $this->createLead(['source' => 'Website']);
        $this->createLead(['source' => 'Website']);
        $this->createLead(['source' => 'Website']);
        $this->createLead(['source' => 'Referral']);

        $sourceCounts = $this->leadModel->getCountBySource();
        $total = $this->leadModel->getTotalCount();

        // Website = 3/4 = 75%
        $websitePct = $total > 0 ? round(($sourceCounts['Website'] / $total) * 100, 1) : 0;
        $this->assertEquals(75.0, $websitePct);
    }

    /** @test O3 */
    public function testPercentageSumsToApproximately100(): void
    {
        $this->createLead(['status' => 'New']);
        $this->createLead(['status' => 'Converted']);
        $this->createLead(['status' => 'Lost']);

        $statusCounts = $this->leadModel->getCountByStatus();
        $total = $this->leadModel->getTotalCount();

        $sumPct = 0;
        foreach ($statusCounts as $count) {
            $sumPct += round(($count / $total) * 100, 1);
        }

        // Due to rounding, sum may not be exactly 100 but should be close
        $this->assertGreaterThanOrEqual(99.0, $sumPct);
        $this->assertLessThanOrEqual(101.0, $sumPct);
    }

    /** @test O4 */
    public function testPercentageZeroWhenNoLeads(): void
    {
        $statusCounts = $this->leadModel->getCountByStatus();
        $total = $this->leadModel->getTotalCount();

        $this->assertEquals(0, $total);
        $this->assertEmpty($statusCounts);
    }

    // ==================================================================
    // P. Agent Performance Conversion Rate Calculation
    // ==================================================================

    /** @test P1 */
    public function testAgentConversionRateCalcZero(): void
    {
        // Agent with 0 conversions
        $this->createLead(['status' => 'New', 'assigned_to' => $this->testUserId]);
        $this->createLead(['status' => 'Contacted', 'assigned_to' => $this->testUserId]);

        $performance = $this->leadModel->getAgentPerformance();
        $agent = $performance[0];
        $agentConvRate = (int) $agent['assigned_count'] > 0
            ? round(((int) $agent['converted_count'] / (int) $agent['assigned_count']) * 100, 1)
            : 0;

        $this->assertEquals(0.0, $agentConvRate);
    }

    /** @test P2 */
    public function testAgentConversionRateCalcFiftyPercent(): void
    {
        $this->createLead(['status' => 'Converted', 'assigned_to' => $this->testUserId]);
        $this->createLead(['status' => 'New', 'assigned_to' => $this->testUserId]);

        $performance = $this->leadModel->getAgentPerformance();
        $agent = $performance[0];
        $agentConvRate = (int) $agent['assigned_count'] > 0
            ? round(((int) $agent['converted_count'] / (int) $agent['assigned_count']) * 100, 1)
            : 0;

        $this->assertEquals(50.0, $agentConvRate);
    }

    /** @test P3 */
    public function testAgentConversionRateCalcHundredPercent(): void
    {
        $this->createLead(['status' => 'Converted', 'assigned_to' => $this->testUserId]);
        $this->createLead(['status' => 'Converted', 'assigned_to' => $this->testUserId]);

        $performance = $this->leadModel->getAgentPerformance();
        $agent = $performance[0];
        $agentConvRate = (int) $agent['assigned_count'] > 0
            ? round(((int) $agent['converted_count'] / (int) $agent['assigned_count']) * 100, 1)
            : 0;

        $this->assertEquals(100.0, $agentConvRate);
    }

    // ==================================================================
    // Q. Capture Channel Cards Data
    // ==================================================================

    /** @test Q1 */
    public function testCaptureSourceCountsAllChannels(): void
    {
        $this->createLead(['capture_source' => 'manual']);
        $this->createLead(['capture_source' => 'web_form']);
        $this->createLead(['capture_source' => 'api']);
        $this->createLead(['capture_source' => 'csv_import']);

        $counts = $this->leadModel->getCountByCaptureSource();

        $this->assertArrayHasKey('manual', $counts);
        $this->assertArrayHasKey('web_form', $counts);
        $this->assertArrayHasKey('api', $counts);
        $this->assertArrayHasKey('csv_import', $counts);
        $this->assertEquals(1, $counts['manual']);
        $this->assertEquals(1, $counts['web_form']);
        $this->assertEquals(1, $counts['api']);
        $this->assertEquals(1, $counts['csv_import']);
    }

    /** @test Q2 */
    public function testCaptureSourceDefaultIsManual(): void
    {
        $this->createLead(); // Default capture_source='manual'
        $counts = $this->leadModel->getCountByCaptureSource();
        $this->assertArrayHasKey('manual', $counts);
        $this->assertEquals(1, $counts['manual']);
    }

    /** @test Q3 */
    public function testCaptureSourceCountsExcludeSoftDeleted(): void
    {
        $id = $this->createLead(['capture_source' => 'api']);
        $this->createLead(['capture_source' => 'api']);

        $this->leadModel->delete($id);

        $counts = $this->leadModel->getCountByCaptureSource();
        $this->assertEquals(1, $counts['api']);
    }

    // ==================================================================
    // R. Schema Integrity — Dashboard-Related Columns
    // ==================================================================

    /** @test R1 */
    public function testLeadStatusesTableHasColorColumn(): void
    {
        $stmt = self::$db->query(
            "SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS
             WHERE TABLE_SCHEMA = '" . DB_NAME . "' AND TABLE_NAME = 'lead_statuses' AND COLUMN_NAME = 'color'"
        );
        $result = $stmt->fetch();
        $this->assertNotFalse($result);
        $this->assertEquals('color', $result['COLUMN_NAME']);
    }

    /** @test R2 */
    public function testLeadStatusesTableHasIsWonColumn(): void
    {
        $stmt = self::$db->query(
            "SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS
             WHERE TABLE_SCHEMA = '" . DB_NAME . "' AND TABLE_NAME = 'lead_statuses' AND COLUMN_NAME = 'is_won'"
        );
        $result = $stmt->fetch();
        $this->assertNotFalse($result);
    }

    /** @test R3 */
    public function testLeadStatusesTableHasIsLostColumn(): void
    {
        $stmt = self::$db->query(
            "SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS
             WHERE TABLE_SCHEMA = '" . DB_NAME . "' AND TABLE_NAME = 'lead_statuses' AND COLUMN_NAME = 'is_lost'"
        );
        $result = $stmt->fetch();
        $this->assertNotFalse($result);
    }

    /** @test R4 */
    public function testLeadStatusesTableHasPipelineOrderColumn(): void
    {
        $stmt = self::$db->query(
            "SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS
             WHERE TABLE_SCHEMA = '" . DB_NAME . "' AND TABLE_NAME = 'lead_statuses' AND COLUMN_NAME = 'pipeline_order'"
        );
        $result = $stmt->fetch();
        $this->assertNotFalse($result);
    }

    /** @test R5 */
    public function testConvertedStatusIsWon(): void
    {
        $stmt = self::$db->query("SELECT is_won FROM lead_statuses WHERE name = 'Converted'");
        $result = $stmt->fetch();
        $this->assertEquals(1, (int) $result['is_won']);
    }

    /** @test R6 */
    public function testLostStatusIsLost(): void
    {
        $stmt = self::$db->query("SELECT is_lost FROM lead_statuses WHERE name = 'Lost'");
        $result = $stmt->fetch();
        $this->assertEquals(1, (int) $result['is_lost']);
    }

    /** @test R7 */
    public function testLeadsTableHasPriorityEnum(): void
    {
        $stmt = self::$db->query(
            "SELECT COLUMN_TYPE FROM INFORMATION_SCHEMA.COLUMNS
             WHERE TABLE_SCHEMA = '" . DB_NAME . "' AND TABLE_NAME = 'leads' AND COLUMN_NAME = 'priority'"
        );
        $result = $stmt->fetch();
        $this->assertNotFalse($result);
        // Should be ENUM containing Low, Medium, High, Urgent
        $this->assertContains('Low', $result['COLUMN_TYPE']);
        $this->assertContains('Medium', $result['COLUMN_TYPE']);
        $this->assertContains('High', $result['COLUMN_TYPE']);
        $this->assertContains('Urgent', $result['COLUMN_TYPE']);
    }

    /** @test R8 */
    public function testLeadsTableHasScoreColumn(): void
    {
        $stmt = self::$db->query(
            "SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS
             WHERE TABLE_SCHEMA = '" . DB_NAME . "' AND TABLE_NAME = 'leads' AND COLUMN_NAME = 'score'"
        );
        $result = $stmt->fetch();
        $this->assertNotFalse($result);
    }

    /** @test R9 */
    public function testLeadsTableHasAssignedToColumn(): void
    {
        $stmt = self::$db->query(
            "SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS
             WHERE TABLE_SCHEMA = '" . DB_NAME . "' AND TABLE_NAME = 'leads' AND COLUMN_NAME = 'assigned_to'"
        );
        $result = $stmt->fetch();
        $this->assertNotFalse($result);
    }

    /** @test R10 */
    public function testUsersTableHasIsActiveColumn(): void
    {
        $stmt = self::$db->query(
            "SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS
             WHERE TABLE_SCHEMA = '" . DB_NAME . "' AND TABLE_NAME = 'users' AND COLUMN_NAME = 'is_active'"
        );
        $result = $stmt->fetch();
        $this->assertNotFalse($result);
    }

    // ==================================================================
    // S. Lead Model Method Existence
    // ==================================================================

    /** @test S1 */
    public function testLeadModelHasGetNewLeadsYesterday(): void
    {
        $this->assertTrue(method_exists($this->leadModel, 'getNewLeadsYesterday'));
    }

    /** @test S2 */
    public function testLeadModelHasGetLastMonthTotalCount(): void
    {
        $this->assertTrue(method_exists($this->leadModel, 'getLastMonthTotalCount'));
    }

    /** @test S3 */
    public function testLeadModelHasGetLossRate(): void
    {
        $this->assertTrue(method_exists($this->leadModel, 'getLossRate'));
    }

    /** @test S4 */
    public function testLeadModelHasGetLeadsTrendDaily(): void
    {
        $this->assertTrue(method_exists($this->leadModel, 'getLeadsTrendDaily'));
    }

    /** @test S5 */
    public function testLeadModelHasGetCountByPriority(): void
    {
        $this->assertTrue(method_exists($this->leadModel, 'getCountByPriority'));
    }

    /** @test S6 */
    public function testLeadModelHasGetAgentPerformance(): void
    {
        $this->assertTrue(method_exists($this->leadModel, 'getAgentPerformance'));
    }

    /** @test S7 */
    public function testLeadModelHasGetStatusColors(): void
    {
        $this->assertTrue(method_exists($this->leadModel, 'getStatusColors'));
    }

    /** @test S8 */
    public function testLeadModelHasGetTotalCount(): void
    {
        $this->assertTrue(method_exists($this->leadModel, 'getTotalCount'));
    }

    /** @test S9 */
    public function testLeadModelHasGetConversionRate(): void
    {
        $this->assertTrue(method_exists($this->leadModel, 'getConversionRate'));
    }

    /** @test S10 */
    public function testLeadModelHasGetCountByStatus(): void
    {
        $this->assertTrue(method_exists($this->leadModel, 'getCountByStatus'));
    }

    /** @test S11 */
    public function testLeadModelHasGetCountBySource(): void
    {
        $this->assertTrue(method_exists($this->leadModel, 'getCountBySource'));
    }

    /** @test S12 */
    public function testLeadModelHasGetRecentLeads(): void
    {
        $this->assertTrue(method_exists($this->leadModel, 'getRecentLeads'));
    }

    // ==================================================================
    // T. Full Dashboard Data Integration Test
    // ==================================================================

    /** @test T1 */
    public function testFullDashboardDataIntegration(): void
    {
        // Create a realistic dataset covering all dashboard sections
        $this->createLead(['status' => 'New', 'source' => 'Website', 'priority' => 'High', 'score' => 80, 'assigned_to' => $this->testUserId]);
        $this->createLead(['status' => 'New', 'source' => 'Referral', 'priority' => 'Medium', 'score' => 60, 'assigned_to' => $this->testUserId]);
        $this->createLead(['status' => 'Contacted', 'source' => 'Website', 'priority' => 'Low', 'score' => 30]);
        $this->createLead(['status' => 'Qualified', 'source' => 'Social Media', 'priority' => 'High', 'score' => 75, 'assigned_to' => $this->secondUserId]);
        $this->createLead(['status' => 'Converted', 'source' => 'Website', 'priority' => 'Medium', 'score' => 95, 'assigned_to' => $this->testUserId]);
        $this->createLead(['status' => 'Lost', 'source' => 'Cold Call', 'priority' => 'Urgent', 'score' => 10, 'assigned_to' => $this->secondUserId]);

        // 1. Summary cards
        $this->assertEquals(6, $this->leadModel->getTotalCount());
        $this->assertEquals(6, $this->leadModel->getNewLeadsToday());
        $this->assertGreaterThanOrEqual(6, $this->leadModel->getLeadsThisWeek());
        $this->assertGreaterThanOrEqual(6, $this->leadModel->getLeadsThisMonth());

        // 2. Status counts
        $statusCounts = $this->leadModel->getCountByStatus();
        $this->assertEquals(2, $statusCounts['New']);
        $this->assertEquals(1, $statusCounts['Contacted']);
        $this->assertEquals(1, $statusCounts['Qualified']);
        $this->assertEquals(1, $statusCounts['Converted']);
        $this->assertEquals(1, $statusCounts['Lost']);

        // 3. Source counts
        $sourceCounts = $this->leadModel->getCountBySource();
        $this->assertEquals(3, $sourceCounts['Website']);
        $this->assertEquals(1, $sourceCounts['Referral']);

        // 4. Conversion & loss
        $this->assertEquals(16.7, $this->leadModel->getConversionRate()); // 1/6
        $this->assertEquals(16.7, $this->leadModel->getLossRate());       // 1/6

        // 5. Priority distribution
        $priorityCounts = $this->leadModel->getCountByPriority();
        $this->assertEquals(1, $priorityCounts['Low']);
        $this->assertEquals(2, $priorityCounts['Medium']);
        $this->assertEquals(2, $priorityCounts['High']);
        $this->assertEquals(1, $priorityCounts['Urgent']);

        // 6. Agent performance
        $performance = $this->leadModel->getAgentPerformance();
        $this->assertCount(2, $performance);

        // 7. Status colors
        $colors = $this->leadModel->getStatusColors();
        $this->assertCount(7, $colors);

        // 8. Trend data
        $trendData = $this->leadModel->getLeadsTrendDaily(7);
        $this->assertGreaterThanOrEqual(7, count($trendData));

        // 9. Yesterday count
        $this->assertEquals(0, $this->leadModel->getNewLeadsYesterday());

        // 10. Recent leads
        $recentLeads = $this->leadModel->getRecentLeads(10);
        $this->assertCount(6, $recentLeads);
    }

    /** @test T2 */
    public function testDashboardDataAllJsonEncodable(): void
    {
        $this->createLead(['status' => 'New', 'priority' => 'High']);
        $this->createLead(['status' => 'Lost', 'priority' => 'Low']);

        $statusCounts = $this->leadModel->getCountByStatus();
        $sourceCounts = $this->leadModel->getCountBySource();
        $priorityCounts = $this->leadModel->getCountByPriority();
        $statusColors = $this->leadModel->getStatusColors();
        $trendData = $this->leadModel->getLeadsTrendDaily(7);

        // All data must be JSON-encodable for window.dashboardData
        $this->assertJson(json_encode(array_keys($statusCounts)));
        $this->assertJson(json_encode(array_values($statusCounts)));
        $this->assertJson(json_encode(array_keys($sourceCounts)));
        $this->assertJson(json_encode(array_values($sourceCounts)));
        $this->assertJson(json_encode(array_keys($priorityCounts)));
        $this->assertJson(json_encode(array_values($priorityCounts)));
        $this->assertJson(json_encode(array_values($statusColors)));
        $this->assertJson(json_encode(array_column($trendData, 'date')));
        $this->assertJson(json_encode(array_column($trendData, 'count')));
    }

    /** @test T3 */
    public function testDashboardHandlesEmptyDataGracefully(): void
    {
        // No leads at all — everything should return valid empty data
        $this->assertEquals(0, $this->leadModel->getTotalCount());
        $this->assertEquals(0, $this->leadModel->getNewLeadsToday());
        $this->assertEquals(0, $this->leadModel->getNewLeadsYesterday());
        $this->assertEquals(0, $this->leadModel->getLastMonthTotalCount());
        $this->assertEquals(0.0, $this->leadModel->getConversionRate());
        $this->assertEquals(0.0, $this->leadModel->getLossRate());
        $this->assertEmpty($this->leadModel->getCountByStatus());
        $this->assertEmpty($this->leadModel->getCountBySource());
        $this->assertEmpty($this->leadModel->getCountByPriority());
        $this->assertEmpty($this->leadModel->getCountByCaptureSource());
        $this->assertEmpty($this->leadModel->getAgentPerformance());
        $this->assertEmpty($this->leadModel->getRecentLeads(10));

        // Trend should still have entries (all zeros)
        $trend = $this->leadModel->getLeadsTrendDaily(7);
        $this->assertNotEmpty($trend);

        // Status colors should still work (they're from lookup table, not leads)
        $colors = $this->leadModel->getStatusColors();
        $this->assertNotEmpty($colors);
    }

    // ==================================================================
    // U. RBAC — Dashboard Permission
    // ==================================================================

    /** @test U1 */
    public function testAllRolesCanViewDashboard(): void
    {
        $roles = ['admin', 'sales_manager', 'sales_executive', 'viewer'];
        foreach ($roles as $role) {
            $_SESSION['user_role'] = $role;
            $this->assertTrue(
                AccessControl::hasPermission('dashboard.view'),
                "Role '$role' should have dashboard.view permission"
            );
        }
    }

    /** @test U2 */
    public function testOnlyAdminAndManagerHaveFullStats(): void
    {
        $_SESSION['user_role'] = 'admin';
        $this->assertTrue(AccessControl::hasPermission('dashboard.full_stats'));

        $_SESSION['user_role'] = 'sales_manager';
        $this->assertTrue(AccessControl::hasPermission('dashboard.full_stats'));

        $_SESSION['user_role'] = 'sales_executive';
        $this->assertFalse(AccessControl::hasPermission('dashboard.full_stats'));

        $_SESSION['user_role'] = 'viewer';
        $this->assertFalse(AccessControl::hasPermission('dashboard.full_stats'));
    }

    /** @test U3 */
    public function testNoPermissionWithEmptyRole(): void
    {
        $_SESSION['user_role'] = '';
        $this->assertFalse(AccessControl::hasPermission('dashboard.view'));
    }

    /** @test U4 */
    public function testNoPermissionWithoutSession(): void
    {
        unset($_SESSION['user_role']);
        $this->assertFalse(AccessControl::hasPermission('dashboard.view'));
    }

    // ==================================================================
    // V. DashboardController Variable Completeness
    // ==================================================================

    /** @test V1 */
    public function testControllerPassesTrendDataVariables(): void
    {
        $content = file_get_contents(__DIR__ . '/../../controllers/DashboardController.php');
        $this->assertContains('getNewLeadsYesterday', $content);
        $this->assertContains('getLastMonthTotalCount', $content);
        $this->assertContains('getLossRate', $content);
        $this->assertContains('getLeadsTrendDaily', $content);
        $this->assertContains('getCountByPriority', $content);
        $this->assertContains('getAgentPerformance', $content);
        $this->assertContains('getStatusColors', $content);
    }

    /** @test V2 */
    public function testControllerComputesTrendPercent(): void
    {
        $content = file_get_contents(__DIR__ . '/../../controllers/DashboardController.php');
        $this->assertContains('trendPercent', $content);
        $this->assertContains('lastMonthTotal', $content);
    }

    /** @test V3 */
    public function testControllerJsonEncodesChartData(): void
    {
        $content = file_get_contents(__DIR__ . '/../../controllers/DashboardController.php');
        $this->assertContains('json_encode', $content);
        $this->assertContains('statusLabels', $content);
        $this->assertContains('statusData', $content);
        $this->assertContains('statusColorsJs', $content);
        $this->assertContains('sourceLabels', $content);
        $this->assertContains('sourceData', $content);
        $this->assertContains('trendLabels', $content);
        $this->assertContains('trendValues', $content);
        $this->assertContains('priorityLabels', $content);
        $this->assertContains('priorityData', $content);
    }

    /** @test V4 */
    public function testControllerPassesAgentPerformance(): void
    {
        $content = file_get_contents(__DIR__ . '/../../controllers/DashboardController.php');
        $this->assertContains('$agentPerformance', $content);
    }

    /** @test V5 */
    public function testControllerPassesNewLeadsYesterday(): void
    {
        $content = file_get_contents(__DIR__ . '/../../controllers/DashboardController.php');
        $this->assertContains('$newLeadsYesterday', $content);
    }

    /** @test V6 */
    public function testControllerRequiresAuth(): void
    {
        $content = file_get_contents(__DIR__ . '/../../controllers/DashboardController.php');
        $this->assertContains('requireAuth', $content);
    }

    /** @test V7 */
    public function testControllerIncludesDashboardView(): void
    {
        $content = file_get_contents(__DIR__ . '/../../controllers/DashboardController.php');
        $this->assertContains('views/dashboard/index.php', $content);
    }

    /** @test V8 */
    public function testControllerGeneratesCsrfToken(): void
    {
        $content = file_get_contents(__DIR__ . '/../../controllers/DashboardController.php');
        $this->assertContains('generateCsrfToken', $content);
    }
}
