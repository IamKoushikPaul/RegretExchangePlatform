-- =====================================================================
-- Regret Exchange Platform - Full Database Schema
-- Import this file in phpMyAdmin (or mysql CLI) on a fresh database.
-- Requires MySQL 5.7+ / MariaDB 10.3+ and utf8mb4.
-- =====================================================================

CREATE DATABASE IF NOT EXISTS `regret_exchange`
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE `regret_exchange`;

-- ---------- Users ----------
CREATE TABLE IF NOT EXISTS `users` (
    `user_id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `name` VARCHAR(100) NOT NULL,
    `email` VARCHAR(150) NOT NULL,
    `password` VARCHAR(255) NOT NULL,
    `bio` VARCHAR(1000) NULL DEFAULT NULL,
    `profile_picture` VARCHAR(255) NULL DEFAULT NULL,
    `role` ENUM('user', 'admin') NOT NULL DEFAULT 'user',
    `status` ENUM('active', 'blocked') NOT NULL DEFAULT 'active',
    `email_verified` TINYINT(1) NOT NULL DEFAULT 0,
    `email_verify_token_hash` CHAR(64) NULL DEFAULT NULL,
    `email_verify_expires` DATETIME NULL DEFAULT NULL,
    `failed_logins` INT UNSIGNED NOT NULL DEFAULT 0,
    `locked_until` DATETIME NULL DEFAULT NULL,
    `reset_token_hash` CHAR(64) NULL DEFAULT NULL,
    `reset_expires` DATETIME NULL DEFAULT NULL,
    `reset_attempts` INT UNSIGNED NOT NULL DEFAULT 0,
    `password_changed_at` DATETIME NULL DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`user_id`),
    UNIQUE KEY `uq_users_email` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------- Categories ----------
CREATE TABLE IF NOT EXISTS `categories` (
    `category_id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `category_name` VARCHAR(100) NOT NULL,
    `description` VARCHAR(255) NULL DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`category_id`),
    UNIQUE KEY `uq_categories_name` (`category_name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------- Regret Stories ----------
CREATE TABLE IF NOT EXISTS `regrets` (
    `regret_id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `user_id` INT UNSIGNED NOT NULL,
    `category_id` INT UNSIGNED NOT NULL,
    `title` VARCHAR(200) NOT NULL,
    `what_happened` TEXT NOT NULL,
    `my_regret` TEXT NOT NULL,
    `lesson` TEXT NOT NULL,
    `advice` TEXT NOT NULL,
    `status` ENUM('published', 'hidden') NOT NULL DEFAULT 'published',
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`regret_id`),
    KEY `idx_regrets_user` (`user_id`),
    KEY `idx_regrets_category` (`category_id`),
    KEY `idx_regrets_status_created` (`status`, `created_at`),
    CONSTRAINT `fk_regrets_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`) ON DELETE CASCADE,
    CONSTRAINT `fk_regrets_category` FOREIGN KEY (`category_id`) REFERENCES `categories` (`category_id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------- Story Comments ----------
CREATE TABLE IF NOT EXISTS `comments` (
    `comment_id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `regret_id` INT UNSIGNED NOT NULL,
    `user_id` INT UNSIGNED NOT NULL,
    `comment_text` TEXT NOT NULL,
    `status` ENUM('visible', 'hidden') NOT NULL DEFAULT 'visible',
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`comment_id`),
    KEY `idx_comments_regret` (`regret_id`),
    KEY `idx_comments_user` (`user_id`),
    KEY `idx_comments_status` (`status`),
    CONSTRAINT `fk_comments_regret` FOREIGN KEY (`regret_id`) REFERENCES `regrets` (`regret_id`) ON DELETE CASCADE,
    CONSTRAINT `fk_comments_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------- Story Helpful Votes (Supports) ----------
CREATE TABLE IF NOT EXISTS `supports` (
    `support_id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `regret_id` INT UNSIGNED NOT NULL,
    `user_id` INT UNSIGNED NOT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`support_id`),
    UNIQUE KEY `uq_supports_regret_user` (`regret_id`, `user_id`),
    KEY `idx_supports_user` (`user_id`),
    CONSTRAINT `fk_supports_regret` FOREIGN KEY (`regret_id`) REFERENCES `regrets` (`regret_id`) ON DELETE CASCADE,
    CONSTRAINT `fk_supports_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------- Reports ----------
CREATE TABLE IF NOT EXISTS `reports` (
    `report_id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `regret_id` INT UNSIGNED NOT NULL,
    `user_id` INT UNSIGNED NOT NULL,
    `reason` TEXT NOT NULL,
    `status` ENUM('pending', 'reviewed', 'resolved', 'dismissed') NOT NULL DEFAULT 'pending',
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`report_id`),
    KEY `idx_reports_regret` (`regret_id`),
    KEY `idx_reports_user` (`user_id`),
    KEY `idx_reports_status` (`status`),
    CONSTRAINT `fk_reports_regret` FOREIGN KEY (`regret_id`) REFERENCES `regrets` (`regret_id`) ON DELETE CASCADE,
    CONSTRAINT `fk_reports_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------- Notifications ----------
CREATE TABLE IF NOT EXISTS `notifications` (
    `notification_id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `user_id` INT UNSIGNED NOT NULL,
    `message` VARCHAR(255) NOT NULL,
    `link` VARCHAR(255) NULL DEFAULT NULL,
    `is_read` TINYINT(1) NOT NULL DEFAULT 0,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`notification_id`),
    KEY `idx_notifications_user_read` (`user_id`, `is_read`, `created_at`),
    KEY `idx_notifications_link` (`link`),
    CONSTRAINT `fk_notifications_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------- Feed Posts ----------
CREATE TABLE IF NOT EXISTS `feed_posts` (
    `post_id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `user_id` INT UNSIGNED NOT NULL,
    `caption` TEXT NULL,
    `image` VARCHAR(255) NULL DEFAULT NULL,
    `overlay_text` VARCHAR(140) NOT NULL DEFAULT '',
    `overlay_pos` ENUM('top', 'center', 'bottom') NOT NULL DEFAULT 'center',
    `overlay_style` ENUM('shadow', 'bold', 'card', 'sun') NOT NULL DEFAULT 'shadow',
    `mood` VARCHAR(20) NOT NULL DEFAULT '',
    `bg` VARCHAR(20) NOT NULL DEFAULT '',
    `status` ENUM('visible', 'hidden') NOT NULL DEFAULT 'visible',
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`post_id`),
    KEY `idx_feed_posts_user` (`user_id`),
    KEY `idx_feed_posts_status_created` (`status`, `created_at`),
    CONSTRAINT `fk_feed_posts_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------- Feed Likes ----------
CREATE TABLE IF NOT EXISTS `feed_likes` (
    `like_id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `post_id` INT UNSIGNED NOT NULL,
    `user_id` INT UNSIGNED NOT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`like_id`),
    UNIQUE KEY `uq_feed_likes_post_user` (`post_id`, `user_id`),
    KEY `idx_feed_likes_user` (`user_id`),
    CONSTRAINT `fk_feed_likes_post` FOREIGN KEY (`post_id`) REFERENCES `feed_posts` (`post_id`) ON DELETE CASCADE,
    CONSTRAINT `fk_feed_likes_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------- Feed Comments ----------
CREATE TABLE IF NOT EXISTS `feed_comments` (
    `comment_id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `post_id` INT UNSIGNED NOT NULL,
    `user_id` INT UNSIGNED NOT NULL,
    `comment_text` TEXT NOT NULL,
    `status` ENUM('visible', 'hidden') NOT NULL DEFAULT 'visible',
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`comment_id`),
    KEY `idx_feed_comments_post` (`post_id`),
    KEY `idx_feed_comments_user` (`user_id`),
    CONSTRAINT `fk_feed_comments_post` FOREIGN KEY (`post_id`) REFERENCES `feed_posts` (`post_id`) ON DELETE CASCADE,
    CONSTRAINT `fk_feed_comments_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------- Feed Saves ----------
CREATE TABLE IF NOT EXISTS `feed_saves` (
    `save_id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `post_id` INT UNSIGNED NOT NULL,
    `user_id` INT UNSIGNED NOT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`save_id`),
    UNIQUE KEY `uq_feed_saves_post_user` (`post_id`, `user_id`),
    KEY `idx_feed_saves_user` (`user_id`),
    CONSTRAINT `fk_feed_saves_post` FOREIGN KEY (`post_id`) REFERENCES `feed_posts` (`post_id`) ON DELETE CASCADE,
    CONSTRAINT `fk_feed_saves_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------- Admin Audit Logs ----------
CREATE TABLE IF NOT EXISTS `admin_logs` (
    `log_id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `admin_id` INT UNSIGNED NULL,
    `action` VARCHAR(80) NOT NULL,
    `target_type` VARCHAR(40) NOT NULL DEFAULT '',
    `target_id` INT UNSIGNED NULL DEFAULT NULL,
    `details` VARCHAR(255) NOT NULL DEFAULT '',
    `ip_address` VARCHAR(45) NOT NULL DEFAULT '',
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`log_id`),
    KEY `idx_admin_logs_admin` (`admin_id`),
    KEY `idx_admin_logs_created` (`created_at`),
    CONSTRAINT `fk_admin_logs_admin` FOREIGN KEY (`admin_id`) REFERENCES `users` (`user_id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------- Default Categories (safe to re-run) ----------
INSERT IGNORE INTO `categories` (`category_name`, `description`) VALUES
    ('Education', 'Lessons about studying, exams, skills, and learning.'),
    ('Career', 'Job choices, workplace experiences, and professional growth.'),
    ('Relationships', 'Friendships, family, love, and communication.'),
    ('Finance', 'Saving, spending, investing, and money mistakes.'),
    ('Health', 'Physical, mental, and lifestyle habits.'),
    ('Time Management', 'Procrastination, priorities, and making time count.');

-- =====================================================================
-- Upgrade helper for EXISTING databases (run only the lines you need):
--
-- ALTER TABLE `users` ADD COLUMN `email_verified` TINYINT(1) NOT NULL DEFAULT 0 AFTER `status`;
-- ALTER TABLE `users` ADD COLUMN `email_verify_token_hash` CHAR(64) NULL DEFAULT NULL AFTER `email_verified`;
-- ALTER TABLE `users` ADD COLUMN `email_verify_expires` DATETIME NULL DEFAULT NULL AFTER `email_verify_token_hash`;
-- ALTER TABLE `users` ADD COLUMN `password_changed_at` DATETIME NULL DEFAULT NULL AFTER `reset_attempts`;
-- ALTER TABLE `notifications` ADD COLUMN `link` VARCHAR(255) NULL DEFAULT NULL AFTER `message`;
-- ALTER TABLE `feed_posts` ADD COLUMN `mood` VARCHAR(20) NOT NULL DEFAULT '' AFTER `overlay_style`;
-- ALTER TABLE `feed_posts` ADD COLUMN `bg` VARCHAR(20) NOT NULL DEFAULT '' AFTER `mood`;
-- =====================================================================
