<?php
// ============================================================
// Presence - who is signed in and using the app right now.
//
// One row per actor (staff user or portal tenant) in the
// user_presence table. It is kept fresh by:
//   - every authenticated page request (Presence::touch() in init.php)
//   - the browser heartbeat (ajax/presence_ping.php, every 45s)
//   - login / logout (Auth)
//
// Status is derived from the stored flag + last_seen_at:
//   online  -> browsing / heartbeating now
//   away    -> tab hidden, or no heartbeat for a short while
//   offline -> older than AWAY_WINDOW (or never signed in)
// ============================================================

require_once __DIR__ . '/Database.php';
require_once __DIR__ . '/Auth.php';

class Presence {

    /** Seconds since the last sign of life that still counts as "online". */
    const ONLINE_WINDOW = 120;

    /** Seconds since the last sign of life that still counts as "away". */
    const AWAY_WINDOW = 900; // 15 minutes

    /**
     * Create the presence table on first use so an existing install does not
     * need to run db_presence_upgrade.sql by hand.
     */
    public static function ensureTable() {
        static $done = false;
        if ($done) return;
        $done = true;
        try {
            Database::getInstance()->execute(
                "CREATE TABLE IF NOT EXISTS `user_presence` (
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
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
            );
        } catch (Throwable $e) {
            // Presence is advisory - never break a page for it.
        }
    }

    /**
     * The signed-in actor for this request: a staff user first, then a portal
     * tenant. Null when nobody is signed in.
     */
    public static function currentActor() {
        if (Auth::check() && (int)Auth::id() > 0) {
            return ['type' => 'user', 'id' => (int)Auth::id()];
        }
        if (Auth::checkTenant() && (int)Auth::tenantId() > 0) {
            return ['type' => 'tenant', 'id' => (int)Auth::tenantId()];
        }
        return null;
    }

    /**
     * Page keys a client is allowed to report. Anything else is ignored so a
     * crafted request cannot inject arbitrary text into the dashboard.
     */
    public static function pages() {
        return [
            'dashboard', 'buildings', 'flats', 'tenants', 'leases', 'payments',
            'invoices', 'invoice-view', 'receipt', 'print-receipts', 'expenses',
            'reports', 'users', 'settings',
            'tenant-dashboard', 'tenant-dues', 'tenant-payments', 'tenant-profile',
            'tenant-invoice-view', 'tenant-receipt',
        ];
    }

    public static function normalizePage($page) {
        $page = trim((string)$page);
        return in_array($page, self::pages(), true) ? $page : '';
    }

    /**
     * Is this request coming from the Android app (Capacitor WebView)?
     */
    public static function detectClient() {
        $ua = (string)($_SERVER['HTTP_USER_AGENT'] ?? '');
        if (stripos($ua, '; wv)') !== false || stripos($ua, 'Capacitor') !== false) {
            return 'app';
        }
        return 'web';
    }

    /**
     * Record activity for the signed-in actor.
     *
     * @param string|null $page    route key; null keeps the stored page
     * @param string      $status  'online' or 'away'
     * @param bool        $force   skip the per-session throttle (heartbeat)
     * @param bool        $isLogin mark this as a fresh sign-in (login_at)
     * @param string|null $client  'app' / 'web' override from the heartbeat
     */
    public static function touch($page = null, $status = 'online', $force = false, $isLogin = false, $client = null) {
        $actor = self::currentActor();
        if (!$actor) return;

        $now = time();
        $pageKey = $page === null ? '' : self::normalizePage($page);

        // Throttle: one write per page change or every 20 seconds, so the
        // many small AJAX requests on a page do not each hit the table.
        if (!$force) {
            $lastAt   = (int)Session::get('presence_touch_at', 0);
            $lastPage = (string)Session::get('presence_touch_page', '');
            if ($lastAt > 0 && ($now - $lastAt) < 20 && ($pageKey === '' || $pageKey === $lastPage)) {
                return;
            }
        }

        $status = $status === 'away' ? 'away' : 'online';
        $client = in_array($client, ['app', 'web'], true) ? $client : self::detectClient();

        try {
            self::ensureTable();
            // Use PHP's clock, not MySQL NOW(): the app runs PHP in UTC while
            // MySQL on the shared host uses the system zone (+6), so mixing the
            // two would make a fresh row look hours old (or hours in the future).
            $nowSql = date('Y-m-d H:i:s', $now);
            Database::getInstance()->execute(
                "INSERT INTO user_presence
                    (actor_type, actor_id, status, current_page, client, user_agent, ip_address, login_at, last_seen_at)
                 VALUES
                    (:type, :id, :status, :page, :client, :ua, :ip, :now, :now2)
                 ON DUPLICATE KEY UPDATE
                    status = VALUES(status),
                    current_page = IF(VALUES(current_page) <> '', VALUES(current_page), current_page),
                    client = VALUES(client),
                    user_agent = VALUES(user_agent),
                    ip_address = VALUES(ip_address),
                    login_at = IF(:login <> 0, :now3, login_at),
                    last_seen_at = :now4",
                [
                    'type'   => $actor['type'],
                    'id'     => $actor['id'],
                    'status' => $status,
                    'page'   => $pageKey,
                    'client' => $client,
                    'ua'     => mb_substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255),
                    'ip'     => mb_substr((string)($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45),
                    'now'    => $nowSql,
                    'now2'   => $nowSql,
                    'now3'   => $nowSql,
                    'now4'   => $nowSql,
                    'login'  => $isLogin ? 1 : 0,
                ]
            );
            Session::set('presence_touch_at', $now);
            if ($pageKey !== '') {
                Session::set('presence_touch_page', $pageKey);
            }
        } catch (Throwable $e) {
            // Presence is advisory - never break a page for it.
        }
    }

