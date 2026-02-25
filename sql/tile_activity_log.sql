-- Honesty log: mark complete / unmark complete with timestamp (for Latest wallet activity)
-- Run once: mysql -u USER -p DATABASE < sql/tile_activity_log.sql

SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS `tile_activity_log` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED NOT NULL,
  `challenge_id` INT UNSIGNED NOT NULL,
  `tile_id` INT UNSIGNED NOT NULL,
  `usd_value` INT UNSIGNED NOT NULL,
  `action` ENUM('mark_complete','unmark_complete') NOT NULL,
  `created_at_utc` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `user_created` (`user_id`, `created_at_utc` DESC),
  CONSTRAINT `tile_activity_user_fk` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `tile_activity_challenge_fk` FOREIGN KEY (`challenge_id`) REFERENCES `challenges` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
