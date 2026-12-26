<?php
// ============================================================
// Database Class (Singleton)
// ============================================================

require_once __DIR__ . '/../config/config.php';

class Database {
    private static $instance = null;
    private $connection;

    // Tables the app uses — keep in sync with database.sql / portal_upgrade.sql.
    // The runtime prefixer below rewrites these as <DB_PREFIX>tables, so the
    // rest of the codebase keeps writing plain names ('users', 'invoices', ...).
    public static $tables = [
        'users', 'buildings', 'flats', 'tenants', 'leases', 'payments',
        'expenses', 'settings', 'translation_cache', 'invoices', 'invoice_sends',
        'invoice_reminders', 'push_subscriptions', 'push_devices',
        'tenant_remember_tokens',
        'user_presence',
        'lease_settlements', 'lease_settlement_allocations',
    ];

    // Rewrite known table names with the configured DB_PREFIX.
    // A word-boundary lookaround keeps column/alias/constraint names
    // (flat_id, fk_flats_building, ...) untouched.
    public static function prefix($sql) {
        $p = defined('DB_PREFIX') ? DB_PREFIX : '';
        if ($p === '') {
            return $sql;
        }
        foreach (self::$tables as $t) {
            $sql = preg_replace(
                '/(?<![A-Za-z0-9_])' . preg_quote($t, '/') . '(?![A-Za-z0-9_])/',
                $p . $t,
                $sql
            );
        }
        return $sql;
    }

    private function __construct() {
        try {
            $this->connection = new PDO(
                "mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=utf8mb4",
                DB_USER,
                DB_PASS,
                [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES => false
                ]
            );
        } catch (PDOException $e) {
            error_log('Database connection failed: ' . $e->getMessage());
            http_response_code(500);
            die('Database connection failed. Please check your configuration.');
        }
    }

    public static function getInstance() {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    public function getConnection() {
        return $this->connection;
    }

    // Helper methods
    public function query($sql, $params = []) {
        $stmt = $this->connection->prepare(self::prefix($sql));
        $stmt->execute($params);
        return $stmt;
    }

    /**
     * Create the Android push-device table on first use, so an existing
     * install does not have to run db_push_devices_upgrade.sql by hand.
     */
    public function ensurePushDevicesTable() {
        static $done = false;
        if ($done) return;
        $done = true;
        try {
            $this->execute(
                "CREATE TABLE IF NOT EXISTS `push_devices` (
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
                  CONSTRAINT `fk_push_device_tenant` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`) ON DELETE CASCADE
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
            );
        } catch (Throwable $e) {
            // Never break the page for a push-table problem; callers handle empty results.
        }
    }

    /**
     * Create the tenant portal "remember me" token table on first use, so an
     * existing install keeps working without a manual SQL migration.
     */
    public function ensureTenantRememberTable() {
        static $done = false;
        if ($done) return;
        $done = true;
        try {
            $this->execute(
                "CREATE TABLE IF NOT EXISTS `tenant_remember_tokens` (
                  `id` INT(11) NOT NULL AUTO_INCREMENT,
                  `tenant_id` INT(11) NOT NULL,
                  `token_hash` CHAR(64) NOT NULL,
                  `user_agent` VARCHAR(255) DEFAULT NULL,
                  `expires_at` DATETIME NOT NULL,
                  `last_used_at` DATETIME DEFAULT NULL,
                  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                  PRIMARY KEY (`id`),
                  UNIQUE KEY `uq_tenant_remember_hash` (`token_hash`),
                  KEY `idx_tenant_remember_tenant` (`tenant_id`),
                  KEY `idx_tenant_remember_expires` (`expires_at`),
                  CONSTRAINT `fk_tenant_remember_tenant` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`) ON DELETE CASCADE
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
            );
        } catch (Throwable $e) {
            // Never break the page for a remember-table problem; callers handle empty results.
        }
    }

    public function fetchAll($sql, $params = []) {
        return $this->query($sql, $params)->fetchAll();
    }

    public function fetch($sql, $params = []) {
        return $this->query($sql, $params)->fetch();
    }

    public function fetchColumn($sql, $params = []) {
        return $this->query($sql, $params)->fetchColumn();
    }

    public function execute($sql, $params = []) {
        $stmt = $this->query($sql, $params);
        return $stmt->rowCount();
    }

    public function lastInsertId() {
        return $this->connection->lastInsertId();
    }

    private function __clone() {}
    public function __wakeup() {}
}
