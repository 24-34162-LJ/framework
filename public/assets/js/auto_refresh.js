/*
 * FILE PURPOSE
 * File   : public/assets/js/auto_refresh.js
 * Feature: Shipments
 * Purpose: Reloads an open shipment page when its details change. Uses the shared LivePoll loop
 *          (live_poll.js): every 10 s, slowing to once a minute while nothing changes, paused in a
 *          hidden tab, stopped after 15 min unused (so an unattended page can still sign out) and
 *          when the session ends. Once a change is seen it stops asking the server and only waits,
 *          locally, until nothing is being typed and no dialog is open, then reloads.
 */
(() => {
    'use strict';
    const url = document.currentScript?.dataset.versionUrl;
    if (!url || !window.LivePoll) return;
    let version = null;
    let dirty = false;

    // Typing inside a dialog is covered by the open dialog; forms on the page itself are kept.
    document.addEventListener('input', event => { if (!event.target.closest('dialog')) dirty = true; });
    const busy = () => dirty || document.querySelector('dialog[open]') || document.activeElement?.matches('input, textarea, select');

    const reloadWhenFree = () => {
        if (!busy()) { window.location.reload(); return; }
        setTimeout(reloadWhenFree, 2000);   // local check only: no request
    };

    const poll = LivePoll.start({
        url,
        every: 10000,
        max: 60000,
        idleStop: 15 * 60000,
        onData: data => {
            if (!data?.version) return false;
            if (version === null) { version = data.version; return false; }
            if (version === data.version) return false;
            poll.stop();
            reloadWhenFree();
            return true;
        },
    });
    poll.now();   // learn the current version straight away
})();
