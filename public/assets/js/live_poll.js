/*
 * Purpose: The one polling loop for live pages (dashboard, reports, shipment pages, map, ID check).
 * Keeps an open tab cheap: waits `every` ms between checks, doubles the wait up to `max` while
 * nothing changes or the server fails, pauses while the tab is hidden, stops after `idleStop` ms
 * with no input (restarts on the next input), stops for good when the session ends (401/403/419),
 * never has two requests in flight, and spreads tabs apart with ±10 % jitter. Sends If-None-Match
 * so an unchanged answer can be a tiny 304.
 *
 *   const live = LivePoll.start({ url, every: 15000, onData: json => changed ? (refresh(), true) : false });
 *   live.now();  live.stop();
 *
 * onData returns false for "nothing changed" (wait longer) and anything else for "changed" (back to `every`).
 */
(function () {
    'use strict';

    var lastInput = Date.now();
    var waiting = [];   // loops paused for idleness, woken by the next input
    function touched() {
        lastInput = Date.now();
        var wake = waiting; waiting = [];
        wake.forEach(function (fn) { fn(); });
    }
    ['pointerdown', 'keydown', 'scroll', 'touchstart'].forEach(function (type) {
        window.addEventListener(type, touched, { passive: true, capture: true });
    });

    function start(options) {
        var url = options.url;
        var every = options.every || 15000;
        var max = Math.max(options.max || 120000, every);
        var idleStop = options.idleStop || 1800000;
        var onData = options.onData || function () { return false; };
        var extraHeaders = options.headers || {};

        var delay = every, timer = 0, busy = false, stopped = false, etag = null;

        function schedule() {
            clearTimeout(timer);
            if (stopped || document.hidden) return;              // visibilitychange restarts it
            var jitter = delay * (Math.random() * 0.2 - 0.1);
            timer = setTimeout(tick, Math.max(0, delay + jitter));
        }

        function slower() { delay = Math.min(delay * 2, max); }

        function tick() {
            if (stopped || busy) return;
            if (document.hidden) return;
            if (Date.now() - lastInput > idleStop) {               // nobody is looking: wait for input
                waiting.push(function () { if (!stopped) now(); });
                return;
            }
            busy = true;
            var headers = { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' };
            Object.keys(extraHeaders).forEach(function (k) { headers[k] = extraHeaders[k]; });
            if (etag) headers['If-None-Match'] = etag;
            fetch(url, { headers: headers, cache: 'no-store', credentials: 'same-origin' })
                .then(function (res) {
                    if (res.status === 401 || res.status === 403 || res.status === 419) { stopped = true; return; }
                    if (res.headers.get('ETag')) etag = res.headers.get('ETag');
                    if (res.status === 304) { slower(); return; }
                    if (!res.ok) { slower(); return; }
                    return res.json().then(function (json) {
                        if (stopped) return;
                        if (onData(json) === false) slower(); else delay = every;
                    });
                })
                .catch(function () { slower(); })
                .then(function () { busy = false; schedule(); });
        }

        function now() {
            if (stopped || busy) return;
            clearTimeout(timer);
            tick();
        }

        function onVisible() { if (!document.hidden) now(); }
        document.addEventListener('visibilitychange', onVisible);

        schedule();
        return {
            now: now,
            stop: function () {
                stopped = true;
                clearTimeout(timer);
                document.removeEventListener('visibilitychange', onVisible);
            }
        };
    }

    window.LivePoll = { start: start };
})();