    /**
     * Remove an actor's presence row (logout).
     */
    public static function clear($actor = null) {
        $actor = $actor ?? self::currentActor();
        if (!$actor) return;
        try {
            self::ensureTable();
            Database::getInstance()->execute(
                "DELETE FROM user_presence WHERE actor_type = :t AND actor_id = :id",
                ['t' => $actor['type'], 'id' => (int)$actor['id']]
            );
        } catch (Throwable $e) {
            // ignore
        }
        Session::remove('presence_touch_at');
        Session::remove('presence_touch_page');
    }

    /**
     * Compute the display status for a presence row.
     */
    public static function statusOf($row, $now = null) {
        $now = $now ?? time();
        $seen = $row ? (strtotime((string)($row['last_seen_at'] ?? '')) ?: 0) : 0;
        if ($seen <= 0) return 'offline';
        $age = $now - $seen;
        if ($age <= self::ONLINE_WINDOW) {
            return (($row['status'] ?? 'online') === 'away') ? 'away' : 'online';
        }
        if ($age <= self::AWAY_WINDOW) return 'away';
        return 'offline';
    }

    /**
     * Everything the dashboard widget needs: one row per actor with a
     * computed status, sorted online -> away -> offline.
     */
    public static function snapshot() {
        $out = ['rows' => [], 'online' => 0, 'away' => 0, 'offline' => 0];
        try {
            self::ensureTable();
            $db = Database::getInstance();
            $now = time();

            $records = [];
            foreach ($db->fetchAll("SELECT * FROM user_presence") as $r) {
                $records[$r['actor_type'] . ':' . (int)$r['actor_id']] = $r;
            }

            $rows = [];
            $self = self::currentActor();

            // Staff accounts - every account is listed, even if it never signed in.
            $users = $db->fetchAll("SELECT id, username, full_name, role FROM users");
            foreach ($users as $u) {
                $key = 'user:' . (int)$u['id'];
                $rec = $records[$key] ?? null;
                $role = (string)($u['role'] ?? 'landlord');
                $rows[] = self::makeRow([
                    'type'   => 'user',
                    'id'     => (int)$u['id'],
                    'name'   => displayUserName($u['full_name'] ?? '', $u['username'] ?? ''),
                    'role'   => t($role, ucfirst($role)),
                    'record' => $rec,
                    'now'    => $now,
                    'self'   => $self,
                ]);
            }

            // Portal tenants - every tenant with a working portal login is
            // listed, so the dashboard answers "which tenant is using the app
            // or logged in" even before they have a presence row. Tenants
            // without portal access cannot sign in, so they are left out.
            $tenants = $db->fetchAll(
                "SELECT t.id, t.name, t.portal_last_login,
                        TIMESTAMPDIFF(SECOND, t.portal_last_login, NOW()) AS last_login_age,
                        (SELECT f.flat_no FROM leases l
                           JOIN flats f ON f.id = l.flat_id
                          WHERE l.tenant_id = t.id AND l.status = 'active'
                          ORDER BY l.id DESC LIMIT 1) AS flat_no
                   FROM tenants t
                  WHERE t.portal_password IS NOT NULL AND t.portal_password <> ''
                    AND t.portal_enabled = 1
                  ORDER BY t.name"
            );
            foreach ($tenants as $tn) {
                $key = 'tenant:' . (int)$tn['id'];
                $rec = $records[$key] ?? null;
                $unit = trim((string)($tn['flat_no'] ?? ''));
                if ($unit !== '') $unit = bnFlatCode($unit);
                $rows[] = self::makeRow([
                    'type'           => 'tenant',
                    'id'             => (int)$tn['id'],
                    'name'           => localizeName($tn['name'] ?? ''),
                    'role'           => t('presence_tenant', 'Tenant'),
                    'unit'           => $unit,
                    'record'         => $rec,
                    'last_login_age' => $tn['last_login_age'] !== null ? (int)$tn['last_login_age'] : null,
                    'now'            => $now,
                    'self'           => $self,
                ]);
            }

            // Sort: online first, then away, then offline; newest activity first.
            $rank = ['online' => 0, 'away' => 1, 'offline' => 2];
            usort($rows, function ($a, $b) use ($rank) {
                $r = ($rank[$a['status']] ?? 3) <=> ($rank[$b['status']] ?? 3);
                if ($r !== 0) return $r;
                if ($a['last_seen_ts'] !== $b['last_seen_ts']) {
                    return $b['last_seen_ts'] <=> $a['last_seen_ts'];
                }
                return strcmp($a['name'], $b['name']);
            });

            foreach ($rows as $row) {
                if ($row['status'] === 'online') $out['online']++;
                elseif ($row['status'] === 'away') $out['away']++;
                else $out['offline']++;
            }
            $out['rows'] = $rows;
        } catch (Throwable $e) {
            // Return the empty shape - the widget then shows its empty state.
        }
        return $out;
    }

