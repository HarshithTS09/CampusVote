-- ============================================================================
-- CampusVote – Phase 2 Migration: Login Rate Limiting Table
-- ============================================================================
-- Run this migration against the existing `campusvote` database without
-- dropping or resetting any existing tables or records.
-- ============================================================================

USE `campusvote`;

CREATE TABLE IF NOT EXISTS `login_attempts` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `identifier_hash` CHAR(64) NOT NULL COMMENT 'SHA-256 hash of normalized login identifier',
    `ip_address` VARCHAR(45) NOT NULL,
    `failed_attempts` INT UNSIGNED NOT NULL DEFAULT 1,
    `first_failed_at` DATETIME NOT NULL,
    `last_failed_at` DATETIME NOT NULL,
    `locked_until` DATETIME NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_login_attempts_ident_ip` (`identifier_hash`, `ip_address`),
    KEY `idx_login_attempts_ip` (`ip_address`),
    KEY `idx_login_attempts_locked` (`locked_until`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
