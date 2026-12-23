-- ============================================================
-- Android app push devices (Firebase Cloud Messaging tokens)
-- Safe to run on an existing database. Fresh installs also get
-- this table from database.sql.
-- ============================================================

CREATE TABLE IF NOT EXISTS `wsit_push_devices` (
  `id` INT(11) NOT NULL AUTO_INCREMENT,
  `tenant_id` INT(11) NOT NULL,
  `token` VARCHAR(512) NOT NULL,
  `platform` VARCHAR(20) NOT NULL DEFAULT 'android',
  `device_name` VARCHAR(120) DEFAULT NULL,
  `last_success_at` DATETIME DEFAULT NULL,
  `last_error` VARCHAR(255) DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_push_device_token` (`token`(191)),
  KEY `idx_push_device_tenant` (`tenant_id`),
  CONSTRAINT `fk_push_device_tenant` FOREIGN KEY (`tenant_id`) REFERENCES `wsit_tenants` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
