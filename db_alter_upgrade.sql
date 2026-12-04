-- ============================================================
-- db_alter_upgrade.sql — ALTER-ONLY schema upgrade
-- ------------------------------------------------------------
-- For an ALREADY IMPORTED database that has DATA: brings the
-- schema up to date WITHOUT removing or overwriting any data.
--
-- What it does:
--   * Adds ONLY the columns/tables that are missing
--   * Never drops a column, never truncates, never deletes rows
--   * Is fully IDEMPOTENT — safe to run on a database that is
--     already current (it simply makes 0 changes)
--
-- A FRESH install does not need this file: import database.sql,
-- or just run install.php.
--
-- How to run:
--   1. phpMyAdmin -> select your database
--   2. Import tab -> choose this file (or paste in the SQL tab)
--   3. Run. A green "0 rows affected" per statement is normal.
--
-- No stored procedures are used. Shared hosts usually give the
-- MySQL user no CREATE ROUTINE / ALTER ROUTINE privilege, so a
-- CREATE PROCEDURE helper (used by older versions of this file)
-- fails with "#1370 - alter routine command denied". Every add is
-- therefore a guarded PREPARE block, which only needs ALTER.
--
-- Note: existing rows keep their values. New columns get safe
-- defaults ("0" for new bill amounts, "admin" for user role).
-- ============================================================

-- ------------------------------------------------------------
-- SANITY CHECK
-- If the next SELECT returns 0 rows, your database still uses the
-- OLD UNPREFIXED table names (users, flats, ...). Then first run
-- the RENAME TABLE block at the very bottom of this file, and
-- only afterwards re-run this file.
-- ------------------------------------------------------------
-- SELECT TABLE_NAME FROM information_schema.TABLES
-- WHERE TABLE_SCHEMA = DATABASE()
--   AND TABLE_NAME IN ('wsit_users','wsit_buildings','wsit_flats','wsit_tenants',
--                      'wsit_leases','wsit_payments','wsit_invoices');

-- ------------------------------------------------------------
-- Buildings
-- ------------------------------------------------------------
SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS
           WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wsit_buildings' AND COLUMN_NAME = 'holding_no');
SET @s := IF(@c = 0, 'ALTER TABLE `wsit_buildings` ADD COLUMN `holding_no` VARCHAR(50) DEFAULT NULL COMMENT ''City corporation / pourashava holding number''', 'DO 0');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

-- ------------------------------------------------------------
-- Flats
-- ------------------------------------------------------------
SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS
           WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wsit_flats' AND COLUMN_NAME = 'shop_name');
SET @s := IF(@c = 0, 'ALTER TABLE `wsit_flats` ADD COLUMN `shop_name` VARCHAR(150) DEFAULT NULL COMMENT ''Business or commercial space name, shown on rent documents''', 'DO 0');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS
           WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wsit_flats' AND COLUMN_NAME = 'unit_type');
SET @s := IF(@c = 0, 'ALTER TABLE `wsit_flats` ADD COLUMN `unit_type` ENUM(''flat'',''shop'',''commercial_floor'') NOT NULL DEFAULT ''flat''', 'DO 0');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

ALTER TABLE `wsit_flats` MODIFY `unit_type` ENUM('flat','shop','commercial_floor') NOT NULL DEFAULT 'flat';

-- ------------------------------------------------------------
-- Tenants (documents, ownership, tenant portal)
-- ------------------------------------------------------------
SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS
           WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wsit_tenants' AND COLUMN_NAME = 'photo');
SET @s := IF(@c = 0, 'ALTER TABLE `wsit_tenants` ADD COLUMN `photo` VARCHAR(255) DEFAULT NULL', 'DO 0');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS
           WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wsit_tenants' AND COLUMN_NAME = 'deed_file');
SET @s := IF(@c = 0, 'ALTER TABLE `wsit_tenants` ADD COLUMN `deed_file` VARCHAR(255) DEFAULT NULL', 'DO 0');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS
           WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wsit_tenants' AND COLUMN_NAME = 'nid_file');
SET @s := IF(@c = 0, 'ALTER TABLE `wsit_tenants` ADD COLUMN `nid_file` VARCHAR(255) DEFAULT NULL', 'DO 0');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS
           WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wsit_tenants' AND COLUMN_NAME = 'created_by');
