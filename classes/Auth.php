<?php
// ============================================================
// Auth Class - handles login, logout, and access control
// ============================================================

require_once __DIR__ . '/Database.php';
require_once __DIR__ . '/Session.php';
require_once __DIR__ . '/TenantRemember.php';

class Auth {
    private $db;

    public function __construct() {
        $this->db = Database::getInstance();
        Session::start();
    }

    /**
     * Attempt to login a user
     */
    public function login($username, $password) {
        if (empty($username) || empty($password)) {
            return ['success' => false, 'message' => 'Username and password are required'];
        }

        $user = $this->db->fetch(
            "SELECT * FROM users WHERE username = :u OR email = :e LIMIT 1",
            ['u' => $username, 'e' => $username]
        );

        if (!$user) {
            return ['success' => false, 'message' => 'Invalid username or password'];
        }

        if (!password_verify($password, $user['password'])) {
            return ['success' => false, 'message' => 'Invalid username or password'];
        }

        Session::set('user_id', $user['id']);
        Session::set('username', $user['username']);
        Session::set('full_name', $user['full_name']);
        Session::set('email', $user['email']);
        Session::set('role', $user['role'] ?? 'landlord');
        Session::set('logged_in', true);

        // Regenerate the session id on privilege change to prevent session fixation.
        session_regenerate_id(true);

        // Mark this account as online from the moment it signs in.
        if (class_exists('Presence')) {
            Presence::touch(null, 'online', true, true);
        }

        return ['success' => true, 'message' => 'Logged in successfully'];
    }

    /**
     * Attempt to login a tenant through the tenant portal (tenant_login.php).
     *
     * Tenants live in their own table and use their own session keys, so a
     * tenant session can never satisfy self::check() / requireLogin().
     */
    public function loginTenant($identifier, $password) {
        $identifier = trim((string)$identifier);
        if ($identifier === '' || (string)$password === '') {
            return ['success' => false, 'message' => t('invalid_cred')];
        }

        $tenantModel = new Tenant();
        // Look the account up regardless of portal_enabled so a disabled
        // account gets a specific "contact the office" message.
        $tenant = $tenantModel->findByPortalLoginRaw($identifier);

        if (!$tenant || empty($tenant['portal_password']) || !password_verify((string)$password, (string)$tenant['portal_password'])) {
            return ['success' => false, 'message' => t('invalid_cred')];
        }

        if (isset($tenant['portal_enabled']) && (int)$tenant['portal_enabled'] !== 1) {
            return ['success' => false, 'message' => t('portal_disabled_contact')];
        }

        Session::set('tenant_id', (int)$tenant['id']);
        Session::set('tenant_name', $tenant['name']);
        Session::set('tenant_logged_in', true);

        // Regenerate the session id on privilege change to prevent session fixation.
        session_regenerate_id(true);

        // Mark this tenant as online from the moment they sign in.
        if (class_exists('Presence')) {
            Presence::touch(null, 'online', true, true);
        }

        // Persistent "remember me" token: lets the tenant stay signed in across
        // app restarts / WebView cookie loss until they tap Logout. Issued after
        // session_regenerate_id() so it is not affected by the id change.
        $remember = TenantRemember::issue((int)$tenant['id']);
        if ($remember !== '') {
            Session::set('tenant_remember_token', $remember);
        }

        $tenantModel->touchPortalLogin((int)$tenant['id']);

        return ['success' => true, 'message' => t('logged_in_success')];
    }

    /**
     * Restore a tenant session from the "remember me" token when the PHP
     * session cookie is missing or empty. Called once from classes/init.php
     * right after Session::start(); cheap no-op when not needed.
     */
    public static function restoreTenantFromRemember() {
        Session::start();

        // Already signed in to the portal, or an office (admin) session is
        // active in this browser — leave it alone.
        if (Session::get('tenant_logged_in') === true) return false;
        if (Session::get('logged_in') === true) return false;

        $token = TenantRemember::fromCookie();
        if ($token === '') {
            $token = TenantRemember::fromRequest();
        }
        if ($token === '') return false;

        $tenant = TenantRemember::verify($token);
        if (!$tenant) return false;

        // Rebuild the portal session from the token.
        session_regenerate_id(true);
        Session::set('tenant_id', (int)$tenant['id']);
        Session::set('tenant_name', $tenant['name']);
        Session::set('tenant_logged_in', true);
        Session::set('tenant_remember_token', $token);

        // Keep the cookie fresh (sliding expiry).
        TenantRemember::setCookie($token, time() + TenantRemember::lifetime());

        return true;
    }

