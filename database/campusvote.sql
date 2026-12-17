-- ============================================================================
-- CampusVote – Student Voting, Administration & Results
-- Complete MySQL Database Schema (Task 2: Database Architecture and Schema)
-- ============================================================================
-- Engine: InnoDB | Charset: utf8mb4 | Collation: utf8mb4_unicode_ci
--
-- Security & Privacy Notes:
--   1. Passwords are stored ONLY as PHP password_hash() digests in users.password_hash.
--   2. No hardcoded admin credentials or real student passwords are included here.
--      The initial admin account will be created via a secure PHP setup script
--      in a later phase.
--   3. Ballot secrecy is enforced by design: `votes` never stores `user_id`, and
--      `voter_eligibility` never stores `candidate_id` or `anonymous_ballot_reference`.
--   4. Vote submission must use a database transaction to atomically mark
--      participation in `voter_eligibility` and insert the anonymous ballot in `votes`.
-- ============================================================================

CREATE DATABASE IF NOT EXISTS `campusvote`
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE `campusvote`;

-- Ensure strict SQL mode for data integrity during import
SET NAMES utf8mb4;
SET time_zone = '+00:00';

-- ----------------------------------------------------------------------------
-- 1. departments
-- Stores academic departments used to organize students and elections.
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `departments` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `department_name` VARCHAR(120) NOT NULL,
    `department_code` VARCHAR(20) NOT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_departments_name` (`department_name`),
    UNIQUE KEY `uq_departments_code` (`department_code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 2. users
-- Stores registered students and election administrators.
-- Passwords must only be stored as hashes generated via PHP password_hash().
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `users` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `full_name` VARCHAR(120) NOT NULL,
    `usn` VARCHAR(30) NULL DEFAULT NULL COMMENT 'University Seat Number (unique for students; nullable for admins)',
    `email` VARCHAR(191) NOT NULL,
    `password_hash` VARCHAR(255) NOT NULL,
    `department_id` INT UNSIGNED NULL DEFAULT NULL,
    `role` ENUM('student', 'admin') NOT NULL DEFAULT 'student',
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_users_usn` (`usn`),
    UNIQUE KEY `uq_users_email` (`email`),
    KEY `idx_users_department_id` (`department_id`),
    KEY `idx_users_role_active` (`role`, `is_active`),
    CONSTRAINT `fk_users_department`
        FOREIGN KEY (`department_id`) REFERENCES `departments` (`id`)
        ON DELETE SET NULL
        ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 3. elections
-- Stores election definitions, voting windows, and lifecycle status.
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `elections` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `title` VARCHAR(150) NOT NULL,
    `description` TEXT NULL,
    `start_datetime` DATETIME NOT NULL,
    `end_datetime` DATETIME NOT NULL,
    `status` ENUM('draft', 'scheduled', 'active', 'completed', 'published') NOT NULL DEFAULT 'draft',
    `created_by` INT UNSIGNED NOT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_elections_status` (`status`),
    KEY `idx_elections_window` (`start_datetime`, `end_datetime`),
    KEY `idx_elections_created_by` (`created_by`),
    CONSTRAINT `chk_elections_dates`
        CHECK (`end_datetime` > `start_datetime`),
    CONSTRAINT `fk_elections_created_by`
        FOREIGN KEY (`created_by`) REFERENCES `users` (`id`)
        ON DELETE RESTRICT
        ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 4. candidates
-- Stores candidates contesting a specific election.
-- `user_id` is nullable to allow external or manually entered nominees.
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `candidates` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `election_id` INT UNSIGNED NOT NULL,
    `user_id` INT UNSIGNED NULL DEFAULT NULL,
    `candidate_name` VARCHAR(120) NOT NULL,
    `manifesto` TEXT NULL,
    `photo` VARCHAR(255) NULL DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_candidates_election_user` (`election_id`, `user_id`),
    UNIQUE KEY `uq_candidates_id_election` (`id`, `election_id`),
    KEY `idx_candidates_election_id` (`election_id`),
    KEY `idx_candidates_user_id` (`user_id`),
    CONSTRAINT `fk_candidates_election`
        FOREIGN KEY (`election_id`) REFERENCES `elections` (`id`)
        ON DELETE CASCADE
        ON UPDATE CASCADE,
    CONSTRAINT `fk_candidates_user`
        FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
        ON DELETE SET NULL
        ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 5. voter_eligibility
-- Tracks which students are eligible for an election and whether they have
-- participated, completely separate from their ballot selection in `votes`.
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `voter_eligibility` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `election_id` INT UNSIGNED NOT NULL,
    `user_id` INT UNSIGNED NOT NULL,
    `has_voted` TINYINT(1) NOT NULL DEFAULT 0,
    `voted_at` DATETIME NULL DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_eligibility_election_user` (`election_id`, `user_id`),
    KEY `idx_eligibility_user_id` (`user_id`),
    KEY `idx_eligibility_election_voted` (`election_id`, `has_voted`),
    CONSTRAINT `fk_eligibility_election`
        FOREIGN KEY (`election_id`) REFERENCES `elections` (`id`)
        ON DELETE CASCADE
        ON UPDATE CASCADE,
    CONSTRAINT `fk_eligibility_user`
        FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
        ON DELETE CASCADE
        ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 6. votes
-- Stores anonymous ballot selections.
-- Intentionally omits `user_id` so voter identity cannot be linked to a vote.
-- `anonymous_ballot_reference` is a random unique receipt/reference per election.
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `votes` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `election_id` INT UNSIGNED NOT NULL,
    `candidate_id` INT UNSIGNED NOT NULL,
    `anonymous_ballot_reference` CHAR(64) NOT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_votes_election_ballot_ref` (`election_id`, `anonymous_ballot_reference`),
    KEY `idx_votes_election_candidate` (`election_id`, `candidate_id`),
    KEY `idx_votes_candidate_id` (`candidate_id`),
    CONSTRAINT `fk_votes_election`
        FOREIGN KEY (`election_id`) REFERENCES `elections` (`id`)
        ON DELETE CASCADE
        ON UPDATE CASCADE,
    CONSTRAINT `fk_votes_candidate_election`
        FOREIGN KEY (`candidate_id`, `election_id`) REFERENCES `candidates` (`id`, `election_id`)
        ON DELETE CASCADE
        ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