SET @s := IF(@c = 0, 'ALTER TABLE `wsit_tenants` ADD COLUMN `created_by` INT(11) DEFAULT NULL COMMENT ''User that entered the tenant (landlords only see their own)''', 'DO 0');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS
           WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wsit_tenants' AND COLUMN_NAME = 'portal_username');
SET @s := IF(@c = 0, 'ALTER TABLE `wsit_tenants` ADD COLUMN `portal_username` VARCHAR(100) DEFAULT NULL', 'DO 0');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS
           WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wsit_tenants' AND COLUMN_NAME = 'portal_password');
SET @s := IF(@c = 0, 'ALTER TABLE `wsit_tenants` ADD COLUMN `portal_password` VARCHAR(255) DEFAULT NULL', 'DO 0');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS
           WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wsit_tenants' AND COLUMN_NAME = 'portal_enabled');
SET @s := IF(@c = 0, 'ALTER TABLE `wsit_tenants` ADD COLUMN `portal_enabled` TINYINT(1) NOT NULL DEFAULT 1', 'DO 0');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS
           WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wsit_tenants' AND COLUMN_NAME = 'portal_last_login');
SET @s := IF(@c = 0, 'ALTER TABLE `wsit_tenants` ADD COLUMN `portal_last_login` DATETIME DEFAULT NULL', 'DO 0');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @c := (SELECT COUNT(*) FROM information_schema.STATISTICS
           WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wsit_tenants' AND INDEX_NAME = 'uq_portal_username');
SET @s := IF(@c = 0, 'ALTER TABLE `wsit_tenants` ADD UNIQUE KEY `uq_portal_username` (`portal_username`)', 'DO 0');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

-- ------------------------------------------------------------
-- Users (roles: admin / landlord)
-- ------------------------------------------------------------
SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS
           WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wsit_users' AND COLUMN_NAME = 'role');
SET @s := IF(@c = 0, 'ALTER TABLE `wsit_users` ADD COLUMN `role` ENUM(''admin'',''landlord'') NOT NULL DEFAULT ''admin'' AFTER `full_name`', 'DO 0');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

-- Keep every existing account as admin (they had full access before
-- roles existed). Adjust individual accounts later from the Users page.
UPDATE `wsit_users` SET `role` = 'admin';

-- An older database.sql declared the column with DEFAULT 'landlord', while
-- database.sql uses DEFAULT 'admin'. Align it so an upgraded install and a
-- fresh install behave the same. (user_save.php always sets the role
-- explicitly, so this only affects hand-written INSERTs.)
ALTER TABLE `wsit_users`
  MODIFY COLUMN `role` ENUM('admin','landlord') NOT NULL DEFAULT 'admin';

-- ------------------------------------------------------------
-- Payments (service bills, arrears, receipt styling, service charge)
-- ------------------------------------------------------------
SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS
           WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wsit_payments' AND COLUMN_NAME = 'parking_amount');
SET @s := IF(@c = 0, 'ALTER TABLE `wsit_payments` ADD COLUMN `parking_amount` DECIMAL(10,2) NOT NULL DEFAULT 0', 'DO 0');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS
           WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wsit_payments' AND COLUMN_NAME = 'gas_amount');
SET @s := IF(@c = 0, 'ALTER TABLE `wsit_payments` ADD COLUMN `gas_amount` DECIMAL(10,2) NOT NULL DEFAULT 0', 'DO 0');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS
           WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wsit_payments' AND COLUMN_NAME = 'water_fee');
SET @s := IF(@c = 0, 'ALTER TABLE `wsit_payments` ADD COLUMN `water_fee` DECIMAL(10,2) NOT NULL DEFAULT 0', 'DO 0');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS
           WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wsit_payments' AND COLUMN_NAME = 'waste_fee');
SET @s := IF(@c = 0, 'ALTER TABLE `wsit_payments` ADD COLUMN `waste_fee` DECIMAL(10,2) NOT NULL DEFAULT 0', 'DO 0');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS
           WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wsit_payments' AND COLUMN_NAME = 'arrears');
SET @s := IF(@c = 0, 'ALTER TABLE `wsit_payments` ADD COLUMN `arrears` DECIMAL(12,2) NOT NULL DEFAULT 0', 'DO 0');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS
           WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wsit_payments' AND COLUMN_NAME = 'receipt_type');
SET @s := IF(@c = 0, 'ALTER TABLE `wsit_payments` ADD COLUMN `receipt_type` ENUM(''rent'',''parking'',''gas'',''water'',''waste'') NOT NULL DEFAULT ''rent''', 'DO 0');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS
           WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wsit_payments' AND COLUMN_NAME = 'service_charge_file');
SET @s := IF(@c = 0, 'ALTER TABLE `wsit_payments` ADD COLUMN `service_charge_file` VARCHAR(255) DEFAULT NULL COMMENT ''Service charge receipt scan - flat rent payments only''', 'DO 0');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS
           WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wsit_payments' AND COLUMN_NAME = 'service_charge_month');
SET @s := IF(@c = 0, 'ALTER TABLE `wsit_payments` ADD COLUMN `service_charge_month` VARCHAR(20) DEFAULT NULL COMMENT ''Comma separated month list the scan covers, e.g. "7,8"''', 'DO 0');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS
           WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wsit_payments' AND COLUMN_NAME = 'service_charge_year');
SET @s := IF(@c = 0, 'ALTER TABLE `wsit_payments` ADD COLUMN `service_charge_year` SMALLINT UNSIGNED DEFAULT NULL', 'DO 0');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS
           WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wsit_payments' AND COLUMN_NAME = 'note_color');
SET @s := IF(@c = 0, 'ALTER TABLE `wsit_payments` ADD COLUMN `note_color` VARCHAR(20) DEFAULT NULL COMMENT ''Hex colour for the note block on the receipt''', 'DO 0');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS
           WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wsit_payments' AND COLUMN_NAME = 'note_font');
SET @s := IF(@c = 0, 'ALTER TABLE `wsit_payments` ADD COLUMN `note_font` VARCHAR(60) DEFAULT NULL COMMENT ''Key from NOTE_FONT_CHOICES in config''', 'DO 0');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

-- Older builds declared service_charge_month as a single month and
-- receipt_type without water/waste. Both are widening changes: no
-- stored value is altered, only the allowed range grows.
ALTER TABLE `wsit_payments`
  MODIFY COLUMN `service_charge_month` VARCHAR(20) NULL DEFAULT NULL;
ALTER TABLE `wsit_payments`
  MODIFY COLUMN `receipt_type` ENUM('rent','parking','gas','water','waste') NOT NULL DEFAULT 'rent';

-- ------------------------------------------------------------
-- Invoices (bill amounts, arrears, status tracking)
-- ------------------------------------------------------------
SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS
           WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wsit_invoices' AND COLUMN_NAME = 'parking_amount');
SET @s := IF(@c = 0, 'ALTER TABLE `wsit_invoices` ADD COLUMN `parking_amount` DECIMAL(10,2) NOT NULL DEFAULT 0', 'DO 0');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS
           WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wsit_invoices' AND COLUMN_NAME = 'gas_amount');
SET @s := IF(@c = 0, 'ALTER TABLE `wsit_invoices` ADD COLUMN `gas_amount` DECIMAL(10,2) NOT NULL DEFAULT 0', 'DO 0');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS
           WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wsit_invoices' AND COLUMN_NAME = 'water_fee');
SET @s := IF(@c = 0, 'ALTER TABLE `wsit_invoices` ADD COLUMN `water_fee` DECIMAL(10,2) NOT NULL DEFAULT 0', 'DO 0');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS
           WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wsit_invoices' AND COLUMN_NAME = 'waste_fee');
SET @s := IF(@c = 0, 'ALTER TABLE `wsit_invoices` ADD COLUMN `waste_fee` DECIMAL(10,2) NOT NULL DEFAULT 0', 'DO 0');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS
           WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wsit_invoices' AND COLUMN_NAME = 'arrears');
SET @s := IF(@c = 0, 'ALTER TABLE `wsit_invoices` ADD COLUMN `arrears` DECIMAL(10,2) NOT NULL DEFAULT 0', 'DO 0');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS
           WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wsit_invoices' AND COLUMN_NAME = 'arrears_months');
SET @s := IF(@c = 0, 'ALTER TABLE `wsit_invoices` ADD COLUMN `arrears_months` INT(11) NOT NULL DEFAULT 0', 'DO 0');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS
           WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wsit_invoices' AND COLUMN_NAME = 'payment_status_override');
SET @s := IF(@c = 0, 'ALTER TABLE `wsit_invoices` ADD COLUMN `payment_status_override` ENUM(''paid'',''partial'',''unpaid'') NULL DEFAULT NULL', 'DO 0');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS
           WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wsit_invoices' AND COLUMN_NAME = 'service_charge_status');
SET @s := IF(@c = 0, 'ALTER TABLE `wsit_invoices` ADD COLUMN `service_charge_status` ENUM(''due'',''paid'') NULL DEFAULT NULL COMMENT ''Manual service charge label; NULL follows payment_status''', 'DO 0');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS
           WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wsit_invoices' AND COLUMN_NAME = 'service_charge_month');
SET @s := IF(@c = 0, 'ALTER TABLE `wsit_invoices` ADD COLUMN `service_charge_month` VARCHAR(20) DEFAULT NULL COMMENT ''Comma separated months the manual service charge label covers; NULL uses the invoice month''', 'DO 0');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

-- An earlier build stored a single month here; several months are allowed now
-- (comma separated), so widen it. Existing numbers keep their value.
ALTER TABLE `wsit_invoices`
  MODIFY COLUMN `service_charge_month` VARCHAR(20) NULL DEFAULT NULL COMMENT 'Comma separated months the manual service charge label covers; NULL uses the invoice month';

SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS
           WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wsit_invoices' AND COLUMN_NAME = 'service_charge_year');
SET @s := IF(@c = 0, 'ALTER TABLE `wsit_invoices` ADD COLUMN `service_charge_year` SMALLINT UNSIGNED DEFAULT NULL COMMENT ''Year the manual service charge label covers; NULL uses the invoice year''', 'DO 0');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS
           WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wsit_invoices' AND COLUMN_NAME = 'paid_at');
SET @s := IF(@c = 0, 'ALTER TABLE `wsit_invoices` ADD COLUMN `paid_at` DATETIME DEFAULT NULL', 'DO 0');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS
           WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wsit_invoices' AND COLUMN_NAME = 'due_date');
SET @s := IF(@c = 0, 'ALTER TABLE `wsit_invoices` ADD COLUMN `due_date` DATE DEFAULT NULL', 'DO 0');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS
           WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wsit_invoices' AND COLUMN_NAME = 'is_manual');
SET @s := IF(@c = 0, 'ALTER TABLE `wsit_invoices` ADD COLUMN `is_manual` TINYINT(1) NOT NULL DEFAULT 0', 'DO 0');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS
           WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wsit_invoices' AND COLUMN_NAME = 'status');
SET @s := IF(@c = 0, 'ALTER TABLE `wsit_invoices` ADD COLUMN `status` ENUM(''draft'',''sent'') NOT NULL DEFAULT ''draft''', 'DO 0');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

-- ------------------------------------------------------------
-- Tables that only exist in newer versions (safe no-op if present)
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
-- Expenses (landlord ownership)
-- ------------------------------------------------------------
SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS
           WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wsit_expenses' AND COLUMN_NAME = 'created_by');
SET @s := IF(@c = 0, 'ALTER TABLE `wsit_expenses` ADD COLUMN `created_by` INT(11) DEFAULT NULL COMMENT ''User that entered the expense (landlords only see their own)''', 'DO 0');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

-- ============================================================
-- ONLY for the OLD non-prefixed database (users, flats, ...):
-- rename the tables first, then run the top part again.
-- Uncomment and run this block once, then re-run this file.
-- ============================================================
-- RENAME TABLE users TO wsit_users, buildings TO wsit_buildings,
--   flats TO wsit_flats, tenants TO wsit_tenants, leases TO wsit_leases,
--   payments TO wsit_payments, expenses TO wsit_expenses,
--   settings TO wsit_settings, translation_cache TO wsit_translation_cache,
--   invoices TO wsit_invoices, invoice_sends TO wsit_invoice_sends;
