/*
 * FILE PURPOSE
 * File   : public/assets/js/auto_refresh.js
 * Feature: Shipments
 * Purpose: Reloads an open shipment page when its details change. Waits while a dialog is open or
 *          something is being typed, and stops checking when the tab is hidden or unused, so an
 *          unattended page can still sign out.
 */
(() => {
    'use strict';
    const url = document.currentScript?.dataset.versionUrl;
    if (!url) return;
    const EVERY = 10000;
    const IDLE = 15 * 60000;
    let version = null;
    let lastUse = Date.now();
    let changed = false;
    let dirty = false;
    let checking = false;

    ['pointerdown', 'keydown', 'wheel', 'touchstart'].forEach(type =>
        document.addEventListener(type, () => { lastUse = Date.now(); }, { passive: true }));
    // Typing inside a dialog is covered by the open dialog; forms on the page itself are kept.
    document.addEventListener('input', event => { if (!event.target.closest('dialog')) dirty = true; });

    const busy = () => dirty || document.querySelector('dialog[open]') || document.activeElement?.matches('input, textarea, select');

    const check = async () => {
        if (checking || document.hidden || Date.now() - lastUse > IDLE) return;
        if (!changed) {
            checking = true;
            try {
                const response = await fetch(url, { headers: { Accept: 'application/json' }, cache: 'no-store' });
                const data = response.ok ? await response.json() : null;
                if (data?.version) {
                    if (version === null) version = data.version;
                    else if (version !== data.version) changed = true;
                }
            } catch { /* offline: try again next time */ } finally { checking = false; }
        }
        if (changed && !busy()) window.location.reload();
    };
    check();
    setInterval(check, EVERY);
    document.addEventListener('visibilitychange', check);
})();
