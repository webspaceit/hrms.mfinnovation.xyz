<?php
// ============================================================
// TenantRemember - persistent "remember me" tokens for the tenant portal.
//
// The portal session already uses a 30-day cookie, but the Android app's
// WebView can drop its cookie storage (app update, data clear, process
// kill). When that happens the PHP session id is gone and the tenant was
// sent back to the login screen on every launch.
//
// A remember token fixes that: right after a successful portal login we
// issue a random 64-hex token. Only its SHA-256 hash is stored in
// tenant_remember_tokens, so a leaked database row cannot be used to sign
// in. The raw token is handed to the client twice:
//   - as an HttpOnly cookie (browsers, PWA)  -> classes/TenantRemember.php
//   - as a <meta> value the app copies into localStorage (Android app)
// Both are replayed by Auth::restoreTenantFromRemember() when the session
// is missing. Auth::logoutTenant() revokes the token and clears both.
// ============================================================

class TenantRemember {
    const COOKIE = 'rms_tenant_remember';

    private static function db() {
        return Database::getInstance();
    }

    public static function lifetime() {
        return defined('TENANT_REMEMBER_LIFETIME') ? max(3600, (int)TENANT_REMEMBER_LIFETIME) : 60 * 60 * 24 * 180;
    }

    public static function cookieName() {
        return defined('TENANT_REMEMBER_COOKIE') ? TENANT_REMEMBER_COOKIE : self::COOKIE;
    }

    private static function isSecure() {
        return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (isset($_SERVER['SERVER_PORT']) && (int)$_SERVER['SERVER_PORT'] === 443)
            || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https');
    }

    private static function hashToken($token) {
        return hash('sha256', (string)$token);
    }

    /** A token is 32 random bytes as 64 lowercase hex chars. */
    public static function isWellFormed($token) {
        return is_string($token) && preg_match('/^[a-f0-9]{64}$/', $token) === 1;
    }

    /**
     * Issue a new remember token for a tenant and return the raw token.
     * Also sets the persistent HttpOnly cookie. Returns '' on failure.
     */
    public static function issue($tenantId) {
        $tenantId = (int)$tenantId;
        if ($tenantId <= 0) return '';

        self::db()->ensureTenantRememberTable();

        try {
            $token = bin2hex(random_bytes(32));
        } catch (Throwable $e) {
            return '';
        }

        $expires = time() + self::lifetime();

        try {
            self::db()->execute(
                "INSERT INTO tenant_remember_tokens (tenant_id, token_hash, user_agent, expires_at)
                 VALUES (:tid, :h, :ua, :exp)",
                [
                    'tid' => $tenantId,
                    'h'   => self::hashToken($token),
                    'ua'  => mb_substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255),
                    'exp' => date('Y-m-d H:i:s', $expires),
                ]
            );
        } catch (Throwable $e) {
            return '';
        }

        self::setCookie($token, $expires);
        return $token;
    }

    /**
     * Validate a raw token: hash must exist, not be expired, the tenant must
     * exist and still have portal access enabled. Returns the tenant row or
     * null.
     */
    public static function verify($token) {
        if (!self::isWellFormed($token)) return null;

        self::db()->ensureTenantRememberTable();

        try {
            $row = self::db()->fetch(
                "SELECT t.id, t.name, t.portal_enabled, r.id AS remember_id
                 FROM tenant_remember_tokens r
                 JOIN tenants t ON t.id = r.tenant_id
                 WHERE r.token_hash = :h AND r.expires_at > NOW()
                 LIMIT 1",
                ['h' => self::hashToken($token)]
            );
        } catch (Throwable $e) {
            return null;
        }

        if (!$row) return null;
        if (isset($row['portal_enabled']) && (int)$row['portal_enabled'] !== 1) {
            // Account disabled after the token was issued: forget it.
            self::revoke($token);
            return null;
        }

        try {
            self::db()->execute(
                "UPDATE tenant_remember_tokens SET last_used_at = NOW() WHERE id = :id",
                ['id' => (int)$row['remember_id']]
            );
        } catch (Throwable $e) {
            // Not critical.
        }

        return $row;
    }

    /** Revoke one raw token (used on logout). */
    public static function revoke($token) {
        if (!is_string($token) || $token === '') return;
        self::db()->ensureTenantRememberTable();
        try {
            self::db()->execute(
                "DELETE FROM tenant_remember_tokens WHERE token_hash = :h",
                ['h' => self::hashToken($token)]
            );
        } catch (Throwable $e) {
            // Ignore.
        }
    }

    /** Revoke every token of a tenant (e.g. after a password reset). */
    public static function revokeAllForTenant($tenantId) {
        self::db()->ensureTenantRememberTable();
        try {
            self::db()->execute(
                "DELETE FROM tenant_remember_tokens WHERE tenant_id = :tid",
                ['tid' => (int)$tenantId]
            );
        } catch (Throwable $e) {
            // Ignore.
        }
    }

    /** Housekeeping: drop expired rows. */
    public static function purgeExpired() {
        self::db()->ensureTenantRememberTable();
        try {
            self::db()->execute("DELETE FROM tenant_remember_tokens WHERE expires_at <= NOW()");
        } catch (Throwable $e) {
            // Ignore.
        }
    }

    /** Set the persistent HttpOnly cookie carrying the raw token. */
    public static function setCookie($token, $expires = null) {
        if ($expires === null) $expires = time() + self::lifetime();
        self::writeCookie($token, $expires);
    }

    /** Expire the cookie (logout). */
    public static function clearCookie() {
        self::writeCookie('', time() - 3600);
        unset($_COOKIE[self::cookieName()]);
    }

    private static function writeCookie($value, $expires) {
        if (headers_sent()) return;
        $name = self::cookieName();
        if (PHP_VERSION_ID >= 70300) {
            setcookie($name, $value, [
                'expires'  => $expires,
                'path'     => '/',
                'domain'   => '',
                'secure'   => self::isSecure(),
                'httponly' => true,
                'samesite' => 'Lax',
            ]);
        } else {
            setcookie($name, $value, $expires, '/', '', self::isSecure(), true);
        }
    }

    /** Raw token from the cookie, or '' when absent. */
    public static function fromCookie() {
        $name = self::cookieName();
        $token = $_COOKIE[$name] ?? '';
        return self::isWellFormed($token) ? $token : '';
    }

    /**
     * Raw token from the request: custom header (app restore AJAX), POST
     * field, then cookie.
     */
    public static function fromRequest() {
        $header = $_SERVER['HTTP_X_RMS_REMEMBER'] ?? '';
        if (self::isWellFormed($header)) return $header;
        $post = $_POST['remember_token'] ?? '';
        if (self::isWellFormed($post)) return $post;
        return self::fromCookie();
    }
}