    private static function makeRow(array $d) {
        $rec = $d['record'] ?? null;
        $now = $d['now'] ?? time();
        $seenTs = $rec ? (strtotime((string)($rec['last_seen_at'] ?? '')) ?: 0) : 0;
        $status = self::statusOf($rec, $now);
        $pageKey = $rec ? (string)($rec['current_page'] ?? '') : '';
        $pageLabel = $pageKey !== '' ? self::pageLabel($pageKey) : '';
        $clientKey = $rec ? (($rec['client'] ?? 'web') === 'app' ? 'app' : 'web') : '';
        $self = $d['self'] ?? null;
        $name = trim((string)($d['name'] ?? ''));
        if ($name === '') $name = '#' . (int)$d['id'];

        // No presence row yet (e.g. the tenant last signed in before presence
        // tracking existed): fall back to the portal's own last-login stamp.
        $lastSeenTs = $seenTs;
        $lastSeenText = $rec ? self::ago($seenTs) : t('presence_never', 'Never');
        if (!$rec && isset($d['last_login_age']) && $d['last_login_age'] !== null && (int)$d['last_login_age'] >= 0) {
            $lastSeenTs = $now - (int)$d['last_login_age'];
            $lastSeenText = self::ago($lastSeenTs);
        }

        return [
            'key'           => $d['type'] . ':' . (int)$d['id'],
            'type'          => $d['type'],
            'id'            => (int)$d['id'],
            'name'          => $name,
            'initials'      => self::initials($name),
            'role'          => (string)$d['role'],
            'unit'          => (string)($d['unit'] ?? ''),
            'status'        => $status,
            'status_label'  => t('presence_' . $status, ucfirst($status)),
            'page'          => $pageLabel,
            'client_key'    => $status === 'offline' ? '' : $clientKey,
            'client'        => $status === 'offline' || $clientKey === '' ? ''
                                : ($clientKey === 'app' ? t('presence_app', 'Android app') : t('presence_web', 'Web browser')),
            'last_seen_ts'  => $lastSeenTs,
            'last_seen'     => $lastSeenText,
            'is_self'       => $self && $self['type'] === $d['type'] && (int)$self['id'] === (int)$d['id'],
        ];
    }

    public static function pageLabel($page) {
        $map = [
            'dashboard'           => t('dashboard'),
            'buildings'           => t('buildings'),
            'flats'               => t('flats'),
            'tenants'             => t('tenants'),
            'leases'              => t('leases'),
            'payments'            => t('payments'),
            'invoices'            => t('invoices'),
            'invoice-view'        => t('invoice', 'Invoice'),
            'receipt'             => t('receipt', 'Receipt'),
            'print-receipts'      => t('print_receipts'),
            'expenses'            => t('expenses'),
            'reports'             => t('reports'),
            'users'               => t('users'),
            'settings'            => t('settings'),
            'tenant-dashboard'    => t('my_home'),
            'tenant-dues'         => t('my_dues'),
            'tenant-payments'     => t('my_rent'),
            'tenant-profile'      => t('my_info'),
            'tenant-invoice-view' => t('invoice', 'Invoice'),
            'tenant-receipt'      => t('receipt', 'Receipt'),
        ];
        return $map[$page] ?? '';
    }

    public static function initials($name) {
        $out = '';
        foreach (preg_split('/\s+/u', trim((string)$name)) ?: [] as $part) {
            if ($part !== '') $out .= mb_substr($part, 0, 1);
            if (mb_strlen($out) >= 2) break;
        }
        $out = mb_strtoupper($out);
        return $out !== '' ? $out : '?';
    }

    /**
     * Human "last seen" text in the current UI language.
     */
    public static function ago($ts) {
        $ts = (int)$ts;
        if ($ts <= 0) return t('presence_never', 'Never');
        $diff = max(0, time() - $ts);
        if ($diff < 45) return t('presence_just_now', 'Just now');
        if ($diff < 3600) {
            $m = max(1, (int)floor($diff / 60));
            return bnNumeral($m) . ' ' . t('presence_min_ago', 'min ago');
        }
        if ($diff < 86400) {
            $h = (int)floor($diff / 3600);
            return bnNumeral($h) . ' ' . t('presence_hr_ago', 'hr ago');
        }
        if ($diff < 7 * 86400) {
            $d = (int)floor($diff / 86400);
            return bnNumeral($d) . ' ' . t('presence_days_ago', 'days ago');
        }
        return date('d M Y', $ts);
    }

    /**
     * Render the list rows (shared by the dashboard view and the heartbeat).
     */
    public static function renderList(array $rows) {
        ob_start();
        $presenceRows = $rows;
        include __DIR__ . '/../app/Views/partials/presence_list.php';
        return (string)ob_get_clean();
    }
}
