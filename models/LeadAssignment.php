<?php

/**
 * Lead Assignment Model
 *
 * Core assignment engine providing five strategies:
 * auto-assignment, manual assignment, round-robin,
 * load-based (workload-aware), and territory-based assignment.
 *
 * Integrates with existing Lead, User, NotificationModel, and AuditLog.
 *
 * @package LeadManagement\Models
 */

require_once __DIR__ . '/../models/Lead.php';
require_once __DIR__ . '/../models/User.php';
require_once __DIR__ . '/../models/NotificationModel.php';
require_once __DIR__ . '/../helpers/AuditLog.php';

class LeadAssignment
{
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
    }

    // ==================================================================
    // MAIN ASSIGNMENT ENTRY POINT
    // ==================================================================

    /**
     * Auto-assign a lead using the matching assignment rule.
     * Called after lead creation (manual, web form, API, CSV).
     *
     * 1. Find all active rules whose conditions match the lead.
     * 2. Pick the highest-priority matching rule.
     * 3. Execute the rule's strategy.
     * 4. Update leads.assigned_to.
     * 5. Record assignment_history.
     * 6. Update agent_capacity.
     * 7. Log activity on the lead.
     * 8. Notify the assigned agent (via notifications table).
     *
     * @param int   $leadId   Lead ID
     * @param array $leadData Lead data (for condition matching)
     * @return int|null Assigned user ID or null if no match
     */
    public function autoAssign(int $leadId, array $leadData): ?int
    {
        $rule = $this->findMatchingRule($leadData);

        if (!$rule) {
            return null;
        }

        $assignedUserId = null;
        $assignmentType = 'auto';

        switch ($rule['strategy']) {
            case 'round_robin':
                $assignedUserId = $this->roundRobinAssign($rule, $leadId, $leadData);
                $assignmentType = 'round_robin';
                break;

            case 'load_based':
                $assignedUserId = $this->loadBasedAssign($rule, $leadId, $leadData);
                $assignmentType = 'load_based';
                break;

            case 'territory_based':
                $assignedUserId = $this->territoryBasedAssign($rule, $leadId, $leadData);
                $assignmentType = 'territory';
                break;

            case 'manual':
                // Manual strategy - leave unassigned, just return null
                return null;
        }

        if ($assignedUserId === null) {
            return null;
        }

        // Update leads.assigned_to
        $stmt = $this->db->prepare("UPDATE leads SET assigned_to = :user_id WHERE id = :lead_id");
        $stmt->execute([':user_id' => $assignedUserId, ':lead_id' => $leadId]);

        // Record assignment history
        $this->recordHistory($leadId, null, $assignedUserId, null, $assignmentType, $rule['id'], 'Auto-assigned via rule: ' . $rule['name']);

        // Update agent capacity
        $this->updateCapacityCounts(null, $assignedUserId);

        // Log activity on the lead
        $leadModel = new Lead($this->db);
        $agentName = $this->getAgentName($assignedUserId);
        $leadName = trim(($leadData['first_name'] ?? '') . ' ' . ($leadData['last_name'] ?? ''));
        $leadModel->logActivity(
            $leadId,
            null,
            'lead_assigned',
            'Lead Assigned',
            "Lead assigned to {$agentName} via {$rule['strategy']} (Rule: {$rule['name']})"
        );

        // Notify the assigned agent
        $this->notifyAgent($assignedUserId, $leadId, $leadName);

        // Audit log
        AuditLog::log('lead_assigned_auto', null, 'leads', $leadId, null, [
            'to_user' => $assignedUserId,
            'rule_id' => $rule['id'],
            'rule_name' => $rule['name'],
            'strategy' => $rule['strategy'],
        ]);

        return $assignedUserId;
    }

    // ==================================================================
    // MANUAL ASSIGNMENT
    // ==================================================================

    /**
     * Manually assign a lead to a specific user.
     *
     * @param int      $leadId     Lead ID
     * @param int      $userId     Target user ID
     * @param int|null $assignedBy Who is performing the assignment (current user)
     * @param string   $reason     Optional reason for reassignment
     * @return bool Success
     */
    public function manualAssign(int $leadId, int $userId, ?int $assignedBy = null, string $reason = ''): bool
    {
        // Get current assignment
        $stmt = $this->db->prepare("SELECT assigned_to, first_name, last_name FROM leads WHERE id = :id AND deleted_at IS NULL");
        $stmt->execute([':id' => $leadId]);
        $lead = $stmt->fetch();

        if (!$lead) {
            return false;
        }

        $previousUserId = $lead['assigned_to'] ? (int) $lead['assigned_to'] : null;

        // Update leads.assigned_to
        $stmt = $this->db->prepare("UPDATE leads SET assigned_to = :user_id WHERE id = :lead_id");
        $stmt->execute([':user_id' => $userId, ':lead_id' => $leadId]);

        // Record assignment history
        $this->recordHistory($leadId, $previousUserId, $userId, $assignedBy, 'manual', null, $reason);

        // Update agent capacity
        $this->updateCapacityCounts($previousUserId, $userId);

        // Log activity
        $leadModel = new Lead($this->db);
        $agentName = $this->getAgentName($userId);
        $leadModel->logActivity(
            $leadId,
            $assignedBy,
            'lead_assigned',
            'Lead Assigned',
            "Lead manually assigned to {$agentName}" . ($reason ? ". Reason: {$reason}" : '')
        );

        // Notify new agent
        $leadName = trim(($lead['first_name'] ?? '') . ' ' . ($lead['last_name'] ?? ''));
        $this->notifyAgent($userId, $leadId, $leadName);

        // Notify previous agent about reassignment
        if ($previousUserId && $previousUserId !== $userId) {
            $newAgentName = $this->getAgentName($userId);
            $this->notifyReassignment($previousUserId, $leadId, $leadName, $newAgentName);
        }

        // Audit log
        AuditLog::log('lead_assigned_manual', $assignedBy, 'leads', $leadId, null, [
            'from_user' => $previousUserId,
            'to_user' => $userId,
            'assigned_by' => $assignedBy,
            'reason' => $reason,
        ]);

        return true;
    }

    /**
     * Bulk assign multiple leads to a single user.
     *
     * @param array    $leadIds    Array of lead IDs
     * @param int      $userId     Target user ID
     * @param int|null $assignedBy Who is performing the assignment
     * @param string   $reason     Optional reason
     * @return array ['success' => int, 'failed' => int]
     */
    public function bulkAssign(array $leadIds, int $userId, ?int $assignedBy = null, string $reason = ''): array
    {
        $success = 0;
        $failed = 0;

        foreach ($leadIds as $leadId) {
            if ($this->manualAssign((int) $leadId, $userId, $assignedBy, $reason)) {
                $success++;
            } else {
                $failed++;
            }
        }

        // Audit log for bulk operation
        AuditLog::log('lead_assigned_bulk', $assignedBy, 'leads', null, null, [
            'lead_count' => count($leadIds),
            'to_user' => $userId,
            'assigned_by' => $assignedBy,
            'success' => $success,
            'failed' => $failed,
        ]);

        return ['success' => $success, 'failed' => $failed];
    }

    /**
     * Reassign all leads from one user to another.
     * Useful when an agent leaves or goes on vacation.
     *
     * @param int      $fromUserId Source user
     * @param int      $toUserId   Target user
     * @param int|null $reassignBy Who is performing
     * @param string   $reason     Reason (e.g., "Agent on leave")
     * @return int Number of leads reassigned
     */
    public function reassignAll(int $fromUserId, int $toUserId, ?int $reassignBy = null, string $reason = ''): int
    {
        // Get all active leads assigned to the source user
        $stmt = $this->db->prepare(
            "SELECT id, first_name, last_name FROM leads
             WHERE assigned_to = :from_user AND deleted_at IS NULL"
        );
        $stmt->execute([':from_user' => $fromUserId]);
        $leads = $stmt->fetchAll();

        $count = 0;
        foreach ($leads as $lead) {
            // Update assignment
            $updateStmt = $this->db->prepare("UPDATE leads SET assigned_to = :to_user WHERE id = :id");
            $updateStmt->execute([':to_user' => $toUserId, ':id' => $lead['id']]);

            // Record history
            $this->recordHistory((int) $lead['id'], $fromUserId, $toUserId, $reassignBy, 'reassign', null, $reason);

            $count++;
        }

        // Update capacities in bulk
        $this->recalculateCapacity($fromUserId);
        $this->recalculateCapacity($toUserId);

        // Notify agents
        $toAgentName = $this->getAgentName($toUserId);
        $fromAgentName = $this->getAgentName($fromUserId);

        if ($count > 0) {
            // Notify new agent
            $notification = new NotificationModel($this->db);
            $notification->create([
                'user_id' => $toUserId,
                'type' => 'leads_bulk_reassigned',
                'title' => 'Leads Reassigned',
                'message' => "{$count} leads have been reassigned to you from {$fromAgentName}.",
                'entity_type' => 'user',
                'entity_id' => $fromUserId,
            ]);

            // Notify previous agent
            $notification->create([
                'user_id' => $fromUserId,
                'type' => 'leads_bulk_reassigned',
                'title' => 'Leads Reassigned',
                'message' => "{$count} leads have been reassigned from you to {$toAgentName}.",
                'entity_type' => 'user',
                'entity_id' => $toUserId,
            ]);
        }

        // Audit log
        AuditLog::log('leads_reassigned_bulk', $reassignBy, 'leads', null, null, [
            'from_user' => $fromUserId,
            'to_user' => $toUserId,
            'count' => $count,
            'assigned_by' => $reassignBy,
            'reason' => $reason,
        ]);

        return $count;
    }

    // ==================================================================
    // ROUND-ROBIN STRATEGY
    // ==================================================================

    /**
     * Assign a lead using round-robin strategy.
     *
     * @param array $rule    The assignment_rules row
     * @param int   $leadId
     * @param array $leadData
     * @return int|null Assigned user ID
     */
    private function roundRobinAssign(array $rule, int $leadId, array $leadData): ?int
    {
        $config = !empty($rule['config']) ? json_decode($rule['config'], true) : [];
        $skipInactive = $config['skip_inactive'] ?? true;
        $skipAtCapacity = $config['skip_at_capacity'] ?? true;

        // Get agent list
        $agentIds = $config['agent_ids'] ?? [];
        if (empty($agentIds)) {
            $agentIds = $this->getAllActiveSalesAgentIds();
        }

        if (empty($agentIds)) {
            return null;
        }

        // Get tracker
        $stmt = $this->db->prepare("SELECT * FROM round_robin_tracker WHERE rule_id = :rule_id");
        $stmt->execute([':rule_id' => $rule['id']]);
        $tracker = $stmt->fetch();

        $lastAssignedUserId = $tracker ? (int) ($tracker['last_assigned_user_id'] ?? 0) : 0;
        $cycleCount = $tracker ? (int) ($tracker['cycle_count'] ?? 0) : 0;

        // Find the next agent after the last assigned
        $startIndex = 0;
        if ($lastAssignedUserId > 0) {
            $pos = array_search($lastAssignedUserId, $agentIds);
            if ($pos !== false) {
                $startIndex = ($pos + 1) % count($agentIds);
            }
        }

        $agentCount = count($agentIds);
        $selectedAgent = null;

        for ($i = 0; $i < $agentCount; $i++) {
            $index = ($startIndex + $i) % $agentCount;
            $candidateId = (int) $agentIds[$index];

            // Check if agent is active
            if ($skipInactive && !$this->isAgentActive($candidateId)) {
                continue;
            }

            // Check capacity
            if ($skipAtCapacity && $this->isAgentAtCapacity($candidateId)) {
                continue;
            }

            $selectedAgent = $candidateId;
            break;
        }

        if ($selectedAgent === null) {
            return null;
        }

        // Update or insert tracker
        if ($tracker) {
            $stmt = $this->db->prepare(
                "UPDATE round_robin_tracker SET last_assigned_user_id = :user_id, last_assigned_at = CURRENT_TIMESTAMP,
                 cycle_count = :cycle WHERE rule_id = :rule_id"
            );
            $newCycle = ($startIndex + array_search($selectedAgent, $agentIds) >= $agentCount) ? $cycleCount + 1 : $cycleCount;
            $stmt->execute([
                ':user_id' => $selectedAgent,
                ':cycle' => $newCycle,
                ':rule_id' => $rule['id'],
            ]);
        } else {
            $stmt = $this->db->prepare(
                "INSERT INTO round_robin_tracker (rule_id, last_assigned_user_id, last_assigned_at, cycle_count)
                 VALUES (:rule_id, :user_id, CURRENT_TIMESTAMP, 0)"
            );
            $stmt->execute([':rule_id' => $rule['id'], ':user_id' => $selectedAgent]);
        }

        return $selectedAgent;
    }

    // ==================================================================
    // LOAD-BASED STRATEGY
    // ==================================================================

    /**
     * Assign a lead to the agent with the lightest workload.
     *
     * @param array $rule
     * @param int   $leadId
     * @param array $leadData
     * @return int|null Assigned user ID
     */
    private function loadBasedAssign(array $rule, int $leadId, array $leadData): ?int
    {
        $config = !empty($rule['config']) ? json_decode($rule['config'], true) : [];
        $maxActive = $config['max_active_leads'] ?? 50;
        $weightByPriority = $config['weight_by_priority'] ?? false;

        // Get candidate agents
        $agentIds = $config['agent_ids'] ?? [];
        if (empty($agentIds)) {
            $agentIds = $this->getAllActiveSalesAgentIds();
        }

        if (empty($agentIds)) {
            return null;
        }

        $placeholders = implode(',', array_fill(0, count($agentIds), '?'));

        // Query agent capacities, filter available and under limits
        $sql = "SELECT ac.user_id, ac.current_active_leads, ac.max_active_leads, ac.today_assignments, ac.max_daily_assignments
                FROM agent_capacity ac
                INNER JOIN users u ON u.id = ac.user_id
                WHERE ac.user_id IN ($placeholders)
                  AND ac.is_available = 1
                  AND u.is_active = 1
                  AND u.deleted_at IS NULL
                  AND ac.current_active_leads < ac.max_active_leads
                  AND ac.today_assignments < ac.max_daily_assignments
                ORDER BY ac.current_active_leads ASC";

        $stmt = $this->db->prepare($sql);
        $stmt->execute(array_map('intval', $agentIds));
        $candidates = $stmt->fetchAll();

        if (empty($candidates)) {
            return null;
        }

        // If weight by priority and lead is High/Urgent, prefer agents with fewer high-priority leads
        if ($weightByPriority && in_array($leadData['priority'] ?? '', ['High', 'Urgent'])) {
            // Count high-priority leads per candidate
            foreach ($candidates as &$candidate) {
                $hpStmt = $this->db->prepare(
                    "SELECT COUNT(*) FROM leads
                     WHERE assigned_to = :user_id AND deleted_at IS NULL
                       AND priority IN ('High', 'Urgent')
                       AND status_id NOT IN (SELECT id FROM lead_statuses WHERE is_won = 1 OR is_lost = 1)"
                );
                $hpStmt->execute([':user_id' => $candidate['user_id']]);
                $candidate['high_priority_count'] = (int) $hpStmt->fetchColumn();
            }
            unset($candidate);

            // Sort by high-priority count ascending, then by current_active_leads ascending
            usort($candidates, function ($a, $b) {
                if ($a['high_priority_count'] !== $b['high_priority_count']) {
                    return $a['high_priority_count'] - $b['high_priority_count'];
                }
                return $a['current_active_leads'] - $b['current_active_leads'];
            });
        }

        return (int) $candidates[0]['user_id'];
    }

    // ==================================================================
    // TERRITORY-BASED STRATEGY
    // ==================================================================

    /**
     * Assign a lead based on territory matching.
     *
     * @param array $rule
     * @param int   $leadId
     * @param array $leadData
     * @return int|null Assigned user ID
     */
    private function territoryBasedAssign(array $rule, int $leadId, array $leadData): ?int
    {
        $config = !empty($rule['config']) ? json_decode($rule['config'], true) : [];
        $fallbackStrategy = $config['fallback_strategy'] ?? 'round_robin';

        // Get all active territories
        $stmt = $this->db->query(
            "SELECT * FROM territories WHERE is_active = 1 AND deleted_at IS NULL ORDER BY id ASC"
        );
        $territories = $stmt->fetchAll();

        foreach ($territories as $territory) {
            if ($this->matchesTerritory($leadData, $territory)) {
                // Get agents for this territory
                $agentStmt = $this->db->prepare(
                    "SELECT ta.user_id, ta.is_primary, ta.max_leads, ac.current_active_leads, ac.is_available
                     FROM territory_agents ta
                     LEFT JOIN agent_capacity ac ON ac.user_id = ta.user_id
                     INNER JOIN users u ON u.id = ta.user_id AND u.is_active = 1 AND u.deleted_at IS NULL
                     WHERE ta.territory_id = :territory_id
                     ORDER BY ta.is_primary DESC, ac.current_active_leads ASC"
                );
                $agentStmt->execute([':territory_id' => $territory['id']]);
                $agents = $agentStmt->fetchAll();

                foreach ($agents as $agent) {
                    // Check availability
                    if (isset($agent['is_available']) && !$agent['is_available']) {
                        continue;
                    }

                    // Check max_leads limit for this territory assignment
                    if ($agent['max_leads'] !== null) {
                        $countStmt = $this->db->prepare(
                            "SELECT COUNT(*) FROM leads WHERE assigned_to = :user_id AND deleted_at IS NULL
                             AND status_id NOT IN (SELECT id FROM lead_statuses WHERE is_won = 1 OR is_lost = 1)"
                        );
                        $countStmt->execute([':user_id' => $agent['user_id']]);
                        $currentLeads = (int) $countStmt->fetchColumn();
                        if ($currentLeads >= (int) $agent['max_leads']) {
                            continue;
                        }
                    }

                    // Check general capacity
                    if (!$this->isAgentAtCapacity((int) $agent['user_id'])) {
                        return (int) $agent['user_id'];
                    }
                }
            }
        }

        // Fallback strategy if no territory matched
        if ($fallbackStrategy === 'round_robin') {
            // Find or create a default round-robin rule for fallback
            $defaultRule = $this->getDefaultRule();
            if ($defaultRule && $defaultRule['strategy'] === 'round_robin') {
                return $this->roundRobinAssign($defaultRule, $leadId, $leadData);
            }
            // Create a temporary rule-like array for round robin
            $tempRule = [
                'id' => $rule['id'],
                'strategy' => 'round_robin',
                'config' => json_encode(['skip_inactive' => true, 'skip_at_capacity' => true]),
            ];
            return $this->roundRobinAssign($tempRule, $leadId, $leadData);
        } elseif ($fallbackStrategy === 'load_based') {
            $tempRule = [
                'id' => $rule['id'],
                'strategy' => 'load_based',
                'config' => json_encode([]),
            ];
            return $this->loadBasedAssign($tempRule, $leadId, $leadData);
        }

        return null;
    }

    /**
     * Check if a lead matches a territory's patterns.
     *
     * @param array $lead      Lead data
     * @param array $territory Territory row with match_field, match_patterns
     * @return bool
     */
    private function matchesTerritory(array $lead, array $territory): bool
    {
        $patterns = json_decode($territory['match_patterns'], true);
        if (!$patterns || empty($patterns['patterns'])) {
            return false;
        }

        $matchType = $patterns['match_type'] ?? 'contains';
        $matchField = $territory['match_field'];

        // Get the value to match against
        $value = '';
        switch ($matchField) {
            case 'company':
                $value = $lead['company'] ?? '';
                break;
            case 'phone':
                $value = $lead['phone'] ?? '';
                break;
            case 'email_domain':
                $email = $lead['email'] ?? '';
                $value = strpos($email, '@') !== false ? substr($email, strpos($email, '@')) : '';
                break;
            case 'custom_field':
                $value = $lead['custom_field'] ?? '';
                break;
        }

        if (empty($value)) {
            return false;
        }

        foreach ($patterns['patterns'] as $pattern) {
            switch ($matchType) {
                case 'contains':
                    if (stripos($value, $pattern) !== false) {
                        return true;
                    }
                    break;
                case 'prefix':
                    if (stripos($value, $pattern) === 0) {
                        return true;
                    }
                    break;
                case 'suffix':
                    if (substr(strtolower($value), -strlen($pattern)) === strtolower($pattern)) {
                        return true;
                    }
                    break;
                case 'regex':
                    if (@preg_match('/' . $pattern . '/i', $value)) {
                        return true;
                    }
                    break;
            }
        }

        return false;
    }

    // ==================================================================
    // RULE MATCHING
    // ==================================================================

    /**
     * Find the highest-priority active rule whose conditions match the lead.
     *
     * @param array $leadData
     * @return array|null Rule row or null
     */
    private function findMatchingRule(array $leadData): ?array
    {
        $stmt = $this->db->query(
            "SELECT * FROM assignment_rules
             WHERE is_active = 1 AND deleted_at IS NULL
             ORDER BY priority DESC, is_default ASC, id ASC"
        );
        $rules = $stmt->fetchAll();

        $defaultRule = null;

        foreach ($rules as $rule) {
            $conditions = !empty($rule['conditions']) ? json_decode($rule['conditions'], true) : [];

            if (empty($conditions)) {
                // Rule applies to all leads
                if ($rule['is_default']) {
                    $defaultRule = $rule;
                    continue; // Keep looking for a more specific match
                }
                return $rule;
            }

            if ($this->ruleConditionsMatch($conditions, $leadData)) {
                return $rule;
            }
        }

        // Fall back to default rule
        return $defaultRule;
    }

    /**
     * Check if a rule's conditions match a lead.
     *
     * @param array $conditions Decoded JSON conditions
     * @param array $leadData   Lead data
     * @return bool
     */
    private function ruleConditionsMatch(array $conditions, array $leadData): bool
    {
        // Match source_ids
        if (!empty($conditions['source_ids'])) {
            $leadSourceId = $leadData['source_id'] ?? null;
            if ($leadSourceId === null || !in_array((int) $leadSourceId, array_map('intval', $conditions['source_ids']))) {
                return false;
            }
        }

        // Match priorities
        if (!empty($conditions['priorities'])) {
            $leadPriority = $leadData['priority'] ?? 'Medium';
            if (!in_array($leadPriority, $conditions['priorities'])) {
                return false;
            }
        }

        // Match capture_sources
        if (!empty($conditions['capture_sources'])) {
            $captureSource = $leadData['capture_source'] ?? 'manual';
            if (!in_array($captureSource, $conditions['capture_sources'])) {
                return false;
            }
        }

        return true;
    }

    // ==================================================================
    // CAPACITY MANAGEMENT
    // ==================================================================

    /**
     * Recalculate current_active_leads for an agent based on actual lead count.
     * Active leads = non-deleted, non-converted, non-lost leads assigned to the user.
     *
     * @param int $userId
     * @return void
     */
    public function recalculateCapacity(int $userId): void
    {
        $stmt = $this->db->prepare(
            "SELECT COUNT(*) FROM leads l
             WHERE l.assigned_to = :user_id
               AND l.deleted_at IS NULL
               AND l.status_id NOT IN (SELECT id FROM lead_statuses WHERE is_won = 1 OR is_lost = 1)"
        );
        $stmt->execute([':user_id' => $userId]);
        $count = (int) $stmt->fetchColumn();

        // Upsert agent_capacity
        $stmt = $this->db->prepare(
            "INSERT INTO agent_capacity (user_id, current_active_leads) VALUES (:user_id, :count)
             ON DUPLICATE KEY UPDATE current_active_leads = :count2"
        );
        $stmt->execute([':user_id' => $userId, ':count' => $count, ':count2' => $count]);
    }

    /**
     * Recalculate capacity for all agents.
     *
     * @return void
     */
    public function recalculateAllCapacities(): void
    {
        $stmt = $this->db->query(
            "SELECT id FROM users
             WHERE role IN ('sales_executive', 'sales_manager')
               AND is_active = 1 AND deleted_at IS NULL"
        );
        $users = $stmt->fetchAll();

        foreach ($users as $user) {
            $this->recalculateCapacity((int) $user['id']);
        }
    }

    /**
     * Increment today_assignments for a user. Reset if last_assigned_at is not today.
     *
     * @param int $userId
     * @return void
     */
    private function incrementDailyAssignment(int $userId): void
    {
        // First ensure the capacity record exists
        $stmt = $this->db->prepare(
            "INSERT INTO agent_capacity (user_id, today_assignments, last_assigned_at)
             VALUES (:user_id, 1, CURRENT_TIMESTAMP)
             ON DUPLICATE KEY UPDATE
               today_assignments = IF(DATE(last_assigned_at) = CURDATE(), today_assignments + 1, 1),
               last_assigned_at = CURRENT_TIMESTAMP"
        );
        $stmt->execute([':user_id' => $userId]);
    }

    /**
     * Update agent_capacity after a lead assignment.
     *
     * @param int|null $fromUserId Previous assignee (decrement)
     * @param int      $toUserId   New assignee (increment)
     * @return void
     */
    private function updateCapacityCounts(?int $fromUserId, int $toUserId): void
    {
        // Increment for new assignee
        $stmt = $this->db->prepare(
            "INSERT INTO agent_capacity (user_id, current_active_leads, today_assignments, last_assigned_at)
             VALUES (:user_id, 1, 1, CURRENT_TIMESTAMP)
             ON DUPLICATE KEY UPDATE
               current_active_leads = current_active_leads + 1,
               today_assignments = IF(DATE(last_assigned_at) = CURDATE(), today_assignments + 1, 1),
               last_assigned_at = CURRENT_TIMESTAMP"
        );
        $stmt->execute([':user_id' => $toUserId]);

        // Decrement for previous assignee
        if ($fromUserId !== null) {
            $stmt = $this->db->prepare(
                "UPDATE agent_capacity SET current_active_leads = GREATEST(0, current_active_leads - 1)
                 WHERE user_id = :user_id"
            );
            $stmt->execute([':user_id' => $fromUserId]);
        }
    }

    /**
     * Get capacity info for a specific agent.
     *
     * @param int $userId
     * @return array|null
     */
    public function getAgentCapacity(int $userId): ?array
    {
        $stmt = $this->db->prepare(
            "SELECT ac.*, u.username, u.first_name, u.last_name, u.role
             FROM agent_capacity ac
             INNER JOIN users u ON u.id = ac.user_id
             WHERE ac.user_id = :user_id"
        );
        $stmt->execute([':user_id' => $userId]);
        $result = $stmt->fetch();
        return $result ?: null;
    }

    /**
     * Update capacity settings for an agent (admin/manager action).
     *
     * @param int   $userId
     * @param array $settings ['max_active_leads', 'max_daily_assignments', 'is_available', 'availability_note']
     * @return bool
     */
    public function updateAgentCapacity(int $userId, array $settings): bool
    {
        $oldCapacity = $this->getAgentCapacity($userId);

        $stmt = $this->db->prepare(
            "INSERT INTO agent_capacity (user_id, max_active_leads, max_daily_assignments, is_available, availability_note)
             VALUES (:user_id, :max_active, :max_daily, :available, :note)
             ON DUPLICATE KEY UPDATE
               max_active_leads = :max_active2,
               max_daily_assignments = :max_daily2,
               is_available = :available2,
               availability_note = :note2"
        );

        $result = $stmt->execute([
            ':user_id'    => $userId,
            ':max_active' => $settings['max_active_leads'] ?? 50,
            ':max_daily'  => $settings['max_daily_assignments'] ?? 20,
            ':available'  => $settings['is_available'] ?? 1,
            ':note'       => $settings['availability_note'] ?? null,
            ':max_active2' => $settings['max_active_leads'] ?? 50,
            ':max_daily2'  => $settings['max_daily_assignments'] ?? 20,
            ':available2'  => $settings['is_available'] ?? 1,
            ':note2'       => $settings['availability_note'] ?? null,
        ]);

        if ($result) {
            AuditLog::log('agent_capacity_updated', null, 'agent_capacity', $userId,
                $oldCapacity ? ['max_active_leads' => $oldCapacity['max_active_leads'], 'is_available' => $oldCapacity['is_available']] : null,
                $settings
            );
        }

        return $result;
    }

    /**
     * Get all agent capacities with user info.
     *
     * @return array
     */
    public function getAllAgentCapacities(): array
    {
        $stmt = $this->db->query(
            "SELECT ac.*, u.username, u.first_name, u.last_name, u.role, u.is_active as user_active
             FROM agent_capacity ac
             INNER JOIN users u ON u.id = ac.user_id
             WHERE u.deleted_at IS NULL
             ORDER BY u.username ASC"
        );
        return $stmt->fetchAll();
    }

    // ==================================================================
    // ASSIGNMENT HISTORY / REPORTING
    // ==================================================================

    /**
     * Get assignment history for a lead.
     *
     * @param int $leadId
     * @return array
     */
    public function getHistoryForLead(int $leadId): array
    {
        $stmt = $this->db->prepare(
            "SELECT ah.*,
                    uf.username as from_username, uf.first_name as from_first_name, uf.last_name as from_last_name,
                    ut.username as to_username, ut.first_name as to_first_name, ut.last_name as to_last_name,
                    ub.username as by_username,
                    ar.name as rule_name, ar.strategy as rule_strategy
             FROM assignment_history ah
             LEFT JOIN users uf ON uf.id = ah.assigned_from
             LEFT JOIN users ut ON ut.id = ah.assigned_to
             LEFT JOIN users ub ON ub.id = ah.assigned_by
             LEFT JOIN assignment_rules ar ON ar.id = ah.rule_id
             WHERE ah.lead_id = :lead_id
             ORDER BY ah.created_at DESC"
        );
        $stmt->execute([':lead_id' => $leadId]);
        return $stmt->fetchAll();
    }

    /**
     * Get assignment history for an agent.
     *
     * @param int $userId
     * @param int $limit
     * @return array
     */
    public function getHistoryForAgent(int $userId, int $limit = 50): array
    {
        $stmt = $this->db->prepare(
            "SELECT ah.*,
                    l.first_name as lead_first_name, l.last_name as lead_last_name, l.email as lead_email,
                    uf.username as from_username,
                    ut.username as to_username,
                    ub.username as by_username,
                    ar.name as rule_name
             FROM assignment_history ah
             LEFT JOIN leads l ON l.id = ah.lead_id
             LEFT JOIN users uf ON uf.id = ah.assigned_from
             LEFT JOIN users ut ON ut.id = ah.assigned_to
             LEFT JOIN users ub ON ub.id = ah.assigned_by
             LEFT JOIN assignment_rules ar ON ar.id = ah.rule_id
             WHERE ah.assigned_to = :user_id OR ah.assigned_from = :user_id2
             ORDER BY ah.created_at DESC
             LIMIT :lim"
        );
        $stmt->bindValue(':user_id', $userId, PDO::PARAM_INT);
        $stmt->bindValue(':user_id2', $userId, PDO::PARAM_INT);
        $stmt->bindValue(':lim', $limit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    /**
     * Get assignment statistics: counts by type, by agent, unassigned count.
     *
     * @return array
     */
    public function getAssignmentStats(): array
    {
        $stats = [];

        // Counts by type (today)
        $stmt = $this->db->query(
            "SELECT assignment_type, COUNT(*) as cnt FROM assignment_history
             WHERE DATE(created_at) = CURDATE()
             GROUP BY assignment_type"
        );
        $stats['today_by_type'] = [];
        while ($row = $stmt->fetch()) {
            $stats['today_by_type'][$row['assignment_type']] = (int) $row['cnt'];
        }

        // Total assigned today
        $stmt = $this->db->query(
            "SELECT COUNT(*) FROM assignment_history WHERE DATE(created_at) = CURDATE()"
        );
        $stats['assigned_today'] = (int) $stmt->fetchColumn();

        // Auto-assigned today
        $stmt = $this->db->query(
            "SELECT COUNT(*) FROM assignment_history
             WHERE DATE(created_at) = CURDATE()
               AND assignment_type IN ('auto', 'round_robin', 'load_based', 'territory')"
        );
        $stats['auto_assigned_today'] = (int) $stmt->fetchColumn();

        // Manually assigned today
        $stmt = $this->db->query(
            "SELECT COUNT(*) FROM assignment_history
             WHERE DATE(created_at) = CURDATE()
               AND assignment_type IN ('manual', 'bulk')"
        );
        $stats['manual_assigned_today'] = (int) $stmt->fetchColumn();

        // Unassigned count
        $stats['unassigned_count'] = $this->getUnassignedCount();

        // By agent (top 10 today)
        $stmt = $this->db->query(
            "SELECT ah.assigned_to, u.username, u.first_name, u.last_name, COUNT(*) as cnt
             FROM assignment_history ah
             INNER JOIN users u ON u.id = ah.assigned_to
             WHERE DATE(ah.created_at) = CURDATE()
             GROUP BY ah.assigned_to, u.username, u.first_name, u.last_name
             ORDER BY cnt DESC LIMIT 10"
        );
        $stats['today_by_agent'] = $stmt->fetchAll();

        return $stats;
    }

    /**
     * Get count of unassigned leads (assigned_to IS NULL and not deleted/converted/lost).
     *
     * @return int
     */
    public function getUnassignedCount(): int
    {
        $stmt = $this->db->query(
            "SELECT COUNT(*) FROM leads l
             WHERE l.assigned_to IS NULL
               AND l.deleted_at IS NULL
               AND l.status_id NOT IN (SELECT id FROM lead_statuses WHERE is_won = 1 OR is_lost = 1)"
        );
        return (int) $stmt->fetchColumn();
    }

    /**
     * Get unassigned leads with pagination.
     *
     * @param int $page
     * @param int $perPage
     * @return array ['leads' => array, 'total' => int, 'pages' => int]
     */
    public function getUnassignedLeads(int $page = 1, int $perPage = 20): array
    {
        $offset = ($page - 1) * $perPage;

        $countStmt = $this->db->query(
            "SELECT COUNT(*) FROM leads l
             WHERE l.assigned_to IS NULL
               AND l.deleted_at IS NULL
               AND l.status_id NOT IN (SELECT id FROM lead_statuses WHERE is_won = 1 OR is_lost = 1)"
        );
        $total = (int) $countStmt->fetchColumn();

        $stmt = $this->db->prepare(
            "SELECT l.*, ls.name as source_name, lst.name as status_name
             FROM leads l
             LEFT JOIN lead_sources ls ON ls.id = l.source_id
             LEFT JOIN lead_statuses lst ON lst.id = l.status_id
             WHERE l.assigned_to IS NULL
               AND l.deleted_at IS NULL
               AND l.status_id NOT IN (SELECT id FROM lead_statuses WHERE is_won = 1 OR is_lost = 1)
             ORDER BY l.created_at DESC
             LIMIT :lim OFFSET :off"
        );
        $stmt->bindValue(':lim', $perPage, PDO::PARAM_INT);
        $stmt->bindValue(':off', $offset, PDO::PARAM_INT);
        $stmt->execute();

        return [
            'leads' => $stmt->fetchAll(),
            'total' => $total,
            'pages' => (int) ceil($total / $perPage),
            'page'  => $page,
        ];
    }

    /**
     * Get recent assignment history with optional filters.
     *
     * @param int         $limit
     * @param string|null $type
     * @param int|null    $agentId
     * @return array
     */
    public function getRecentHistory(int $limit = 20, ?string $type = null, ?int $agentId = null): array
    {
        $sql = "SELECT ah.*,
                       l.first_name as lead_first_name, l.last_name as lead_last_name, l.email as lead_email,
                       uf.username as from_username, uf.first_name as from_first_name, uf.last_name as from_last_name,
                       ut.username as to_username, ut.first_name as to_first_name, ut.last_name as to_last_name,
                       ub.username as by_username,
                       ar.name as rule_name, ar.strategy as rule_strategy
                FROM assignment_history ah
                LEFT JOIN leads l ON l.id = ah.lead_id
                LEFT JOIN users uf ON uf.id = ah.assigned_from
                LEFT JOIN users ut ON ut.id = ah.assigned_to
                LEFT JOIN users ub ON ub.id = ah.assigned_by
                LEFT JOIN assignment_rules ar ON ar.id = ah.rule_id
                WHERE 1=1";

        $params = [];

        if ($type) {
            $sql .= " AND ah.assignment_type = :type";
            $params[':type'] = $type;
        }

        if ($agentId) {
            $sql .= " AND (ah.assigned_to = :agent_id OR ah.assigned_from = :agent_id2)";
            $params[':agent_id'] = $agentId;
            $params[':agent_id2'] = $agentId;
        }

        $sql .= " ORDER BY ah.created_at DESC LIMIT :lim";

        $stmt = $this->db->prepare($sql);
        foreach ($params as $key => $val) {
            $stmt->bindValue($key, $val);
        }
        $stmt->bindValue(':lim', $limit, PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll();
    }

    // ==================================================================
    // RULE CRUD
    // ==================================================================

    /**
     * Get all assignment rules (excluding soft-deleted).
     *
     * @return array
     */
    public function getRules(): array
    {
        $stmt = $this->db->query(
            "SELECT ar.*, u.username as created_by_username
             FROM assignment_rules ar
             LEFT JOIN users u ON u.id = ar.created_by
             WHERE ar.deleted_at IS NULL
             ORDER BY ar.priority DESC, ar.id ASC"
        );
        return $stmt->fetchAll();
    }

    /**
     * Get a single rule by ID.
     *
     * @param int $id
     * @return array|null
     */
    public function getRuleById(int $id): ?array
    {
        $stmt = $this->db->prepare(
            "SELECT * FROM assignment_rules WHERE id = :id AND deleted_at IS NULL"
        );
        $stmt->execute([':id' => $id]);
        $result = $stmt->fetch();
        return $result ?: null;
    }

    /**
     * Create a new assignment rule.
     *
     * @param array $data
     * @return int|false New rule ID or false
     */
    public function createRule(array $data)
    {
        $stmt = $this->db->prepare(
            "INSERT INTO assignment_rules (name, description, strategy, is_active, is_default, priority, conditions, config, created_by)
             VALUES (:name, :description, :strategy, :is_active, :is_default, :priority, :conditions, :config, :created_by)"
        );

        $success = $stmt->execute([
            ':name'        => $data['name'],
            ':description' => $data['description'] ?? null,
            ':strategy'    => $data['strategy'],
            ':is_active'   => $data['is_active'] ?? 1,
            ':is_default'  => $data['is_default'] ?? 0,
            ':priority'    => $data['priority'] ?? 0,
            ':conditions'  => !empty($data['conditions']) ? (is_string($data['conditions']) ? $data['conditions'] : json_encode($data['conditions'])) : null,
            ':config'      => !empty($data['config']) ? (is_string($data['config']) ? $data['config'] : json_encode($data['config'])) : null,
            ':created_by'  => $data['created_by'] ?? null,
        ]);

        if ($success) {
            $ruleId = (int) $this->db->lastInsertId();
            AuditLog::log('assignment_rule_created', $data['created_by'] ?? null, 'assignment_rules', $ruleId, null, [
                'name' => $data['name'],
                'strategy' => $data['strategy'],
            ]);
            return $ruleId;
        }

        return false;
    }

    /**
     * Update an existing assignment rule.
     *
     * @param int   $id
     * @param array $data
     * @return bool
     */
    public function updateRule(int $id, array $data): bool
    {
        $oldRule = $this->getRuleById($id);

        $stmt = $this->db->prepare(
            "UPDATE assignment_rules SET
                name = :name, description = :description, strategy = :strategy,
                is_active = :is_active, is_default = :is_default, priority = :priority,
                conditions = :conditions, config = :config
             WHERE id = :id AND deleted_at IS NULL"
        );

        $result = $stmt->execute([
            ':name'        => $data['name'],
            ':description' => $data['description'] ?? null,
            ':strategy'    => $data['strategy'],
            ':is_active'   => $data['is_active'] ?? 1,
            ':is_default'  => $data['is_default'] ?? 0,
            ':priority'    => $data['priority'] ?? 0,
            ':conditions'  => !empty($data['conditions']) ? (is_string($data['conditions']) ? $data['conditions'] : json_encode($data['conditions'])) : null,
            ':config'      => !empty($data['config']) ? (is_string($data['config']) ? $data['config'] : json_encode($data['config'])) : null,
            ':id'          => $id,
        ]);

        if ($result) {
            AuditLog::log('assignment_rule_updated', null, 'assignment_rules', $id,
                $oldRule ? ['name' => $oldRule['name'], 'strategy' => $oldRule['strategy']] : null,
                ['name' => $data['name'], 'strategy' => $data['strategy']]
            );
        }

        return $result;
    }

    /**
     * Soft-delete a rule.
     *
     * @param int $id
     * @return bool
     */
    public function deleteRule(int $id): bool
    {
        $rule = $this->getRuleById($id);
        $stmt = $this->db->prepare("UPDATE assignment_rules SET deleted_at = CURRENT_TIMESTAMP WHERE id = :id");
        $result = $stmt->execute([':id' => $id]);

        if ($result && $rule) {
            AuditLog::log('assignment_rule_deleted', null, 'assignment_rules', $id, null, [
                'name' => $rule['name'],
            ]);
        }

        return $result;
    }

    // ==================================================================
    // TERRITORY CRUD
    // ==================================================================

    /**
     * Get all active territories with agent counts.
     *
     * @return array
     */
    public function getTerritories(): array
    {
        $stmt = $this->db->query(
            "SELECT t.*, COUNT(ta.id) as agent_count
             FROM territories t
             LEFT JOIN territory_agents ta ON ta.territory_id = t.id
             WHERE t.deleted_at IS NULL
             GROUP BY t.id
             ORDER BY t.name ASC"
        );
        return $stmt->fetchAll();
    }

    /**
     * Get a single territory by ID with its agents.
     *
     * @param int $id
     * @return array|null
     */
    public function getTerritoryById(int $id): ?array
    {
        $stmt = $this->db->prepare(
            "SELECT * FROM territories WHERE id = :id AND deleted_at IS NULL"
        );
        $stmt->execute([':id' => $id]);
        $territory = $stmt->fetch();

        if (!$territory) {
            return null;
        }

        // Get agents
        $agentStmt = $this->db->prepare(
            "SELECT ta.*, u.username, u.first_name, u.last_name, u.role
             FROM territory_agents ta
             INNER JOIN users u ON u.id = ta.user_id
             WHERE ta.territory_id = :territory_id
             ORDER BY ta.is_primary DESC, u.username ASC"
        );
        $agentStmt->execute([':territory_id' => $id]);
        $territory['agents'] = $agentStmt->fetchAll();

        return $territory;
    }

    /**
     * Create a territory.
     *
     * @param array $data
     * @return int|false
     */
    public function createTerritory(array $data)
    {
        $stmt = $this->db->prepare(
            "INSERT INTO territories (name, description, type, match_field, match_patterns, is_active)
             VALUES (:name, :description, :type, :match_field, :match_patterns, :is_active)"
        );

        $success = $stmt->execute([
            ':name'           => $data['name'],
            ':description'    => $data['description'] ?? null,
            ':type'           => $data['type'] ?? 'region',
            ':match_field'    => $data['match_field'] ?? 'company',
            ':match_patterns' => is_string($data['match_patterns']) ? $data['match_patterns'] : json_encode($data['match_patterns']),
            ':is_active'      => $data['is_active'] ?? 1,
        ]);

        if ($success) {
            $id = (int) $this->db->lastInsertId();
            AuditLog::log('territory_created', null, 'territories', $id, null, [
                'name' => $data['name'],
            ]);
            return $id;
        }

        return false;
    }

    /**
     * Update a territory.
     *
     * @param int   $id
     * @param array $data
     * @return bool
     */
    public function updateTerritory(int $id, array $data): bool
    {
        $oldTerritory = $this->getTerritoryById($id);

        $stmt = $this->db->prepare(
            "UPDATE territories SET
                name = :name, description = :description, type = :type,
                match_field = :match_field, match_patterns = :match_patterns,
                is_active = :is_active
             WHERE id = :id AND deleted_at IS NULL"
        );

        $result = $stmt->execute([
            ':name'           => $data['name'],
            ':description'    => $data['description'] ?? null,
            ':type'           => $data['type'] ?? 'region',
            ':match_field'    => $data['match_field'] ?? 'company',
            ':match_patterns' => is_string($data['match_patterns']) ? $data['match_patterns'] : json_encode($data['match_patterns']),
            ':is_active'      => $data['is_active'] ?? 1,
            ':id'             => $id,
        ]);

        if ($result && $oldTerritory) {
            AuditLog::log('territory_updated', null, 'territories', $id,
                ['name' => $oldTerritory['name']],
                ['name' => $data['name']]
            );
        }

        return $result;
    }

    /**
     * Soft-delete a territory.
     *
     * @param int $id
     * @return bool
     */
    public function deleteTerritory(int $id): bool
    {
        $territory = $this->getTerritoryById($id);
        $stmt = $this->db->prepare("UPDATE territories SET deleted_at = CURRENT_TIMESTAMP WHERE id = :id");
        $result = $stmt->execute([':id' => $id]);

        if ($result && $territory) {
            AuditLog::log('territory_deleted', null, 'territories', $id, null, [
                'name' => $territory['name'],
            ]);
        }

        return $result;
    }

    /**
     * Assign an agent to a territory.
     *
     * @param int      $territoryId
     * @param int      $userId
     * @param bool     $isPrimary
     * @param int|null $maxLeads
     * @return bool
     */
    public function addAgentToTerritory(int $territoryId, int $userId, bool $isPrimary = false, ?int $maxLeads = null): bool
    {
        $stmt = $this->db->prepare(
            "INSERT INTO territory_agents (territory_id, user_id, is_primary, max_leads)
             VALUES (:territory_id, :user_id, :is_primary, :max_leads)
             ON DUPLICATE KEY UPDATE is_primary = :is_primary2, max_leads = :max_leads2"
        );

        return $stmt->execute([
            ':territory_id' => $territoryId,
            ':user_id'      => $userId,
            ':is_primary'   => $isPrimary ? 1 : 0,
            ':max_leads'    => $maxLeads,
            ':is_primary2'  => $isPrimary ? 1 : 0,
            ':max_leads2'   => $maxLeads,
        ]);
    }

    /**
     * Remove an agent from a territory.
     *
     * @param int $territoryId
     * @param int $userId
     * @return bool
     */
    public function removeAgentFromTerritory(int $territoryId, int $userId): bool
    {
        $stmt = $this->db->prepare(
            "DELETE FROM territory_agents WHERE territory_id = :territory_id AND user_id = :user_id"
        );
        return $stmt->execute([':territory_id' => $territoryId, ':user_id' => $userId]);
    }

    // ==================================================================
    // HELPER METHODS
    // ==================================================================

    /**
     * Record an assignment in the assignment_history table.
     *
     * @param int      $leadId
     * @param int|null $fromUserId
     * @param int|null $toUserId
     * @param int|null $assignedBy
     * @param string   $type
     * @param int|null $ruleId
     * @param string   $reason
     * @return void
     */
    private function recordHistory(int $leadId, ?int $fromUserId, ?int $toUserId, ?int $assignedBy, string $type, ?int $ruleId = null, string $reason = ''): void
    {
        $stmt = $this->db->prepare(
            "INSERT INTO assignment_history (lead_id, assigned_from, assigned_to, assigned_by, assignment_type, rule_id, reason)
             VALUES (:lead_id, :from, :to, :by, :type, :rule_id, :reason)"
        );
        $stmt->execute([
            ':lead_id' => $leadId,
            ':from'    => $fromUserId,
            ':to'      => $toUserId,
            ':by'      => $assignedBy,
            ':type'    => $type,
            ':rule_id' => $ruleId,
            ':reason'  => $reason ?: null,
        ]);
    }

    /**
     * Get an agent's display name.
     *
     * @param int $userId
     * @return string
     */
    private function getAgentName(int $userId): string
    {
        $stmt = $this->db->prepare("SELECT username, first_name, last_name FROM users WHERE id = :id");
        $stmt->execute([':id' => $userId]);
        $user = $stmt->fetch();
        if (!$user) {
            return 'Unknown';
        }
        $name = trim(($user['first_name'] ?? '') . ' ' . ($user['last_name'] ?? ''));
        return $name ?: $user['username'];
    }

    /**
     * Get all active sales agent IDs (sales_executive and sales_manager).
     *
     * @return array
     */
    private function getAllActiveSalesAgentIds(): array
    {
        $stmt = $this->db->query(
            "SELECT id FROM users
             WHERE role IN ('sales_executive', 'sales_manager')
               AND is_active = 1 AND deleted_at IS NULL
             ORDER BY id ASC"
        );
        return array_column($stmt->fetchAll(), 'id');
    }

    /**
     * Check if an agent is active.
     *
     * @param int $userId
     * @return bool
     */
    private function isAgentActive(int $userId): bool
    {
        $stmt = $this->db->prepare("SELECT is_active FROM users WHERE id = :id AND deleted_at IS NULL");
        $stmt->execute([':id' => $userId]);
        $result = $stmt->fetchColumn();
        return $result !== false && (int) $result === 1;
    }

    /**
     * Check if an agent is at capacity.
     *
     * @param int $userId
     * @return bool
     */
    private function isAgentAtCapacity(int $userId): bool
    {
        $stmt = $this->db->prepare(
            "SELECT current_active_leads, max_active_leads, today_assignments, max_daily_assignments, is_available
             FROM agent_capacity WHERE user_id = :user_id"
        );
        $stmt->execute([':user_id' => $userId]);
        $cap = $stmt->fetch();

        if (!$cap) {
            return false; // No capacity record = not at capacity
        }

        if (!(int) $cap['is_available']) {
            return true; // Marked as unavailable
        }

        if ((int) $cap['current_active_leads'] >= (int) $cap['max_active_leads']) {
            return true;
        }

        if ((int) $cap['today_assignments'] >= (int) $cap['max_daily_assignments']) {
            return true;
        }

        return false;
    }

    /**
     * Get the default assignment rule.
     *
     * @return array|null
     */
    private function getDefaultRule(): ?array
    {
        $stmt = $this->db->query(
            "SELECT * FROM assignment_rules WHERE is_default = 1 AND is_active = 1 AND deleted_at IS NULL LIMIT 1"
        );
        $result = $stmt->fetch();
        return $result ?: null;
    }

    /**
     * Get agents available for assignment with workload info.
     *
     * @return array
     */
    public function getAvailableAgents(): array
    {
        $stmt = $this->db->query(
            "SELECT u.id, u.username, u.first_name, u.last_name, u.role,
                    COALESCE(ac.current_active_leads, 0) as current_active_leads,
                    COALESCE(ac.max_active_leads, 50) as max_active_leads,
                    COALESCE(ac.is_available, 1) as is_available
             FROM users u
             LEFT JOIN agent_capacity ac ON ac.user_id = u.id
             WHERE u.role IN ('sales_executive', 'sales_manager', 'admin')
               AND u.is_active = 1 AND u.deleted_at IS NULL
             ORDER BY u.username ASC"
        );
        return $stmt->fetchAll();
    }

    // ==================================================================
    // NOTIFICATION HELPERS
    // ==================================================================

    /**
     * Notify an agent about a new lead assignment.
     *
     * @param int    $userId   Agent to notify
     * @param int    $leadId   Assigned lead ID
     * @param string $leadName Name of the lead
     * @return void
     */
    private function notifyAgent(int $userId, int $leadId, string $leadName): void
    {
        try {
            $notification = new NotificationModel($this->db);
            $notification->create([
                'user_id'     => $userId,
                'type'        => 'lead_assigned',
                'title'       => 'New Lead Assigned',
                'message'     => "Lead \"{$leadName}\" has been assigned to you.",
                'entity_type' => 'lead',
                'entity_id'   => $leadId,
            ]);
        } catch (\Exception $e) {
            error_log('LeadAssignment::notifyAgent failed: ' . $e->getMessage());
        }
    }

    /**
     * Notify an agent that a lead was reassigned away from them.
     *
     * @param int    $userId      Agent losing the lead
     * @param int    $leadId      Lead ID
     * @param string $leadName    Lead name
     * @param string $newAgentName New agent's name
     * @return void
     */
    private function notifyReassignment(int $userId, int $leadId, string $leadName, string $newAgentName): void
    {
        try {
            $notification = new NotificationModel($this->db);
            $notification->create([
                'user_id'     => $userId,
                'type'        => 'lead_reassigned',
                'title'       => 'Lead Reassigned',
                'message'     => "Lead \"{$leadName}\" has been reassigned from you to {$newAgentName}.",
                'entity_type' => 'lead',
                'entity_id'   => $leadId,
            ]);
        } catch (\Exception $e) {
            error_log('LeadAssignment::notifyReassignment failed: ' . $e->getMessage());
        }
    }
}
