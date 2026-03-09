-- =================================================================
-- Lead Assignment Module - Rollback v5
-- =================================================================
-- Drops all tables created by migrations_v5_lead_assignment.sql
-- =================================================================

SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS assignment_history;
DROP TABLE IF EXISTS territory_agents;
DROP TABLE IF EXISTS territories;
DROP TABLE IF EXISTS round_robin_tracker;
DROP TABLE IF EXISTS agent_capacity;
DROP TABLE IF EXISTS assignment_rules;
SET FOREIGN_KEY_CHECKS = 1;
