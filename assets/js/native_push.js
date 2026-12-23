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
})();
