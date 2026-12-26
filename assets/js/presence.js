/* ============================================================
   Presence heartbeat + live "Active Users" widget.

   - Heartbeat: pings ajax/presence_ping.php (action=ping) every 45s
     while the tab is visible, and sends status=away when the tab/app
     goes to the background.
   - Live widget: on the admin dashboard, refreshes the Active Users
     list every 5s with a read-only action=list request (no presence
     write), plus immediately when the tab becomes visible again.
   ============================================================ */
(function () {
    'use strict';

    if (typeof BASE_URL === 'undefined' || typeof CSRF_TOKEN === 'undefined') {
        return;
    }

    var token = CSRF_TOKEN;
    var endpoint = BASE_URL + 'ajax/presence_ping.php';
    var heartbeatMs = 45000;   // presence ping
    var widgetMs = 5000;       // live list refresh (admin dashboard only)
    var heartbeatTimer = null;
    var widgetTimer = null;
    var page = (typeof window.PRESENCE_PAGE === 'string') ? window.PRESENCE_PAGE : '';
    var widget = document.getElementById('presenceList');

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
        if (widget) widget.innerHTML = res.html;
        var onlineEl = document.getElementById('presenceOnlineCount');
        var awayEl = document.getElementById('presenceAwayCount');
        if (onlineEl && typeof res.online_text === 'string') onlineEl.textContent = res.online_text;
        if (awayEl && typeof res.away_text === 'string') awayEl.textContent = res.away_text;
    }

    function post(params) {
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

    function ping(status) {
        var params = new URLSearchParams();
        params.set('csrf_token', token);
        params.set('action', 'ping');
        params.set('status', status);
        if (page) params.set('page', page);
        params.set('client', clientType());
        return post(params);
    }

    function refreshWidget() {
        if (!widget || document.visibilityState !== 'visible') return;
        var params = new URLSearchParams();
        params.set('csrf_token', token);
        params.set('action', 'list');
        post(params);
    }

    function sendAwayBeacon() {
        try {
            var data = new FormData();
            data.append('csrf_token', token);
            data.append('action', 'ping');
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
        heartbeatTimer = window.setInterval(function () {
            if (document.visibilityState === 'visible') ping('online');
        }, heartbeatMs);

        if (widget) {
            widgetTimer = window.setInterval(function () {
                refreshWidget();
            }, widgetMs);
        }
    }

    function stop() {
        if (heartbeatTimer) {
            window.clearInterval(heartbeatTimer);
            heartbeatTimer = null;
        }
        if (widgetTimer) {
            window.clearInterval(widgetTimer);
            widgetTimer = null;
        }
    }

    document.addEventListener('visibilitychange', function () {
        if (document.visibilityState === 'hidden') {
            stop();
            sendAwayBeacon();
        } else {
            ping('online');
            refreshWidget();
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
            refreshWidget();
            start();
        }
    });

    if (document.visibilityState === 'visible') {
        start();
    }
})();
