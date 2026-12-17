-- ============================================================================
-- CampusVote – Phase 4 Migration: Admin Audit Logs Table
-- ============================================================================
-- Non-destructive migration. Does not alter or drop existing tables/records.
-- ============================================================================

USE `campusvote`;

CREATE TABLE IF NOT EXISTS `audit_logs` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `admin_user_id` INT UNSIGNED NULL DEFAULT NULL COMMENT 'Nullable for failed admin login attempts with unknown email',
    `action` VARCHAR(80) NOT NULL,
    `entity_type` VARCHAR(50) NOT NULL,
    `entity_id` INT UNSIGNED NULL DEFAULT NULL,
    `details` VARCHAR(255) NULL DEFAULT NULL COMMENT 'Non-sensitive summary only; never store passwords, tokens, or ballot choices',
    `ip_address` VARCHAR(45) NULL DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_audit_admin_user` (`admin_user_id`),
    KEY `idx_audit_action` (`action`),
    KEY `idx_audit_entity` (`entity_type`, `entity_id`),
    KEY `idx_audit_created_at` (`created_at`),
    CONSTRAINT `fk_audit_admin_user`
        FOREIGN KEY (`admin_user_id`) REFERENCES `users` (`id`)
        ON DELETE SET NULL
        ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
