-- ============================================================
-- User presence (who is signed in / using the app right now)
-- Safe to run on an existing database. Fresh installs also get
-- this table from database.sql. The app also creates it on
-- first use (Presence::ensureTable()).
-- ============================================================

CREATE TABLE IF NOT EXISTS `wsit_user_presence` (
  `id` INT(11) NOT NULL AUTO_INCREMENT,
  `actor_type` VARCHAR(10) NOT NULL DEFAULT 'user',
  `actor_id` INT(11) NOT NULL,
  `status` VARCHAR(10) NOT NULL DEFAULT 'online',
  `current_page` VARCHAR(60) NOT NULL DEFAULT '',
  `client` VARCHAR(10) NOT NULL DEFAULT 'web',
  `user_agent` VARCHAR(255) DEFAULT NULL,
  `ip_address` VARCHAR(45) DEFAULT NULL,
  `login_at` DATETIME DEFAULT NULL,
  `last_seen_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_presence_actor` (`actor_type`, `actor_id`),
  KEY `idx_presence_seen` (`last_seen_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
