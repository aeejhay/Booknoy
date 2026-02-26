-- BookNoy: Clear all app data so you can test from onboarding again.
-- Keeps the schema and lessons. Run in phpMyAdmin (SQL tab) or: mysql -u USER -p DATABASE < sql/clear_data.sql

SET FOREIGN_KEY_CHECKS = 0;

TRUNCATE TABLE lesson_unlocks;
TRUNCATE TABLE tile_activity_log;
TRUNCATE TABLE tiles;
TRUNCATE TABLE challenges;
TRUNCATE TABLE users;

SET FOREIGN_KEY_CHECKS = 1;