    /**
     * The current request's remember token, if any (set on login or restore).
     * Exposed to the app as a <meta> tag so it can be kept in localStorage as
     * a fallback for a WebView that dropped its cookie jar.
     */
    public static function tenantRememberToken() {
        Session::start();
        return self::checkTenant() ? (string)Session::get('tenant_remember_token', '') : '';
    }

    /**
     * Check if user is logged in
     */
    public static function check() {
        Session::start();
        return Session::get('logged_in') === true;
    }

    /**
     * Get current user id
     */
    public static function id() {
        Session::start();
        return Session::get('user_id');
    }

    /**
     * Get current user name
     */
    public static function user($key = null) {
        Session::start();
        if ($key) {
            return Session::get($key);
        }
        return [
            'id' => Session::get('user_id'),
            'username' => Session::get('username'),
            'full_name' => Session::get('full_name'),
            'email' => Session::get('email'),
            'role' => Session::get('role', 'landlord')
        ];
    }

    /**
     * Current user's role ('admin' or 'landlord').
     */
    public static function role() {
        Session::start();
        return Session::get('role', 'landlord');
    }

    /**
     * Require an admin session (login + admin role). Landlords are
     * silently sent to the dashboard.
     */
    public static function requireAdmin() {
        self::requireLogin();
        if (self::role() !== 'admin') {
            redirect('dashboard');
            exit;
        }
    }

    /**
     * Require login for a page
     */
    public static function requireLogin() {
        if (!self::check()) {
            redirect('login');
            exit;
        }
    }

    /**
     * Logout current user
     */
    public static function logout() {
        Session::start();
        if (class_exists('Presence')) {
            Presence::clear();
        }
        Session::destroy();
    }

    // ------------------------------------------------------------
    // Tenant portal sessions (separate keys from the admin session,
    // so a tenant can never pass check() / requireLogin()).
    // ------------------------------------------------------------

    /**
     * Is a tenant currently logged in to the portal?
     */
    public static function checkTenant() {
        Session::start();
        return Session::get('tenant_logged_in') === true && (int)Session::get('tenant_id') > 0;
    }

    /**
     * Current portal tenant id (0 when not logged in).
     */
    public static function tenantId() {
        Session::start();
        return self::checkTenant() ? (int)Session::get('tenant_id') : 0;
    }

    /**
     * Current portal tenant display name.
     */
    public static function tenantName() {
        Session::start();
        return (string)Session::get('tenant_name', '');
    }

    /**
     * Require a portal login for a tenant page.
     */
    public static function requireTenantLogin() {
        if (!self::checkTenant()) {
            redirect('tenant-login');
            exit;
        }
    }

    /**
     * Log out of the tenant portal only (an open admin session is kept).
     */
    public static function logoutTenant() {
        Session::start();

        // The tenant is signing out - drop their online status.
        if (class_exists('Presence')) {
            Presence::clear(['type' => 'tenant', 'id' => (int)Session::get('tenant_id', 0)]);
        }

        // Kill the "remember me" token: prefer the session copy, then the
        // cookie, then a token the app explicitly sent.
        $tokens = array_unique(array_filter([
            (string)Session::get('tenant_remember_token', ''),
            TenantRemember::fromCookie(),
            (string)($_POST['remember_token'] ?? ''),
            (string)($_SERVER['HTTP_X_RMS_REMEMBER'] ?? ''),
        ], function ($t) { return TenantRemember::isWellFormed($t); }));
        foreach ($tokens as $t) {
            TenantRemember::revoke($t);
        }
        TenantRemember::clearCookie();

        Session::remove('tenant_id');
        Session::remove('tenant_name');
        Session::remove('tenant_logged_in');
        Session::remove('tenant_remember_token');
    }
}
