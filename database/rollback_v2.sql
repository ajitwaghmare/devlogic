-- ============================================================
-- Lead Management System - Rollback Script for v2 Migration
-- ============================================================
-- Drops all v2 tables in reverse dependency order.
-- Usage: mysql -u root -p < database/rollback_v2.sql
-- ============================================================

USE lead_management;

SET FOREIGN_KEY_CHECKS = 0;

-- Reverse dependency order
DROP TABLE IF EXISTS api_keys;
DROP TABLE IF EXISTS audit_logs;
DROP TABLE IF EXISTS notifications;
DROP TABLE IF EXISTS files;
DROP TABLE IF EXISTS communications;
DROP TABLE IF EXISTS campaign_leads;
DROP TABLE IF EXISTS campaigns;
DROP TABLE IF EXISTS tasks;
DROP TABLE IF EXISTS activities;
DROP TABLE IF EXISTS lead_notes;
DROP TABLE IF EXISTS leads;
DROP TABLE IF EXISTS lead_statuses;
DROP TABLE IF EXISTS lead_sources;
DROP TABLE IF EXISTS users;

SET FOREIGN_KEY_CHECKS = 1;
