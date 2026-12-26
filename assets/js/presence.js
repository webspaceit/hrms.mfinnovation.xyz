/* ============================================================
   Presence heartbeat - keeps the "Active Users" dashboard widget
   and the signed-in user's online status current.

   - Pings ajax/presence_ping.php every 45s while the tab is visible.
   - Sends status=away when the tab/app goes to the background.
   - On the admin dashboard the response refreshes the widget list.
   ============================================================ */
(function () {
    'use strict';

    if (typeof BASE_URL === 'undefined' || typeof CSRF_TOKEN === 'undefined') {
        return;
    }

    var token = CSRF_TOKEN;
    var endpoint = BASE_URL + 'ajax/presence_ping.php';
    var intervalMs = 45000;
    var timer = null;
    var page = (typeof window.PRESENCE_PAGE === 'string') ? window.PRESENCE_PAGE : '';

    function isNativeApp() {
        try {
            return !!(window.Capacitor
                && typeof window.Capacitor.isNativePlatform === 'function'
                && window.Capacitor.isNativePlatform());
        } catch (e) {
            return false;
        }
    }

    function clientType() {
        return isNativeApp() ? 'app' : 'web';
    }

    function updateWidget(res) {
        if (!res || typeof res.html !== 'string') return;
        var list = document.getElementById('presenceList');
        if (list) list.innerHTML = res.html;
        var onlineEl = document.getElementById('presenceOnlineCount');
        var awayEl = document.getElementById('presenceAwayCount');
        if (onlineEl && typeof res.online_text === 'string') onlineEl.textContent = res.online_text;
        if (awayEl && typeof res.away_text === 'string') awayEl.textContent = res.away_text;
    }

    function ping(status) {
        var params = new URLSearchParams();
        params.set('csrf_token', token);
        params.set('status', status);
        if (page) params.set('page', page);
        params.set('client', clientType());

        return fetch(endpoint, {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: params.toString()
        }).then(function (r) {
            return r.json();
        }).then(function (res) {
            // csrf_require() hands back a fresh token when the old one expired.
            if (res && res.csrf && typeof res.token === 'string') token = res.token;
            if (res && res.success) updateWidget(res);
            return res;
        }).catch(function () {
            return null;
        });
    }

    function sendAwayBeacon() {
        try {
            var data = new FormData();
            data.append('csrf_token', token);
            data.append('status', 'away');
            data.append('client', clientType());
            if (page) data.append('page', page);
            navigator.sendBeacon(endpoint, data);
        } catch (e) {
            /* ignore - the server ages the status out on its own */
        }
    }

    function start() {
        stop();
        timer = window.setInterval(function () {
            if (document.visibilityState === 'visible') ping('online');
        }, intervalMs);
    }

    function stop() {
        if (timer) {
            window.clearInterval(timer);
            timer = null;
        }
    }

    document.addEventListener('visibilitychange', function () {
        if (document.visibilityState === 'hidden') {
            stop();
            sendAwayBeacon();
        } else {
            ping('online');
            start();
        }
    });

    window.addEventListener('pagehide', function () {
        stop();
        sendAwayBeacon();
    });

    window.addEventListener('pageshow', function (event) {
        if (event.persisted) {
            ping('online');
            start();
        }
    });

    if (document.visibilityState === 'visible') {
        start();
    }
})();
