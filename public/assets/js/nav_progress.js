/*
 * Purpose: A thin bar at the top of the screen while the next page loads, shown only when the
 * load takes longer than 300 ms (fast pages never flash it). Starts on a same-site link click or
 * a GET form submit that no script cancelled; finishes when the page leaves; cleared when the page
 * comes back from the back/forward cache. Animates transform only. Carries its own style so it
 * works in the app layout and the driver layout alike.
 * Test hook: window.__navProgress = { start(), done() }.
 */
(function () {
    'use strict';

    var DELAY = 300;          // don't show for fast loads
    var GIVE_UP = 10000;      // a download or a link the server answered with a file: page stays, hide
    var bar = null, timer = 0, giveUp = 0;

    function ensure() {
        if (bar) return bar;
        var style = document.createElement('style');
        style.textContent =
            '#navProgress{position:fixed;top:0;left:0;right:0;height:3px;z-index:2147483000;pointer-events:none;' +
            'background:var(--color-primary,#395886);box-shadow:0 1px 0 rgba(255,255,255,.75);transform-origin:0 50%;transform:scaleX(0);opacity:0;' +
            'transition:opacity var(--m-base,200ms) ease}' +
            '#navProgress.is-on{opacity:1;transform:scaleX(.9);transition:transform 8s cubic-bezier(.1,.7,.2,1),opacity var(--m-fast,120ms) ease}' +
            '#navProgress.is-done{opacity:0;transform:scaleX(1);transition:transform var(--m-fast,120ms) ease,opacity var(--m-base,200ms) ease var(--m-fast,120ms)}' +
            '@media (prefers-reduced-motion:reduce){#navProgress,#navProgress.is-on,#navProgress.is-done{transition:none}#navProgress.is-on{transform:scaleX(1)}}';
        document.head.appendChild(style);
        bar = document.createElement('div');
        bar.id = 'navProgress';
        bar.setAttribute('role', 'progressbar');
        bar.setAttribute('aria-label', (window.t || String)('Loading page'));
        document.body.appendChild(bar);
        return bar;
    }

    function show() {
        var el = ensure();
        el.classList.remove('is-done');
        void el.offsetWidth;               // restart the trickle from 0
        el.classList.add('is-on');
        clearTimeout(giveUp);
        giveUp = setTimeout(reset, GIVE_UP);
    }

    function reset() {
        clearTimeout(timer); clearTimeout(giveUp);
        if (bar) bar.classList.remove('is-on', 'is-done');
    }

    function done() {
        clearTimeout(timer); clearTimeout(giveUp);
        if (bar && bar.classList.contains('is-on')) {
            bar.classList.add('is-done');
            bar.classList.remove('is-on');
        }
    }

    // Wait DELAY ms, then show unless a script cancelled the navigation meanwhile.
    function later(event) {
        clearTimeout(timer);
        timer = setTimeout(function () {
            if (!event || !event.defaultPrevented) show();
        }, DELAY);
    }

    function isPageLink(a, event) {
        if (event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return false;
        if (a.hasAttribute('download') || a.hasAttribute('data-export') || a.hasAttribute('data-no-progress')) return false;
        if (a.target && a.target !== '_self') return false;
        var href = a.getAttribute('href') || '';
        if (!href || href.charAt(0) === '#' || /^(javascript|mailto|tel):/i.test(href)) return false;
        var url = new URL(a.href, location.href);
        if (url.origin !== location.origin) return false;
        if (url.pathname === location.pathname && url.search === location.search && url.hash) return false;
        if (/[?&]export=/.test(url.search)) return false;       // CSV downloads keep the page
        return true;
    }

    document.addEventListener('click', function (event) {
        var a = event.target.closest && event.target.closest('a[href]');
        if (a && isPageLink(a, event)) later(event);
    });

    document.addEventListener('submit', function (event) {
        var form = event.target;
        if (!(form instanceof HTMLFormElement)) return;
        if (form.target && form.target !== '_self') return;
        if (form.hasAttribute('data-no-progress')) return;
        if ((form.getAttribute('method') || 'get').toLowerCase() !== 'get') return;   // POST: busy button shows it
        later(event);
    });

    window.addEventListener('pagehide', done);
    window.addEventListener('pageshow', function (event) { if (event.persisted) reset(); });

    window.__navProgress = { start: function () { later(null); }, done: done };
})();
