-- ============================================================
-- Rent Management System — full schema for a FRESH install
-- ------------------------------------------------------------
-- Import this in phpMyAdmin (select the database first), or let
-- install.php do it for you.
--
-- Table prefix: every table below is created with the `wsit_`
-- prefix. That prefix is applied automatically at runtime from
-- DB_PREFIX in config/config.php, so the PHP code always writes
-- plain names (users, invoices, ...). If you change DB_PREFIX you
-- must rename the physical tables here to match (or set
-- DB_PREFIX = '' and strip the prefixes from this file).
--
-- NOTE ON CREATE DATABASE: it is intentionally commented out.
-- On shared hosting the database name is prefixed with your
-- account name (e.g. myuser_rmsdb), so an active
-- `CREATE DATABASE oop_rms` would fail or, worse, silently
-- `USE` the wrong database. Create the database in your host's
-- MySQL panel, then import this file into it.
--
-- No demo data is inserted. Only the settings rows the app
-- reads on first boot are seeded; create your admin user with
-- install.php (step 2) right after importing.
-- ============================================================

-- CREATE DATABASE IF NOT EXISTS `oop_rms` DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
-- USE `oop_rms`;

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- ------------------------------------------------------------
-- Users (admins / landlords)
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `wsit_users` (
  `id` INT(11) NOT NULL AUTO_INCREMENT,
  `username` VARCHAR(100) NOT NULL,
  `email` VARCHAR(150) NOT NULL,
  `password` VARCHAR(255) NOT NULL,
  `full_name` VARCHAR(150) NOT NULL,
  `role` ENUM('admin','landlord') NOT NULL DEFAULT 'admin',
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `username` (`username`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- User presence (who is signed in / using the app right now)
-- actor_type: 'user' = staff account (users), 'tenant' = portal tenant
-- ------------------------------------------------------------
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

-- ------------------------------------------------------------
-- Buildings
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `wsit_buildings` (
  `id` INT(11) NOT NULL AUTO_INCREMENT,
  `name` VARCHAR(150) NOT NULL,
  `holding_no` VARCHAR(50) DEFAULT NULL COMMENT 'City corporation / pourashava holding number',
  `address` VARCHAR(255) DEFAULT NULL,
  `total_flats` INT(11) NOT NULL DEFAULT 0,
  `description` TEXT DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- Flats (units)
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `wsit_flats` (
  `id` INT(11) NOT NULL AUTO_INCREMENT,
  `building_id` INT(11) NOT NULL,
  `unit_type` ENUM('flat','shop','commercial_floor') NOT NULL DEFAULT 'flat',
  `flat_no` VARCHAR(50) NOT NULL,
  `shop_name` VARCHAR(150) DEFAULT NULL COMMENT 'Business or commercial space name, shown on rent documents',
  `floor` VARCHAR(50) DEFAULT NULL,
  `bedrooms` INT(11) NOT NULL DEFAULT 1,
  `bathrooms` INT(11) NOT NULL DEFAULT 1,
  `size_sqft` DECIMAL(10,2) DEFAULT NULL,
  `rent_amount` DECIMAL(10,2) NOT NULL DEFAULT 0,
  `advance_amount` DECIMAL(10,2) NOT NULL DEFAULT 0,
  `status` ENUM('available','occupied','maintenance') NOT NULL DEFAULT 'available',
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `building_id` (`building_id`),
  CONSTRAINT `fk_flats_building` FOREIGN KEY (`building_id`) REFERENCES `wsit_buildings` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- Tenants
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `wsit_tenants` (
  `id` INT(11) NOT NULL AUTO_INCREMENT,
  `name` VARCHAR(150) NOT NULL,
  `email` VARCHAR(150) DEFAULT NULL,
  `phone` VARCHAR(50) NOT NULL,
  `nid` VARCHAR(100) DEFAULT NULL,
  `address` VARCHAR(255) DEFAULT NULL,
  `photo` VARCHAR(255) DEFAULT NULL,
  `deed_file` VARCHAR(255) DEFAULT NULL,
  `nid_file` VARCHAR(255) DEFAULT NULL,
  `status` ENUM('active','inactive') NOT NULL DEFAULT 'active',
  `created_by` INT(11) DEFAULT NULL COMMENT 'User that entered the tenant (landlords only see their own)',
  `portal_username` VARCHAR(100) DEFAULT NULL,
  `portal_password` VARCHAR(255) DEFAULT NULL,
  `portal_enabled` TINYINT(1) NOT NULL DEFAULT 1,
  `portal_last_login` DATETIME DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_portal_username` (`portal_username`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- Leases (rent agreements)
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `wsit_leases` (
  `id` INT(11) NOT NULL AUTO_INCREMENT,
  `tenant_id` INT(11) NOT NULL,
  `flat_id` INT(11) NOT NULL,
  `start_date` DATE NOT NULL,
  `end_date` DATE DEFAULT NULL,
  `rent_amount` DECIMAL(10,2) NOT NULL DEFAULT 0,
  `advance_amount` DECIMAL(10,2) NOT NULL DEFAULT 0,
  `utility_fee` DECIMAL(10,2) NOT NULL DEFAULT 0,
  `status` ENUM('active','expired','terminated') NOT NULL DEFAULT 'active',
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `tenant_id` (`tenant_id`),
  KEY `flat_id` (`flat_id`),
  CONSTRAINT `fk_leases_tenant` FOREIGN KEY (`tenant_id`) REFERENCES `wsit_tenants` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_leases_flat` FOREIGN KEY (`flat_id`) REFERENCES `wsit_flats` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- Payments (rent collections)
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `wsit_payments` (
  `id` INT(11) NOT NULL AUTO_INCREMENT,
  `lease_id` INT(11) NOT NULL,
  `tenant_id` INT(11) NOT NULL,
  `flat_id` INT(11) NOT NULL,
  `month` TINYINT(4) NOT NULL,
  `year` INT(11) NOT NULL,
  `amount` DECIMAL(10,2) NOT NULL DEFAULT 0,
  `utility_fee` DECIMAL(10,2) NOT NULL DEFAULT 0,
  `parking_amount` DECIMAL(10,2) NOT NULL DEFAULT 0,
  `gas_amount` DECIMAL(10,2) NOT NULL DEFAULT 0,
  `water_fee` DECIMAL(10,2) NOT NULL DEFAULT 0,
  `waste_fee` DECIMAL(10,2) NOT NULL DEFAULT 0,
  `arrears` DECIMAL(12,2) NOT NULL DEFAULT 0,
  `total_amount` DECIMAL(10,2) NOT NULL DEFAULT 0,
  `payment_method` ENUM('cash','bank','bKash','nogod','rocket','other') NOT NULL DEFAULT 'cash',
  `receipt_type` ENUM('rent','parking','gas','water','waste') NOT NULL DEFAULT 'rent',
  `received_by` INT(11) DEFAULT NULL,
  `payment_date` DATE NOT NULL,
  `note` VARCHAR(255) DEFAULT NULL,
  `note_color` VARCHAR(20) DEFAULT NULL COMMENT 'Hex colour for the note block on the receipt',
  `note_font` VARCHAR(60) DEFAULT NULL COMMENT 'Key from NOTE_FONT_CHOICES in config',
  `signature` VARCHAR(255) DEFAULT NULL,
  `service_charge_file` VARCHAR(255) DEFAULT NULL COMMENT 'Service charge receipt scan - flat rent payments only',
  `service_charge_month` VARCHAR(20) DEFAULT NULL COMMENT 'Comma separated month list the scan covers, e.g. "7,8"',
  `service_charge_year` SMALLINT UNSIGNED DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `lease_id` (`lease_id`),
  KEY `tenant_id` (`tenant_id`),
  KEY `flat_id` (`flat_id`),
  CONSTRAINT `fk_payments_lease` FOREIGN KEY (`lease_id`) REFERENCES `wsit_leases` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_payments_tenant` FOREIGN KEY (`tenant_id`) REFERENCES `wsit_tenants` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_payments_flat` FOREIGN KEY (`flat_id`) REFERENCES `wsit_flats` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- Invoices (monthly due / demand notes)
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `wsit_invoices` (
  `id` INT(11) NOT NULL AUTO_INCREMENT,
  `lease_id` INT(11) NOT NULL,
  `tenant_id` INT(11) NOT NULL,
  `flat_id` INT(11) NOT NULL,
  `month` TINYINT(4) NOT NULL,
  `year` INT(11) NOT NULL,
  `rent_amount` DECIMAL(10,2) NOT NULL DEFAULT 0,
  `utility_fee` DECIMAL(10,2) NOT NULL DEFAULT 0,
  `parking_amount` DECIMAL(10,2) NOT NULL DEFAULT 0,
  `gas_amount` DECIMAL(10,2) NOT NULL DEFAULT 0,
  `water_fee` DECIMAL(10,2) NOT NULL DEFAULT 0,
  `waste_fee` DECIMAL(10,2) NOT NULL DEFAULT 0,
  `arrears` DECIMAL(10,2) NOT NULL DEFAULT 0,
  `arrears_months` INT(11) NOT NULL DEFAULT 0,
  `total_due` DECIMAL(10,2) NOT NULL DEFAULT 0,
  `paid_amount` DECIMAL(10,2) NOT NULL DEFAULT 0,
  `payment_status` ENUM('unpaid','partial','paid') NOT NULL DEFAULT 'unpaid',
  `payment_status_override` ENUM('paid','partial','unpaid') DEFAULT NULL,
  `service_charge_status` ENUM('due','paid') DEFAULT NULL COMMENT 'Manual service charge label; NULL follows payment_status',
  `service_charge_month` VARCHAR(20) DEFAULT NULL COMMENT 'Comma separated months the manual service charge label covers; NULL uses the invoice month',
  `service_charge_year` SMALLINT UNSIGNED DEFAULT NULL COMMENT 'Year the manual service charge label covers; NULL uses the invoice year',
  `paid_at` DATETIME DEFAULT NULL,
  `due_date` DATE DEFAULT NULL,
  `note` VARCHAR(255) DEFAULT NULL,
  `is_manual` TINYINT(1) NOT NULL DEFAULT 0,
  `status` ENUM('draft','sent') NOT NULL DEFAULT 'draft',
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_lease_month` (`lease_id`,`month`,`year`),
  KEY `tenant_id` (`tenant_id`),
  KEY `flat_id` (`flat_id`),
  CONSTRAINT `fk_invoices_lease` FOREIGN KEY (`lease_id`) REFERENCES `wsit_leases` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_invoices_tenant` FOREIGN KEY (`tenant_id`) REFERENCES `wsit_tenants` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_invoices_flat` FOREIGN KEY (`flat_id`) REFERENCES `wsit_flats` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- Lease-end advance settlements and invoice allocations
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `wsit_lease_settlements` (
  `id` INT(11) NOT NULL AUTO_INCREMENT,
  `lease_id` INT(11) NOT NULL,
  `tenant_id` INT(11) NOT NULL,
  `flat_id` INT(11) NOT NULL,
  `end_date` DATE NOT NULL,
  `monthly_rent` DECIMAL(10,2) NOT NULL DEFAULT 0,
  `prorated_rent` DECIMAL(10,2) NOT NULL DEFAULT 0,
  `days_occupied` TINYINT UNSIGNED NOT NULL DEFAULT 0,
  `days_in_month` TINYINT UNSIGNED NOT NULL DEFAULT 0,
  `eligible_due` DECIMAL(12,2) NOT NULL DEFAULT 0,
  `payment_credit` DECIMAL(12,2) NOT NULL DEFAULT 0,
  `advance_amount` DECIMAL(12,2) NOT NULL DEFAULT 0,
  `advance_applied` DECIMAL(12,2) NOT NULL DEFAULT 0,
  `refund_amount` DECIMAL(12,2) NOT NULL DEFAULT 0,
  `balance_due` DECIMAL(12,2) NOT NULL DEFAULT 0,
  `settled_by` INT(11) DEFAULT NULL,
  `settled_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_lease_settlement_lease` (`lease_id`),
  KEY `tenant_id` (`tenant_id`),
  KEY `flat_id` (`flat_id`),
  CONSTRAINT `fk_lease_settlements_lease` FOREIGN KEY (`lease_id`) REFERENCES `wsit_leases` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_lease_settlements_tenant` FOREIGN KEY (`tenant_id`) REFERENCES `wsit_tenants` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_lease_settlements_flat` FOREIGN KEY (`flat_id`) REFERENCES `wsit_flats` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `wsit_lease_settlement_allocations` (
  `id` INT(11) NOT NULL AUTO_INCREMENT,
  `settlement_id` INT(11) NOT NULL,
  `invoice_id` INT(11) NOT NULL,
  `lease_id` INT(11) NOT NULL,
  `month` TINYINT(4) NOT NULL,
  `year` INT(11) NOT NULL,
  `source` ENUM('payment_credit','advance') NOT NULL,
  `amount` DECIMAL(12,2) NOT NULL DEFAULT 0,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_settlement_invoice_source` (`settlement_id`,`invoice_id`,`source`),
  KEY `invoice_id` (`invoice_id`),
  KEY `lease_month` (`lease_id`,`year`,`month`),
  CONSTRAINT `fk_settlement_allocations_settlement` FOREIGN KEY (`settlement_id`) REFERENCES `wsit_lease_settlements` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_settlement_allocations_invoice` FOREIGN KEY (`invoice_id`) REFERENCES `wsit_invoices` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_settlement_allocations_lease` FOREIGN KEY (`lease_id`) REFERENCES `wsit_leases` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- Invoice delivery log (email / whatsapp / sms)
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `wsit_invoice_sends` (
  `id` INT(11) NOT NULL AUTO_INCREMENT,
  `invoice_id` INT(11) NOT NULL,
  `channel` ENUM('email','whatsapp','sms') NOT NULL,
  `recipient` VARCHAR(191) DEFAULT NULL,
  `status` ENUM('sent','failed') NOT NULL DEFAULT 'sent',
  `error` VARCHAR(255) DEFAULT NULL,
  `sent_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `invoice_id` (`invoice_id`),
  CONSTRAINT `fk_inv_sends_invoice` FOREIGN KEY (`invoice_id`) REFERENCES `wsit_invoices` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- Browser push subscriptions (due-date reminders)
-- One tenant can enable notifications on several devices.
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `wsit_push_subscriptions` (
  `id` INT(11) NOT NULL AUTO_INCREMENT,
  `tenant_id` INT(11) NOT NULL,
  `endpoint` VARCHAR(500) NOT NULL,
  `p256dh` VARCHAR(191) NOT NULL,
  `auth` VARCHAR(64) NOT NULL,
  `user_agent` VARCHAR(255) DEFAULT NULL,
  `last_success_at` DATETIME DEFAULT NULL,
  `last_error` VARCHAR(255) DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_push_endpoint` (`endpoint`(190)),
  KEY `tenant_id` (`tenant_id`),
  CONSTRAINT `fk_push_sub_tenant` FOREIGN KEY (`tenant_id`) REFERENCES `wsit_tenants` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- Reminder log (due-date reminders sent per invoice/stage/channel)
-- The unique key is what makes the daily cron idempotent.
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `wsit_invoice_reminders` (
  `id` INT(11) NOT NULL AUTO_INCREMENT,
  `invoice_id` INT(11) NOT NULL,
  `stage` VARCHAR(16) NOT NULL COMMENT 'before | due | overdue_1 | overdue_2 ...',
  `channel` VARCHAR(16) NOT NULL COMMENT 'push | whatsapp | email | sms',
  `recipient` VARCHAR(191) DEFAULT NULL,
  `status` ENUM('sent','failed') NOT NULL DEFAULT 'sent',
  `error` VARCHAR(255) DEFAULT NULL,
  `sent_on` DATE NOT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_reminder_stage` (`invoice_id`,`stage`,`channel`),
  KEY `sent_on` (`sent_on`),
  CONSTRAINT `fk_reminder_invoice` FOREIGN KEY (`invoice_id`) REFERENCES `wsit_invoices` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- Expenses
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `wsit_expenses` (
  `id` INT(11) NOT NULL AUTO_INCREMENT,
  `category` VARCHAR(150) NOT NULL,
  `description` VARCHAR(255) DEFAULT NULL,
  `amount` DECIMAL(10,2) NOT NULL DEFAULT 0,
  `expense_date` DATE NOT NULL,
  `created_by` INT(11) DEFAULT NULL COMMENT 'User that entered the expense (landlords only see their own)',
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- Settings (site config + language)
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `wsit_settings` (
  `id` INT(11) NOT NULL AUTO_INCREMENT,
  `setting_key` VARCHAR(50) NOT NULL,
  `setting_value` TEXT DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `setting_key` (`setting_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- Translation cache (MyMemory bn<->en lookups for names)
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `wsit_translation_cache` (
  `id` INT(11) NOT NULL AUTO_INCREMENT,
  `src` VARCHAR(255) NOT NULL,
  `lang_from` VARCHAR(5) NOT NULL,
  `lang_to` VARCHAR(5) NOT NULL,
  `result` TEXT NULL,
  `hits` INT(11) NOT NULL DEFAULT 0,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_src` (`src`,`lang_from`,`lang_to`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- Default settings
-- (An admin user is NOT seeded on purpose - create it with
--  install.php so you choose your own password.)
-- ------------------------------------------------------------
INSERT INTO `wsit_settings` (`setting_key`, `setting_value`) VALUES
('site_name', 'Rent Management System'),
('language', 'bn'),
('currency', '৳'),
('reminder_enabled', '0'),
('reminder_days_before', '3'),
('reminder_repeat_days', '7'),
('reminder_max', '3'),
('reminder_channels', 'push,whatsapp,email')
ON DUPLICATE KEY UPDATE `setting_key` = `setting_key`;

SET FOREIGN_KEY_CHECKS = 1;
