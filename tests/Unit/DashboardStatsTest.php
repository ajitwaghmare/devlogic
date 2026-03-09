<?php

/**
 * Unit Tests for DashboardController Statistics
 *
 * Tests the dashboard statistics aggregation logic by verifying
 * the Lead model methods that DashboardController depends on.
 *
 * @package LeadManagement\Tests\Unit
 */

use PHPUnit\Framework\TestCase;

class DashboardStatsTest extends TestCase
{
    /** @var PDO */
    private static $pdo;

    /** @var Lead */
    private $leadModel;

    /** @var int */
    private $testUserId;

    public static function setUpBeforeClass(): void
    {
        self::$pdo = getTestConnection();
    }

    protected function setUp(): void
    {
        cleanTestDatabase(self::$pdo);
        $this->leadModel = new Lead(self::$pdo);

        $userModel = new User(self::$pdo);
        $this->testUserId = $userModel->create('dashtest', 'dash@test.com', 'password', 'admin');
    }

    private function createLead(array $overrides = []): int
    {
        return $this->leadModel->create(array_merge([
            'first_name' => 'Dashboard',
            'last_name'  => 'Lead',
            'email'      => 'dash-' . uniqid() . '@test.com',
            'source'     => 'Website',
            'status'     => 'New',
            'priority'   => 'Medium',
            'created_by' => $this->testUserId,
        ], $overrides));
    }

    // ------------------------------------------------------------------
    // Summary Cards Data
    // ------------------------------------------------------------------

    public function testDashboardTotalLeadsCount(): void
    {
        $this->assertEquals(0, $this->leadModel->getTotalCount());

        $this->createLead();
        $this->createLead();
        $this->createLead();

        $this->assertEquals(3, $this->leadModel->getTotalCount());
    }

    public function testDashboardNewLeadsTodayCount(): void
    {
        // All leads created now are "today"
        $this->createLead();
        $this->createLead();

        $this->assertEquals(2, $this->leadModel->getNewLeadsToday());
    }

    public function testDashboardLeadsThisWeek(): void
    {
        $this->createLead();

        $count = $this->leadModel->getLeadsThisWeek();
        $this->assertGreaterThanOrEqual(1, $count);
    }

    public function testDashboardLeadsThisMonth(): void
    {
        $this->createLead();
        $this->createLead();

        $count = $this->leadModel->getLeadsThisMonth();
        $this->assertGreaterThanOrEqual(2, $count);
    }

    // ------------------------------------------------------------------
    // Conversion Rate
    // ------------------------------------------------------------------

    public function testConversionRateZeroWithNoLeads(): void
    {
        $this->assertEquals(0.0, $this->leadModel->getConversionRate());
    }

    public function testConversionRateZeroWithNoConverted(): void
    {
        $this->createLead(['status' => 'New']);
        $this->createLead(['status' => 'Contacted']);

        $this->assertEquals(0.0, $this->leadModel->getConversionRate());
    }

    public function testConversionRateCalculatesCorrectly(): void
    {
        // 3 out of 10 = 30.0%
        for ($i = 0; $i < 7; $i++) {
            $this->createLead(['status' => 'New']);
        }
        for ($i = 0; $i < 3; $i++) {
            $this->createLead(['status' => 'Converted']);
        }

        $this->assertEquals(30.0, $this->leadModel->getConversionRate());
    }

    public function testConversionRateHundredPercent(): void
    {
        $this->createLead(['status' => 'Converted']);
        $this->createLead(['status' => 'Converted']);

        $this->assertEquals(100.0, $this->leadModel->getConversionRate());
    }

    public function testConversionRateWithDecimal(): void
    {
        // 1 out of 3 = 33.3%
        $this->createLead(['status' => 'New']);
        $this->createLead(['status' => 'Contacted']);
        $this->createLead(['status' => 'Converted']);

        $this->assertEquals(33.3, $this->leadModel->getConversionRate());
    }

    // ------------------------------------------------------------------
    // Chart Data: Status Distribution
    // ------------------------------------------------------------------

    public function testStatusCountsForChart(): void
    {
        $this->createLead(['status' => 'New']);
        $this->createLead(['status' => 'New']);
        $this->createLead(['status' => 'Contacted']);
        $this->createLead(['status' => 'Qualified']);
        $this->createLead(['status' => 'Converted']);
        $this->createLead(['status' => 'Converted']);
        $this->createLead(['status' => 'Lost']);

        $counts = $this->leadModel->getCountByStatus();

        $this->assertEquals(2, $counts['New']);
        $this->assertEquals(1, $counts['Contacted']);
        $this->assertEquals(1, $counts['Qualified']);
        $this->assertEquals(2, $counts['Converted']);
        $this->assertEquals(1, $counts['Lost']);
        $this->assertArrayNotHasKey('Proposal', $counts);     // not created
        $this->assertArrayNotHasKey('Negotiation', $counts);   // not created
    }

    public function testStatusCountsCanBeJsonEncoded(): void
    {
        $this->createLead(['status' => 'New']);
        $this->createLead(['status' => 'Converted']);

        $counts = $this->leadModel->getCountByStatus();

        $labels = json_encode(array_keys($counts));
        $data = json_encode(array_values($counts));

        $this->assertJson($labels);
        $this->assertJson($data);
    }

