-- BookNoy MVP Schema
-- Run this on your MySQL database (e.g. via phpMyAdmin or mysql CLI)

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

CREATE TABLE IF NOT EXISTS `users` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `wallet_address` VARCHAR(64) NOT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `wallet_address` (`wallet_address`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `challenges` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED NOT NULL,
  `track` INT UNSIGNED NOT NULL COMMENT '25, 50, or 100 (learning track)',
  `usd_goal` INT UNSIGNED NOT NULL COMMENT '1500, 3000, or 5000',
  `savings_address` VARCHAR(64) NOT NULL,
  `realism_mode` TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'Finance Realism Mode: require verified on-chain transfer',
  `status` ENUM('active','completed') NOT NULL DEFAULT 'active',
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `user_id` (`user_id`),
  KEY `status` (`status`),
  CONSTRAINT `challenges_user_fk` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `tiles` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `challenge_id` INT UNSIGNED NOT NULL,
  `usd_value` INT UNSIGNED NOT NULL,
  `is_completed` TINYINT(1) NOT NULL DEFAULT 0,
  `completed_at_utc` DATETIME NULL,
  `tx_signature` VARCHAR(128) NULL,
  `sol_amount` DECIMAL(18,9) NULL,
  `sol_usd_price` DECIMAL(18,6) NULL,
  PRIMARY KEY (`id`),
  KEY `challenge_completed` (`challenge_id`, `is_completed`),
  CONSTRAINT `tiles_challenge_fk` FOREIGN KEY (`challenge_id`) REFERENCES `challenges` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `lessons` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `lesson_key` VARCHAR(64) NOT NULL,
  `title` VARCHAR(255) NOT NULL,
  `body` TEXT NOT NULL,
  `ordering` INT UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  KEY `ordering` (`ordering`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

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

CREATE TABLE IF NOT EXISTS `lesson_unlocks` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `challenge_id` INT UNSIGNED NOT NULL,
  `lesson_id` INT UNSIGNED NOT NULL,
  `unlocked_at_utc` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `challenge_lesson` (`challenge_id`, `lesson_id`),
  CONSTRAINT `unlocks_challenge_fk` FOREIGN KEY (`challenge_id`) REFERENCES `challenges` (`id`) ON DELETE CASCADE,
  CONSTRAINT `unlocks_lesson_fk` FOREIGN KEY (`lesson_id`) REFERENCES `lessons` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Seed default lessons (MVP: simple financial tips)
INSERT INTO `lessons` (`lesson_key`, `title`, `body`, `ordering`) VALUES
('lesson-1', 'Start Small', 'Saving even $1 daily builds the habit. Consistency beats amount.', 1),
('lesson-2', 'Track Everything', 'What gets measured gets managed. See your progress in SOL and USD.', 2),
('lesson-3', 'Automate When Ready', 'Once the habit sticks, consider automatic transfers to your savings.', 3),
('lesson-4', 'Emergency Fund First', 'Aim for 3–6 months of expenses in a separate, accessible account.', 4),
('lesson-5', 'Pay Yourself First', 'Set aside savings before spending. BookNoy helps you do it in small steps.', 5),
('lesson-6', 'Celebrate Milestones', 'Each tile completed is a win. Your BookNoy grows with you!', 6),
('lesson-7', 'Avoid Lifestyle Creep', 'As income grows, keep saving a percentage instead of spending more.', 7),
('lesson-8', 'Diversify Over Time', 'Beyond savings, learn about different assets. Never invest what you can\'t lose.', 8),
('lesson-9', 'Review Monthly', 'Check your progress once a month. Adjust goals if needed.', 9),
('lesson-10', 'You Did It!', 'Completing this challenge proves you can build a saving habit. Keep going!', 10);

-- Add more lessons if you have many tiles; we reuse by ordering % count
INSERT INTO `lessons` (`lesson_key`, `title`, `body`, `ordering`) VALUES
('lesson-11', 'Compound Mindset', 'Small amounts today grow over time. Think long-term.', 11),
('lesson-12', 'Needs vs Wants', 'Before buying, ask: Is this a need or a want?', 12),
('lesson-13', 'Budget Basics', 'Income minus savings equals what you can spend.', 13),
('lesson-14', 'No Shame', 'Starting late or small is better than not starting.', 14),
('lesson-15', 'Share the Habit', 'Tell a friend about saving. Accountability helps.', 15);

SET FOREIGN_KEY_CHECKS = 1;
