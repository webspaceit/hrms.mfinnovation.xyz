<?php
// ============================================================
// Session Class
// ============================================================

require_once __DIR__ . '/../config/config.php';

class Session {

    /**
     * How long a login survives without activity (seconds).
     * Falls back to 30 days when config/init did not define it.
     */
    private static function lifetime() {
        return defined('SESSION_LIFETIME') ? max(60, (int)SESSION_LIFETIME) : 60 * 60 * 24 * 30;
    }

    public static function start() {
        if (session_status() === PHP_SESSION_NONE) {
            session_name(SESSION_NAME);

            // A persistent cookie: the login should only end when the user taps
            // Logout, not after the browser process dies (Android WebView drops
            // session-only cookies) or after a short idle period. 30 days from
            // the last visit, refreshed on every request by PHPs session cookie.
            $lifetime = self::lifetime();

            // The session data must live at least as long as the cookie.
            // The shared hosts default session.gc_maxlifetime is 1440s (24 min),
            // which silently logged out anyone idle for half an hour.
            if ((int)ini_get('session.gc_maxlifetime') < $lifetime) {
                @ini_set('session.gc_maxlifetime', (string)$lifetime);
            }

            // Harden session cookie for shared hosting:
            // - httponly: JS cannot read the cookie
            // - samesite=Lax: CSRF protection
            // - secure: HTTPS only (auto-detected; skipped on plain HTTP dev)
            $isSecure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
                     || (isset($_SERVER['SERVER_PORT']) && (int)$_SERVER['SERVER_PORT'] === 443)
                     || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https');

            // PHP 7.3+ supports the options array form of session_set_cookie_params
            if (PHP_VERSION_ID >= 70300) {
                session_set_cookie_params([
                    'lifetime' => $lifetime,
                    'path'     => '/',
                    'domain'   => '',
                    'secure'   => $isSecure,
                    'httponly' => true,
                    'samesite' => 'Lax',
                ]);
            } else {
                // PHP < 7.3 fallback
                session_set_cookie_params($lifetime, '/', '', $isSecure, true);
            }

            session_start();
        }
    }

    public static function set($key, $value) {
        $_SESSION[$key] = $value;
    }

    public static function get($key, $default = null) {
        return $_SESSION[$key] ?? $default;
    }

    public static function has($key) {
        return isset($_SESSION[$key]);
    }

    public static function remove($key) {
        unset($_SESSION[$key]);
    }

    public static function destroy() {
        $_SESSION = [];
        session_destroy();
    }

    public static function setFlash($type, $message) {
        $_SESSION['flash_' . $type] = $message;
    }

    public static function hasFlash($type) {
        return isset($_SESSION['flash_' . $type]);
    }

    public static function getFlash($type, $default = '') {
        $msg = $_SESSION['flash_' . $type] ?? $default;
        unset($_SESSION['flash_' . $type]);
        return $msg;
    }

    // Alias for compatibility
    public static function message($type, $msg = null) {
        if ($msg !== null) {
            self::setFlash($type, $msg);
            return null;
        }
        return self::getFlash($type);
    }
}