    // ------------------------------------------------------------------
    // Chart Data: Source Distribution
    // ------------------------------------------------------------------

    public function testSourceCountsForChart(): void
    {
        $this->createLead(['source' => 'Website']);
        $this->createLead(['source' => 'Website']);
        $this->createLead(['source' => 'Website']);
        $this->createLead(['source' => 'Referral']);
        $this->createLead(['source' => 'Social Media']);

        $counts = $this->leadModel->getCountBySource();

        $this->assertEquals(3, $counts['Website']);
        $this->assertEquals(1, $counts['Referral']);
        $this->assertEquals(1, $counts['Social Media']);
    }

    public function testSourceCountsCanBeJsonEncoded(): void
    {
        $this->createLead(['source' => 'Website']);
        $this->createLead(['source' => 'Referral']);

        $counts = $this->leadModel->getCountBySource();

        $labels = json_encode(array_keys($counts));
        $data = json_encode(array_values($counts));

        $this->assertJson($labels);
        $this->assertJson($data);
    }

    // ------------------------------------------------------------------
    // Recent Leads
    // ------------------------------------------------------------------

    public function testRecentLeadsReturnsLatest(): void
    {
        for ($i = 1; $i <= 15; $i++) {
            $this->createLead(['first_name' => "Lead", 'last_name' => "$i"]);
        }

        $recent = $this->leadModel->getRecentLeads(5);

        $this->assertCount(5, $recent);
        foreach ($recent as $lead) {
            $this->assertEquals('Lead', $lead['first_name']);
        }
    }

    public function testRecentLeadsIncludesAssignedUsername(): void
    {
        $this->createLead(['assigned_to' => $this->testUserId]);

        $recent = $this->leadModel->getRecentLeads(1);

        $this->assertArrayHasKey('assigned_username', $recent[0]);
        $this->assertEquals('dashtest', $recent[0]['assigned_username']);
    }

    public function testRecentLeadsHandlesNoLeads(): void
    {
        $recent = $this->leadModel->getRecentLeads(10);
        $this->assertIsArray($recent);
        $this->assertEmpty($recent);
    }

    // ------------------------------------------------------------------
    // Combined Dashboard Data Test
    // ------------------------------------------------------------------

    public function testFullDashboardDataAggregation(): void
    {
        // Create a realistic dataset
        $this->createLead(['status' => 'New', 'source' => 'Website', 'priority' => 'High']);
        $this->createLead(['status' => 'New', 'source' => 'Referral', 'priority' => 'Medium']);
        $this->createLead(['status' => 'Contacted', 'source' => 'Website', 'priority' => 'Low']);
        $this->createLead(['status' => 'Qualified', 'source' => 'Social Media', 'priority' => 'High']);
        $this->createLead(['status' => 'Converted', 'source' => 'Website', 'priority' => 'Medium']);
        $this->createLead(['status' => 'Lost', 'source' => 'Cold Call', 'priority' => 'Low']);

        // Verify all dashboard data
        $this->assertEquals(6, $this->leadModel->getTotalCount());
        $this->assertGreaterThanOrEqual(6, $this->leadModel->getNewLeadsToday());

        $statusCounts = $this->leadModel->getCountByStatus();
        $this->assertEquals(2, $statusCounts['New']);
        $this->assertEquals(1, $statusCounts['Converted']);
        $this->assertEquals(1, $statusCounts['Lost']);

        $sourceCounts = $this->leadModel->getCountBySource();
        $this->assertEquals(3, $sourceCounts['Website']);

        $conversionRate = $this->leadModel->getConversionRate();
        $this->assertEquals(16.7, $conversionRate); // 1/6 * 100 = 16.7

        $recentLeads = $this->leadModel->getRecentLeads(3);
        $this->assertCount(3, $recentLeads);
    }

    // ------------------------------------------------------------------
    // New Leads Yesterday
    // ------------------------------------------------------------------

    public function testNewLeadsYesterdayReturnsZeroWhenEmpty(): void
    {
        $this->assertEquals(0, $this->leadModel->getNewLeadsYesterday());
    }

    public function testNewLeadsYesterdayDoesNotCountToday(): void
    {
        // Leads created now are "today", not "yesterday"
        $this->createLead();
        $this->createLead();

        $this->assertEquals(0, $this->leadModel->getNewLeadsYesterday());
    }

    // ------------------------------------------------------------------
    // Last Month Total Count
    // ------------------------------------------------------------------

    public function testLastMonthTotalCountReturnsZeroWhenEmpty(): void
    {
        $this->assertEquals(0, $this->leadModel->getLastMonthTotalCount());
    }

    public function testLastMonthTotalCountExcludesCurrentMonth(): void
    {
        // Leads created today are in the current month
        $this->createLead();
        $this->createLead();

        // getLastMonthTotalCount counts leads created BEFORE the 1st of this month
        $count = $this->leadModel->getLastMonthTotalCount();
        $this->assertEquals(0, $count);
    }

