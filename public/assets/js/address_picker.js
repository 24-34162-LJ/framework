/*
 * FILE PURPOSE
 * File   : public/assets/js/address_picker.js
 * Feature: Client delivery addresses
 * Purpose: The delivery-address dialog: a small map built from OpenStreetMap tiles (no library, no
 *          key). Drag to move, wheel or +/- to zoom, click or tap to drop the pin. "Find address on
 *          map" looks the typed address up (OpenStreetMap Nominatim); "Use my current location" uses
 *          the phone's GPS. The pin is saved in the hidden lat / lng fields and is required.
 */
(() => {
    'use strict';
    // The dialog may be on the page twice (My Profile + the required popup): set up once.
    if (window.__astraAddressPicker) return;
    window.__astraAddressPicker = true;
    const TILE = 256;
    const PH = { lat: 12.8797, lng: 121.774, zoom: 5 };
    const t = (s) => (window.AstraI18n?.t ? window.AstraI18n.t(s) : s);

    // Web Mercator: lat/lng <-> world pixels at a zoom level
    const project = (lat, lng, z) => {
        const s = TILE * 2 ** z;
        const sin = Math.sin((lat * Math.PI) / 180);
        return { x: ((lng + 180) / 360) * s, y: (0.5 - Math.log((1 + sin) / (1 - sin)) / (4 * Math.PI)) * s };
    };
    const unproject = (x, y, z) => {
        const s = TILE * 2 ** z;
        const lng = (x / s) * 360 - 180;
        const n = Math.PI - (2 * Math.PI * y) / s;
        return { lat: (180 / Math.PI) * Math.atan(0.5 * (Math.exp(n) - Math.exp(-n))), lng };
    };

    function setupMap(dialog) {
        const box = dialog.querySelector('[data-pin-map]');
        const tiles = box.querySelector('[data-tiles]');
        const pin = box.querySelector('[data-pin]');
        const latField = dialog.querySelector('[data-lat]');
        const lngField = dialog.querySelector('[data-lng]');
        const note = dialog.querySelector('[data-map-note]');
        const view = { lat: PH.lat, lng: PH.lng, zoom: PH.zoom };

        const marker = () => {
            const lat = parseFloat(latField.value);
            const lng = parseFloat(lngField.value);
            return Number.isFinite(lat) && Number.isFinite(lng) ? { lat, lng } : null;
        };

        function render() {
            const w = box.clientWidth;
            const h = box.clientHeight;
            if (!w || !h) return;
            const c = project(view.lat, view.lng, view.zoom);
            const left = c.x - w / 2;
            const top = c.y - h / 2;
            const n = 2 ** view.zoom;
            const frag = document.createDocumentFragment();
            for (let tx = Math.floor(left / TILE); tx <= Math.floor((left + w) / TILE); tx++) {
                for (let ty = Math.floor(top / TILE); ty <= Math.floor((top + h) / TILE); ty++) {
                    if (ty < 0 || ty >= n) continue;
                    const img = document.createElement('img');
                    img.alt = '';
                    img.draggable = false;
                    img.src = `https://tile.openstreetmap.org/${view.zoom}/${((tx % n) + n) % n}/${ty}.png`;
                    img.style.left = `${Math.round(tx * TILE - left)}px`;
                    img.style.top = `${Math.round(ty * TILE - top)}px`;
                    frag.appendChild(img);
                }
            }
            tiles.replaceChildren(frag);
            const m = marker();
            pin.hidden = !m;
            if (m) {
                const p = project(m.lat, m.lng, view.zoom);
                pin.style.left = `${p.x - left}px`;
                pin.style.top = `${p.y - top}px`;
            }
        }

        const coords = dialog.querySelector('[data-map-coords]');
        const showCoords = () => {
            const m = marker();
            if (coords) coords.textContent = m ? `${t('Pin')}: ${m.lat.toFixed(6)}, ${m.lng.toFixed(6)}` : '';
        };

        // Reverse lookup: the address at the pin fills the address fields. A field the client
        // typed in is kept; a field filled from an earlier pin is replaced.
        const form = dialog.querySelector('form');
        const field = (name) => form.elements.namedItem(name);
        ['house_no', 'street', 'place'].forEach((n) => field(n)?.addEventListener('input', () => { delete field(n).dataset.fromPin; }));
        let lookup = 0;
        const fillFromPin = async (lat, lng) => {
            const mine = ++lookup;
            try {
                const url = `https://nominatim.openstreetmap.org/reverse?format=jsonv2&zoom=18&addressdetails=1&lat=${lat}&lon=${lng}`;
                const row = await (await fetch(url, { headers: { 'Accept-Language': 'en' } })).json();
                if (mine !== lookup || !row?.address) return;
                const a = row.address;
                const barangay = a.quarter || a.village || a.suburb || a.neighbourhood || a.hamlet || '';
                const town = a.city || a.town || a.municipality || a.city_district || '';
                const province = a.province || a.state || a.county || '';
                const place = [barangay && !/^(brgy|barangay)\b/i.test(barangay) ? `Brgy. ${barangay}` : barangay, town, province]
                    .filter((p, i, all) => p && all.indexOf(p) === i).join(', ');
                const values = { house_no: a.house_number || '', street: a.road || '', place };
                let filled = 0;
                Object.entries(values).forEach(([name, value]) => {
                    const input = field(name);
                    if (!input || !value || (input.value.trim() && !input.dataset.fromPin)) return;
                    input.value = value;
                    input.dataset.fromPin = '1';
                    filled++;
                });
                note.textContent = filled
                    ? t('Address filled in from the pin. Check it and add the house or lot number if needed.')
                    : t('Pin placed. Your typed address was kept.');
            } catch {
                if (mine === lookup) note.textContent = t('Pin placed. Type the address if it was not filled in.');
            }
        };

        const setPin = (lat, lng, message) => {
            latField.value = lat.toFixed(7);
            lngField.value = lng.toFixed(7);
            box.classList.remove('is-invalid');
            note.textContent = message || t('Pin placed. Looking up the address…');
            render();
            showCoords();
            fillFromPin(lat, lng);
        };
        const centre = (lat, lng, zoom) => { view.lat = lat; view.lng = lng; view.zoom = zoom; render(); };
        const zoomBy = (delta) => { view.zoom = Math.max(5, Math.min(19, view.zoom + delta)); render(); };

        // Drag to pan; a click without dragging drops the pin
        let drag = null;
        box.addEventListener('pointerdown', (e) => {
            if (e.target.closest('button, a')) return;
            drag = { x: e.clientX, y: e.clientY, c: project(view.lat, view.lng, view.zoom), moved: false };
            box.setPointerCapture(e.pointerId);
        });
        box.addEventListener('pointermove', (e) => {
            if (!drag) return;
            const dx = e.clientX - drag.x;
            const dy = e.clientY - drag.y;
            if (Math.abs(dx) + Math.abs(dy) > 4) drag.moved = true;
            if (drag.moved) {
                const p = unproject(drag.c.x - dx, drag.c.y - dy, view.zoom);
                view.lat = Math.max(-85, Math.min(85, p.lat));
                view.lng = p.lng;
                render();
            }
        });
        box.addEventListener('pointerup', (e) => {
            if (!drag) return;
            const moved = drag.moved;
            drag = null;
            if (moved) return;
            const r = box.getBoundingClientRect();
            const c = project(view.lat, view.lng, view.zoom);
            const p = unproject(c.x - r.width / 2 + (e.clientX - r.left), c.y - r.height / 2 + (e.clientY - r.top), view.zoom);
            setPin(p.lat, p.lng, view.zoom < 15 ? t('Pin placed. Zoom in to check it is on the right gate.') : null);
        });
        box.addEventListener('wheel', (e) => { e.preventDefault(); zoomBy(e.deltaY < 0 ? 1 : -1); }, { passive: false });
        box.querySelectorAll('[data-zoom]').forEach((b) => b.addEventListener('click', () => zoomBy(Number(b.dataset.zoom))));
        box.addEventListener('keydown', (e) => {
            const step = { ArrowUp: [0, -60], ArrowDown: [0, 60], ArrowLeft: [-60, 0], ArrowRight: [60, 0] }[e.key];
            if (step) {
                e.preventDefault();
                const c = project(view.lat, view.lng, view.zoom);
                const p = unproject(c.x + step[0], c.y + step[1], view.zoom);
                centre(p.lat, p.lng, view.zoom);
            } else if (e.key === '+' || e.key === '=') zoomBy(1);
            else if (e.key === '-') zoomBy(-1);
            else if (e.key === 'Enter') {
                setPin(view.lat, view.lng);
            }
        });

        // Find the typed address (OpenStreetMap Nominatim, Philippines only)
        dialog.querySelector('[data-map-find]').addEventListener('click', async () => {
            const parts = ['street', 'place'].map((n) => field(n).value.trim()).filter(Boolean);
            if (!parts.length) { note.textContent = t('Type the barangay and town first.'); field('place').focus(); return; }
            note.textContent = t('Looking for the address…');
            const queries = [parts.join(', '), field('place').value.trim()];
            for (const q of queries) {
                try {
                    const url = 'https://nominatim.openstreetmap.org/search?format=jsonv2&limit=1&countrycodes=ph&q=' + encodeURIComponent(q);
                    const rows = await (await fetch(url, { headers: { 'Accept-Language': 'en' } })).json();
                    if (rows[0]) {
                        centre(parseFloat(rows[0].lat), parseFloat(rows[0].lon), q === queries[0] ? 17 : 15);
                        note.textContent = t('Found the area. Now click the exact spot where the truck should stop.');
                        return;
                    }
                } catch { break; }
            }
            note.textContent = t('Could not find it. Move the map to the place and click to drop the pin.');
        });

        // The phone's own location
        dialog.querySelector('[data-map-here]').addEventListener('click', () => {
            if (!navigator.geolocation) { note.textContent = t('This device cannot share its location.'); return; }
            note.textContent = t('Getting your location…');
            navigator.geolocation.getCurrentPosition(
                (pos) => { centre(pos.coords.latitude, pos.coords.longitude, 18); setPin(pos.coords.latitude, pos.coords.longitude, t('Pinned at your current location. Move it if the truck should stop elsewhere.')); },
                () => { note.textContent = t('Location is off or was not allowed. Find the address or click the map instead.'); },
                { enableHighAccuracy: true, timeout: 10000 },
            );
        });

        form.addEventListener('submit', (e) => {
            if (!marker()) {
                e.preventDefault();
                box.classList.add('is-invalid');
                note.textContent = t('Pin the exact delivery spot on the map before saving.');
                box.scrollIntoView({ block: 'center', behavior: 'smooth' });
                return;
            }
            if (!form.reportValidity()) e.preventDefault();
        });

        return {
            show(address) {
                ['house_no', 'street', 'place'].forEach((n) => { if (field(n)) delete field(n).dataset.fromPin; });
                showCoords();
                const m = marker();
                if (m) centre(m.lat, m.lng, 17);
                else if (address && Number.isFinite(address.lat)) centre(address.lat, address.lng, 17);
                else centre(PH.lat, PH.lng, PH.zoom);
            },
            render,
        };
    }

    function setup(dialog) {
        const map = setupMap(dialog);
        const form = dialog.querySelector('form');
        const field = (name) => form.elements.namedItem(name);
        const open = (address) => {
            if (address !== undefined) {
                form.reset();
                field('address_id').value = address?.id || '';
                ['label', 'house_no', 'street', 'place', 'landmark', 'contact_name', 'contact_phone'].forEach((n) => { field(n).value = address?.[n] || ''; });
                field('lat').value = address?.lat ?? '';
                field('lng').value = address?.lng ?? '';
                if (field('is_default')) field('is_default').checked = !!address?.is_default;
                const title = dialog.querySelector('[data-address-title]');
                if (title && !dialog.hasAttribute('data-required')) title.textContent = address?.id ? t('Edit delivery address') : t('Add delivery address');
            }
            dialog.showModal();
            requestAnimationFrame(() => map.show(address));
        };
        dialog.querySelectorAll('[data-address-close]').forEach((b) => b.addEventListener('click', () => dialog.close()));
        // The first address is required: the popup cannot be closed with Escape
        if (dialog.hasAttribute('data-required')) dialog.addEventListener('cancel', (e) => e.preventDefault());
        window.addEventListener('resize', () => dialog.open && map.render());
        if (dialog.hasAttribute('data-auto-open')) open();
        return open;
    }

    document.addEventListener('DOMContentLoaded', () => {
        document.querySelectorAll('[data-address-dialog]').forEach((dialog) => {
            const open = setup(dialog);
            if (dialog.hasAttribute('data-required')) return;
            document.querySelectorAll('[data-address-add]').forEach((b) => b.addEventListener('click', () => open(null)));
            document.querySelectorAll('[data-address-edit]').forEach((b) => b.addEventListener('click', () => {
                try { open(JSON.parse(b.dataset.addressEdit)); } catch { /* bad data: ignore */ }
            }));
        });
    });
})();
