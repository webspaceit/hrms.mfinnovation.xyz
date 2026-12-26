/* ============================================================
   Android app push bridge (Capacitor shell in mobile/).

   Runs only inside the native app: window.Capacitor.isNativePlatform()
   is false in every browser, so the PWA / Web Push path is untouched.

   Flow:
     1. app loads the live PHP site -> this script sees the native
        runtime and asks for notification permission
     2. Capacitor PushNotifications returns an FCM registration token
     3. the token is POSTed to ajax/push_device_register.php with
        the logged-in tenant's CSRF token
     4. tapping a notification opens its url (in-app navigation)
   ============================================================ */
(function () {
    'use strict';

    var Cap = window.Capacitor;
    if (!Cap || typeof Cap.isNativePlatform !== 'function' || !Cap.isNativePlatform()) {
        return;
    }

    var Push = Cap.Plugins && Cap.Plugins.PushNotifications;
    if (!Push) return;

    var BASE = window.RMS_PWA_BASE || '/';
    var TOKEN_KEY = 'rms_fcm_token';

    function csrf() {
        var meta = document.querySelector('meta[name="csrf-token"]');
        return meta ? meta.getAttribute('content') : '';
    }

    function post(path, fields) {
        var fd = new FormData();
        fd.append('csrf_token', csrf());
        Object.keys(fields).forEach(function (k) { fd.append(k, fields[k]); });
        return fetch(BASE + path, {
            method: 'POST',
            credentials: 'same-origin',
            body: fd
        }).then(function (r) { return r.json().catch(function () { return {}; }); });
    }

    function registerToken(token) {
        if (!token) return;
        try { localStorage.setItem(TOKEN_KEY, token); } catch (e) { /* private mode */ }
        // Only tenants can own push devices; admins have no reminder inbox.
        if (!document.querySelector('meta[name="rms-tenant-session"]')) return;
        post('ajax/push_device_register.php', {
            token: token,
            platform: 'android',
            device: navigator.userAgent
        }).catch(function () { /* retried on next launch */ });
    }

    function unregisterToken() {
        var token = null;
        try { token = localStorage.getItem(TOKEN_KEY); } catch (e) { /* ignore */ }
        if (!token) return;
        post('ajax/push_device_unregister.php', { token: token }).catch(function () {});
    }

    function navigate(url) {
        if (!url) return;
        try {
            var u = new URL(url, location.origin);
            if (u.origin === location.origin) location.href = u.toString();
        } catch (e) { /* ignore malformed */ }
    }

    // ---- event wiring (must be attached before register()) ----
    Push.addListener('registration', function (token) {
        registerToken(token && token.value);
    });

    Push.addListener('registrationError', function (err) {
        if (window.console) console.warn('RMS push registration error', err);
    });

    Push.addListener('pushNotificationReceived', function (notification) {
        // Foreground: Capacitor shows the system notification itself via
        // presentationOptions; nothing else to do here.
    });

    Push.addListener('pushNotificationActionPerformed', function (action) {
        var data = (action && action.notification && action.notification.data) || {};
        if (data.url) navigate(data.url);
    });

    // ---- permission + registration ----
    function start() {
        Push.checkPermissions().then(function (perm) {
            if (perm.receive === 'granted') return perm;
            return Push.requestPermissions();
        }).then(function (perm) {
            if (perm.receive === 'granted') {
                return Push.register();
            }
            return null;
        }).catch(function (err) {
            if (window.console) console.warn('RMS push setup failed', err);
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', start);
    } else {
        start();
    }

    // Expose for the tenant portal's "turn off reminders" toggle.
    window.RMSNativePush = {
        unregister: unregisterToken,
        register: function () { return Push.register(); }
    };

    // ---- keep the last visited page ----
    // Capacitor always loads server.url (the site root) when the app comes
    // back from the background. On the site root a signed-in tenant is
    // redirected to the dashboard, so every time the user tapped the app icon
    // they lost the page they were on; and if that redirect happened to miss
    // the session they landed on the public landing page instead.
    // Remember where they stopped, and when the app starts at the root, go
    // back there. Only for the same origin and only for internal pages.
    var LAST_PAGE_KEY = 'rms_last_page';
    var ROOT_PATH = (function () {
        try { return new URL(BASE, location.origin).pathname; } catch (e) { return '/'; }
    })();

    function isRootPath(pathname) {
        return pathname === ROOT_PATH || pathname === ROOT_PATH.replace(/\/$/, '') + '/index.php';
    }

    function rememberPage() {
        if (!location.pathname || location.pathname.indexOf('/ajax/') !== -1) return;
        if (isRootPath(location.pathname)) return;
        try {
            localStorage.setItem(LAST_PAGE_KEY, location.href);
        } catch (e) { /* private mode */ }
    }

    function restorePage() {
        if (!isRootPath(location.pathname) || location.search) return;
        var saved = null;
        try { saved = localStorage.getItem(LAST_PAGE_KEY); } catch (e) { /* ignore */ }
        if (!saved) return;
        try {
            var u = new URL(saved, location.origin);
            if (u.origin !== location.origin || isRootPath(u.pathname)) return;
            // Never bounce to a logout URL that might have been stored.
            if (/tenant-logout|logout/i.test(u.pathname)) return;
            location.replace(u.toString());
        } catch (e) { /* ignore malformed */ }
    }

    // ---- persistent tenant login (remember me) ----
    // The Android WebView can lose its cookie jar (app update, data clear,
    // process kill). The server keeps a "remember me" token for the tenant
    // and prints it in <meta name="rms-tenant-remember">; we keep a copy in
    // localStorage. If the site ever shows a signed-out page while a token
    // is stored, we silently re-open the session via ajax/tenant_remember.php
    // and go back to the page the user wanted. The token is only removed
    // when the user taps Logout (the server revokes it and redirects with
    // ?remember=cleared, which drops the localStorage copy here) or when it
    // expires.
    var REMEMBER_KEY = 'rms_tenant_remember';

    function storedRemember() {
        try { return localStorage.getItem(REMEMBER_KEY) || ''; } catch (e) { return ''; }
    }

    function saveRemember() {
        var meta = document.querySelector('meta[name="rms-tenant-remember"]');
        var t = meta ? meta.getAttribute('content') : '';
        if (t && /^[a-f0-9]{64}$/.test(t)) {
            try { localStorage.setItem(REMEMBER_KEY, t); } catch (e) { /* private mode */ }
        }
    }

    function forgetRemember() {
        try { localStorage.removeItem(REMEMBER_KEY); } catch (e) { /* ignore */ }
    }

    function isLogoutPath(pathname) {
        return /tenant-logout|\/logout/i.test(pathname || '');
    }

    function isLoginPath(pathname) {
        return /tenant-login/i.test(pathname || '');
    }

    function clearRememberOnLogout() {
        // When the tenant taps Logout the server has already revoked the
        // token (Auth::logoutTenant) and cleared the cookie. Drop the copy in
        // localStorage too so the next launch doesn't try to restore it, and
        // tell the server to forget it as a belt-and-braces measure.
        try {
            var u = new URL(location.href);
            if (u.searchParams.get('remember') !== 'cleared') return;
            var t = storedRemember();
            forgetRemember();
            if (t && /^[a-f0-9]{64}$/.test(t)) {
                var fd = new FormData();
                fd.append('remember_token', t);
                fetch(BASE + 'ajax/tenant_remember_revoke.php', {
                    method: 'POST',
                    credentials: 'same-origin',
                    body: fd
                }).catch(function () {});
            }
            try { sessionStorage.removeItem('rms_restore_tried'); } catch (e) { /* ignore */ }
            u.searchParams.delete('remember');
            history.replaceState(null, '', u.toString());
        } catch (e) { /* ignore */ }
    }

    function tryRestore() {
        var t = storedRemember();
        if (!t) return;
        // Never try to restore while on the logout URL.
        if (isLogoutPath(location.pathname)) return;
        // Only act when the page is not showing a signed-in tenant session.
        if (document.querySelector('meta[name="rms-tenant-session"]')) return;
        // Avoid loops within the same app run: one attempt per token.
        try {
            if (sessionStorage.getItem('rms_restore_tried') === t) return;
            sessionStorage.setItem('rms_restore_tried', t);
        } catch (e) { /* ignore */ }

        var fd = new FormData();
        fd.append('remember_token', t);
        fetch(BASE + 'ajax/tenant_remember.php', {
            method: 'POST',
            credentials: 'same-origin',
            body: fd
        }).then(function (r) { return r.json().catch(function () { return {}; }); })
          .then(function (data) {
              if (!data || !data.success) {
                  // Token rejected (expired / revoked / password changed): forget it.
                  forgetRemember();
                  return;
              }
              // Session is back. Go back to the page the user was on, or to
              // the dashboard when we landed on a login / public page.
              var target = null;
              try { target = localStorage.getItem(LAST_PAGE_KEY); } catch (e) { /* ignore */ }
              var onLogin = isLoginPath(location.pathname);
              if (onLogin || isRootPath(location.pathname)) {
                  if (target && !isLoginPath(target) && !isLogoutPath(target)) {
                      location.replace(target);
                  } else {
                      location.replace(data.redirect || (BASE + 'tenant-dashboard'));
                  }
              } else {
                  location.reload();
              }
          })
          .catch(function () { /* offline: try again next launch */ });
    }

    clearRememberOnLogout();
    saveRemember();
    tryRestore();

    restorePage();
    rememberPage();
    document.addEventListener('visibilitychange', function () {
        if (document.visibilityState === 'visible') rememberPage();
    });
})();