    // ------------------------------------------------------------------
    // Loss Rate
    // ------------------------------------------------------------------

    public function testLossRateZeroWithNoLeads(): void
    {
        $this->assertEquals(0.0, $this->leadModel->getLossRate());
    }

    public function testLossRateCalculation(): void
    {
        // 2 out of 5 = 40.0%
        $this->createLead(['status' => 'New']);
        $this->createLead(['status' => 'Contacted']);
        $this->createLead(['status' => 'Converted']);
        $this->createLead(['status' => 'Lost']);
        $this->createLead(['status' => 'Lost']);

        $this->assertEquals(40.0, $this->leadModel->getLossRate());
    }

    public function testLossRateZeroWithNoLostLeads(): void
    {
        $this->createLead(['status' => 'New']);
        $this->createLead(['status' => 'Converted']);

        $this->assertEquals(0.0, $this->leadModel->getLossRate());
    }

    // ------------------------------------------------------------------
    // Leads Trend Daily
    // ------------------------------------------------------------------

    public function testLeadsTrendDailyReturns30Days(): void
    {
        $trend = $this->leadModel->getLeadsTrendDaily(30);

        // Should return 31 entries (today + 30 days back)
        $this->assertGreaterThanOrEqual(30, count($trend));
    }

    public function testLeadsTrendDailyFillsGaps(): void
    {
        // Create one lead today
        $this->createLead();

        $trend = $this->leadModel->getLeadsTrendDaily(7);

        // Should have entries for each day
        $this->assertGreaterThanOrEqual(7, count($trend));

        // Each entry should have 'date' and 'count'
        foreach ($trend as $entry) {
            $this->assertArrayHasKey('date', $entry);
            $this->assertArrayHasKey('count', $entry);
            $this->assertIsInt($entry['count']);
        }

        // Today should have count >= 1
        $today = date('Y-m-d');
        $todayEntry = array_filter($trend, function ($e) use ($today) {
            return $e['date'] === $today;
        });
        if (!empty($todayEntry)) {
            $this->assertGreaterThanOrEqual(1, array_values($todayEntry)[0]['count']);
        }
    }

    public function testLeadsTrendDailyDatesAreSorted(): void
    {
        $this->createLead();
        $trend = $this->leadModel->getLeadsTrendDaily(7);

        $dates = array_column($trend, 'date');
        $sorted = $dates;
        sort($sorted);

        $this->assertEquals($sorted, $dates);
    }

    // ------------------------------------------------------------------
    // Count by Priority
    // ------------------------------------------------------------------

    public function testCountByPriorityWithNoLeads(): void
    {
        $counts = $this->leadModel->getCountByPriority();
        $this->assertIsArray($counts);
        $this->assertEmpty($counts);
    }

    public function testCountByPriority(): void
    {
        $this->createLead(['priority' => 'Low']);
        $this->createLead(['priority' => 'Medium']);
        $this->createLead(['priority' => 'Medium']);
        $this->createLead(['priority' => 'High']);
        $this->createLead(['priority' => 'High']);
        $this->createLead(['priority' => 'High']);

        $counts = $this->leadModel->getCountByPriority();

        $this->assertEquals(1, $counts['Low']);
        $this->assertEquals(2, $counts['Medium']);
        $this->assertEquals(3, $counts['High']);
    }

    // ------------------------------------------------------------------
    // Agent Performance
    // ------------------------------------------------------------------

    public function testAgentPerformanceWithConversions(): void
    {
        $this->createLead(['status' => 'New', 'assigned_to' => $this->testUserId]);
        $this->createLead(['status' => 'Converted', 'assigned_to' => $this->testUserId]);
        $this->createLead(['status' => 'Converted', 'assigned_to' => $this->testUserId]);

        $performance = $this->leadModel->getAgentPerformance();

        $this->assertNotEmpty($performance);
        $agent = $performance[0];
        $this->assertEquals('dashtest', $agent['username']);
        $this->assertEquals(3, (int) $agent['assigned_count']);
        $this->assertEquals(2, (int) $agent['converted_count']);
    }

    public function testAgentPerformanceExcludesUnassigned(): void
    {
        // Create leads without assignment
        $this->createLead(['status' => 'New']);
        $this->createLead(['status' => 'Contacted']);

        $performance = $this->leadModel->getAgentPerformance();
        $this->assertEmpty($performance);
    }

    // ------------------------------------------------------------------
    // Status Colors
    // ------------------------------------------------------------------

    public function testStatusColorsMapping(): void
    {
        $colors = $this->leadModel->getStatusColors();

        $this->assertIsArray($colors);
        $this->assertNotEmpty($colors);

        // Each status should have a hex color
        foreach ($colors as $name => $color) {
            $this->assertIsString($name);
            $this->assertRegExp('/^#[0-9a-fA-F]{6}$/', $color);
        }
    }

    public function testStatusColorsContainsKnownStatuses(): void
    {
        $colors = $this->leadModel->getStatusColors();

        // The seeded statuses should be present
        $this->assertArrayHasKey('New', $colors);
        $this->assertArrayHasKey('Converted', $colors);
        $this->assertArrayHasKey('Lost', $colors);
    }
}
