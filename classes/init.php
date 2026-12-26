<?php
// ============================================================
// Initialize application - loaded at the start of every page
// ============================================================

// Never cache per-user pages (avoids stale language / stale data)
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Expires: 0');

// Load configuration
require_once __DIR__ . '/../config/config.php';

// ============================================================
// Application defaults
// ------------------------------------------------------------
// Everything the app needs beyond the three server-specific values
// (DB_HOST, DB_USER, DB_PASS, DB_NAME) and BASE_URL.
//
// These live here, in a file that already existed and is therefore
// reliably overwritten on every update, rather than in a new file or
// in config/config.php. Both of those have caused a full-site outage:
// config.php is the one file a site owner keeps, so constants added
// later never reached an existing install (the payments page died with
// "Undefined constant NOTE_FONT_CHOICES"), and a brand new file was
// silently skipped by an upload that only replaced existing ones.
//
// Every define() is guarded, so a value in config/config.php always
// wins and an older config keeps working untouched.
// ============================================================

// Database table prefix. MUST match the table names created by
// database.sql / install.php.
if (!defined('DB_PREFIX')) {
    define('DB_PREFIX', 'wsit_');
}

// Session cookie name
if (!defined('SESSION_NAME')) {
    define('SESSION_NAME', 'rms_session');
}

// How long a login stays valid without being used (seconds): 30 days.
// The server's default session.gc_maxlifetime is only 24 minutes (1440s),
// so a signed-in tenant who left the app alone for half an hour was
// logged out on the next launch. Used as the session cookie lifetime
// (so the browser/Android WebView keeps the cookie across restarts) and
// as the session data lifetime.
if (!defined('SESSION_LIFETIME')) {
    define('SESSION_LIFETIME', 60 * 60 * 24 * 30);
}

// How long the tenant portal "remember me" token stays valid (seconds).
// This is the safety net for the login: the Android WebView can lose its
// cookies (app update, data clear, process kill) even though the session
// cookie has a 30-day lifetime. A long-lived token in the app's own storage
// (localStorage, plus a cookie for browsers) silently re-opens the tenant's
// session until they tap Logout.
if (!defined('TENANT_REMEMBER_LIFETIME')) {
    define('TENANT_REMEMBER_LIFETIME', 60 * 60 * 24 * 180);
}

// Name of the "remember me" cookie (non-session, HttpOnly).
if (!defined('TENANT_REMEMBER_COOKIE')) {
    define('TENANT_REMEMBER_COOKIE', 'rms_tenant_remember');
}

// Application settings
if (!defined('SITE_NAME')) {
    define('SITE_NAME', 'Rent Management System');
}
if (!defined('CURRENCY')) {
    define('CURRENCY', '৳');
}

// Default language ('bn' or 'en')
if (!defined('DEFAULT_LANG')) {
    define('DEFAULT_LANG', 'bn');
}

// Security settings
if (!defined('CSRF_TOKEN_NAME')) {
    define('CSRF_TOKEN_NAME', 'csrf_token');
}
if (!defined('CSRF_TOKEN_EXPIRY')) {
    define('CSRF_TOKEN_EXPIRY', 3600); // 1 hour
}

// Upload settings
if (!defined('MAX_UPLOAD_SIZE')) {
    define('MAX_UPLOAD_SIZE', 20971520); // 20 MB
}
if (!defined('MAX_IMAGE_DIM')) {
    define('MAX_IMAGE_DIM', 1600); // compress images taller/wider than this
}

// Ghostscript path for PDF compression. '' = disabled: uploads keep
// their original size, which is the right default on shared hosting
// where exec() is usually off. Set a real path in config.php if your
// server has Ghostscript installed.
if (!defined('GS_PATH')) {
    define('GS_PATH', '');
}

// Note font choices for the payment receipt note block, as
// [css font-family => label shown in the dropdown]. The value is
// written into a style attribute, so the list is fixed and validated
// on save (ajax/payment_save.php, ajax/payment_update.php).
// Do not add user-supplied values here.
if (!defined('NOTE_FONT_CHOICES')) {
    define('NOTE_FONT_CHOICES', [
        "'Noto Serif Bengali', serif" => 'Noto Serif Bengali',
        'serif'      => 'Serif',
        'sans-serif' => 'Sans-serif',
        'monospace'  => 'Monospace',
        'cursive'    => 'Cursive',
    ]);
}

// Load all classes
require_once __DIR__ . '/Database.php';
require_once __DIR__ . '/Session.php';
require_once __DIR__ . '/Lang.php';
require_once __DIR__ . '/Helpers.php';
require_once __DIR__ . '/Auth.php';
require_once __DIR__ . '/Presence.php';
require_once __DIR__ . '/BaseModel.php';
require_once __DIR__ . '/User.php';
require_once __DIR__ . '/Building.php';
require_once __DIR__ . '/Flat.php';
require_once __DIR__ . '/Tenant.php';
require_once __DIR__ . '/Lease.php';
require_once __DIR__ . '/Payment.php';
require_once __DIR__ . '/Expense.php';
require_once __DIR__ . '/Invoice.php';
require_once __DIR__ . '/LeaseSettlement.php';
require_once __DIR__ . '/Mailer.php';
require_once __DIR__ . '/SmsSender.php';
require_once __DIR__ . '/WhatsAppSender.php';
require_once __DIR__ . '/WebPush.php';
require_once __DIR__ . '/PushSubscription.php';
require_once __DIR__ . '/PushDevice.php';
require_once __DIR__ . '/TenantRemember.php';
require_once __DIR__ . '/Fcm.php';
require_once __DIR__ . '/Reminder.php';

// Start session
Session::start();

// Remembered tenant login: when the session cookie is gone (Android WebView
// dropped it, the app was updated or restarted) but a valid "remember me"
// token from an earlier login is present, quietly sign the tenant back in.
// This runs before Lang::init() so the tenant language scope is correct.
// Never on the logout route (or an explicit logout would be undone).
$rmsSkipRestore = false;
$rmsPathSource = (string)($_SERVER['REQUEST_URI'] ?? '');
if (isset($_GET['url'])) $rmsPathSource .= '/' . (string)$_GET['url'];
$rmsSkipRestore = (bool)preg_match('~(?:^|/)tenant-logout(?:/|$)~', $rmsPathSource);
if (!$rmsSkipRestore) {
    Auth::restoreTenantFromRemember();
}
unset($rmsPathSource, $rmsSkipRestore);

// Initialize language
Lang::init();

// Per-request language override from URL (?lang=bn) - shareable links
if (isset($_GET['lang'])) {
    Lang::override($_GET['lang']);
}

// Presence: mark the signed-in staff user / portal tenant as active on this
// page. Only known page routes are recorded; AJAX and asset requests keep the
// page that is already stored. Throttled inside Presence::touch().
$rmsPresencePage = '';
if (isset($_GET['r'])) {
    $rmsPresencePage = (string)$_GET['r'];
} elseif (!empty($_SERVER['PHP_SELF'])) {
    $rmsPresencePage = basename((string)$_SERVER['PHP_SELF'], '.php');
}
Presence::touch($rmsPresencePage);
unset($rmsPresencePage);

// Auto-expire leases
$leaseModel = new Lease();
$leaseModel->checkExpired();
