/*
 * FILE PURPOSE
 * File   : public/assets/js/shipment_details.js
 * Feature: Shipments
 * Purpose: Shipment details script: open/close sections, delivery editor.
 */

(() => {
    document.querySelectorAll('[data-collapse]').forEach(button => {
        const initialBody = document.getElementById(button.getAttribute('aria-controls'));
        button.closest('.collapse-card')?.classList.toggle('is-expanded', !!initialBody && !initialBody.hidden);
        button.addEventListener('click', () => {
            const body = document.getElementById(button.getAttribute('aria-controls'));
            if (!body) return;
            const expanded = button.getAttribute('aria-expanded') !== 'true';
            button.setAttribute('aria-expanded', String(expanded));
            body.hidden = !expanded;
            button.textContent = expanded ? t('Show less') : t('Show more');
            button.closest('.collapse-card')?.classList.toggle('is-expanded', expanded);
        });
    });

    if (window.location.hash) {
        const anchoredCard = document.getElementById(window.location.hash.slice(1));
        const expandButton = anchoredCard?.querySelector('[data-collapse]');
        const body = expandButton ? document.getElementById(expandButton.getAttribute('aria-controls')) : null;
        if (expandButton && body?.hidden) expandButton.click();
    }

    /* Tabs: sections with the same data-tab show together. "#customs", "#documents"... links open their tab. */
    const tabBar = document.getElementById('shipmentTabs');
    const panels = Array.from(document.querySelectorAll('.cols [data-tab]'));
    if (tabBar && panels.length) {
        const key = `shipmentTab:${tabBar.dataset.shipmentId}`;
        const remember = value => { try { if (value) sessionStorage.setItem(key, value); else return sessionStorage.getItem(key); } catch (_) { /* storage blocked */ } return null; };
        const names = [...new Set(panels.map(panel => panel.dataset.tab))];
        const show = (name, smooth = true) => {
            panels.forEach(panel => { panel.hidden = panel.dataset.tab !== name; });
            names.forEach((other, index) => {
                tabBar.children[index].setAttribute('aria-selected', String(other === name));
                tabBar.children[index].tabIndex = other === name ? 0 : -1;
            });
            // On a phone the bar scrolls: bring the chosen tab fully into view.
            const chosen = tabBar.children[names.indexOf(name)];
            if (chosen && tabBar.scrollWidth > tabBar.clientWidth) {
                const bar = tabBar.getBoundingClientRect(), tab = chosen.getBoundingClientRect();
                const left = tabBar.scrollLeft + (tab.left - bar.left) - (bar.width - tab.width) / 2;
                tabBar.scrollTo({ left: Math.max(0, left), behavior: smooth ? 'smooth' : 'auto' });
            }
        };
        // Fade the edge on each side that has hidden tabs.
        const edges = () => {
            const max = tabBar.scrollWidth - tabBar.clientWidth;
            tabBar.classList.toggle('has-left', tabBar.scrollLeft > 2);
            tabBar.classList.toggle('has-right', tabBar.scrollLeft < max - 2);
        };
        tabBar.addEventListener('scroll', edges, { passive: true });
        window.addEventListener('resize', edges);
        names.forEach((name, index) => {
            const own = panels.filter(panel => panel.dataset.tab === name);
            const tab = document.createElement('button');
            tab.type = 'button'; tab.id = `tab-${own[0].id}`; tab.textContent = name;
            tab.setAttribute('role', 'tab'); tab.setAttribute('aria-controls', own.map(panel => panel.id).join(' '));
            own.forEach(panel => { panel.setAttribute('role', 'tabpanel'); panel.setAttribute('aria-labelledby', tab.id); });
            tab.addEventListener('click', () => { show(name); remember(name); });
            tab.addEventListener('keydown', event => {
                const step = { ArrowRight: 1, ArrowLeft: -1 }[event.key];
                if (!step) return;
                event.preventDefault();
                const next = tabBar.children[(index + step + names.length) % names.length];
                next.focus(); next.click();
            });
            tabBar.append(tab);
        });
        const fromHash = () => panels.find(panel => panel.id === window.location.hash.slice(1))?.dataset.tab;
        const saved = remember();
        const first = fromHash() || (names.includes(saved) ? saved : names[0]);
        show(first);
        tabBar.hidden = false;
        edges();
        show(first, false); // again now the bar has a width, so a saved far-right tab scrolls into view
        document.querySelector('.cols')?.classList.add('is-tabbed');
        const open = () => { const name = fromHash(); if (name) { show(name); remember(name); tabBar.scrollIntoView({ block: 'nearest' }); } };
        window.addEventListener('hashchange', open);
        document.addEventListener('click', event => { if (event.target.closest?.('a[href*="#"]')) window.setTimeout(open); });
        open();
    }

    const dialog = document.getElementById('deliveryDialog');
    const form = document.getElementById('deliveryForm');
    if (!dialog || !form) return;
    const field = name => form.elements.namedItem(name);
    const title = document.getElementById('deliveryDialogTitle');
    const deliveredField = document.getElementById('deliveredDateField');
    const save = document.getElementById('deliverySave');
    const note = document.getElementById('deliverySavingNote');
    const statusInputs = Array.from(form.querySelectorAll('input[name="status"]'));

    const selectedStatus = () => statusInputs.find(input => input.checked)?.value || 'scheduled';
    const grid = form.querySelector('.delivery-form-grid');
    const isAdmin = grid?.dataset.isAdmin === '1';
    let savedStatus = null;   // the delivery's status when the form opened (null = new delivery)
    // An app driver sets On the way / Delivered; only an admin sets them by hand. A new delivery is Scheduled.
    const syncStatusOptions = () => {
        const appDriver = !!field('driver_user_id')?.value;
        statusInputs.forEach(input => {
            const manual = ['in_transit', 'delivered'].includes(input.value);
            const hide = savedStatus === null ? input.value !== 'scheduled' : (manual && appDriver && !isAdmin && savedStatus !== input.value);
            input.closest('label').hidden = hide;
            if (hide && input.checked) statusInputs.find(i => i.value === (savedStatus || 'scheduled')).checked = true;
        });
        const hint = form.querySelector('[data-status-hint]');
        if (hint) hint.hidden = !appDriver || isAdmin;
    };
    const syncStatusFields = () => {
        const status = selectedStatus();
        const scheduleDate = field('scheduled_date');
        const deliveredDate = field('delivered_date');
        scheduleDate.required = status === 'scheduled';
        deliveredDate.required = status === 'delivered';
        deliveredField.hidden = status !== 'delivered';
        const colours = { scheduled: '#a86b12', in_transit: '#395886', delivered: '#25844c', cancelled: '#b42318' };
        statusInputs.forEach(input => {
            input.closest('label').style.setProperty('--delivery-status-color', colours[input.value] || '#395886');
        });
    };
    statusInputs.forEach(input => input.addEventListener('change', syncStatusFields));

    // The client's saved delivery addresses (with map pins). Picking one fills the address and the
    // receiver, and sends its pin as the drop-off point. Typing a different address drops the pin.
    const savedSelect = form.querySelector('[data-saved-address]');
    const savedHint = form.querySelector('[data-saved-address-hint]');
    let savedAddresses = [];
    try { savedAddresses = JSON.parse(savedSelect?.dataset.addresses || '[]'); } catch { savedAddresses = []; }
    const addressFields = ['delivery_house_no', 'delivery_street', 'delivery_address'];
    const applySaved = (id, fillContact) => {
        const saved = savedAddresses.find(a => String(a.id) === String(id));
        field('client_address_id').value = saved ? saved.id : '';
        if (savedSelect) savedSelect.value = saved ? String(saved.id) : '';
        if (!saved) { if (savedHint) savedHint.textContent = ''; return; }
        field('delivery_house_no').value = saved.house_no;
        field('delivery_street').value = saved.street;
        field('delivery_address').value = saved.place;
        if (fillContact) {
            if (saved.contact_name) field('contact_name').value = saved.contact_name;
            if (saved.contact_phone) setPhone(saved.contact_phone);
            if (saved.landmark && !field('driver_notes').value) field('driver_notes').value = saved.landmark;
        }
        if (savedHint) savedHint.textContent = t('Pinned on the map by the client. The driver navigates to this pin.');
    };
    if (savedSelect) savedSelect.addEventListener('change', () => {
        if (savedSelect.value) applySaved(savedSelect.value, true);
        else { field('client_address_id').value = ''; addressFields.forEach(n => { field(n).value = ''; }); if (savedHint) savedHint.textContent = t('Type the address. Its map point is looked up from the words.'); field('delivery_address').focus(); }
    });
    addressFields.forEach(n => field(n).addEventListener('input', () => {
        if (!field('client_address_id').value) return;
        field('client_address_id').value = '';
        if (savedSelect) savedSelect.value = '';
        if (savedHint) savedHint.textContent = t('Address changed: the saved pin is no longer used. The map point will be looked up from the words.');
    }));

    const setPhone = (value) => window.PhoneInput ? PhoneInput.set(field('contact_phone'), value) : (field('contact_phone').value = value);
    const setContainers = (ids) => form.querySelectorAll('input[name="container_ids[]"]').forEach(box => { box.checked = ids.includes(Number(box.value)); });

    const openAdd = () => {
        form.reset();
        field('delivery_id').value = '';
        ['trucker', 'driver_name', 'driver_user_id', 'plate_no', 'scheduled_date', 'scheduled_time', 'scheduled_time_end', 'delivery_house_no', 'delivery_street', 'delivery_address', 'contact_name', 'driver_notes', 'delivered_date'].forEach(name => { if (field(name)) field(name).value = ''; });
        // Start from the client's default delivery address (with its pin), or else their office address.
        field('contact_name').value = grid?.dataset.clientContact || '';
        setPhone(grid?.dataset.clientPhone || '');
        const preferred = savedAddresses.find(a => a.is_default) || savedAddresses[0];
        if (preferred) {
            applySaved(preferred.id, true);
        } else {
            field('client_address_id').value = '';
            const address = splitAddress(grid?.dataset.clientAddress || '');
            field('delivery_house_no').value = address.house;
            field('delivery_street').value = address.street;
            field('delivery_address').value = address.place;
        }
        setContainers([]);
        savedStatus = null;
        statusInputs.forEach(input => { input.checked = input.value === 'scheduled'; });
        title.textContent = t('Schedule Delivery');
        syncDriver(false);
        syncStatusFields();
        dialog.showModal();
    };
    document.querySelectorAll('[data-delivery-add]').forEach(button => button.addEventListener('click', openAdd));

    // Driver account first: it fills Trucking Company, Driver Name and Plate No., which are then
    // read-only (an "Edit truck details" link unlocks them). Its open deliveries show under the list.
    const driverAccount = field('driver_user_id');
    const fromDriver = [...form.querySelectorAll('[data-from-driver]')];
    const unlock = form.querySelector('[data-driver-unlock]');
    const loadHint = form.querySelector('[data-driver-load]');
    const showLoad = () => {
        if (!loadHint) return;
        const option = driverAccount?.selectedOptions[0];
        let load = {};
        try { load = JSON.parse(option?.dataset.load || '{}'); } catch { load = {}; }
        const total = Object.values(load).reduce((sum, n) => sum + n, 0);
        const day = field('scheduled_date').value;
        const thatDay = day ? (load[day] || 0) : 0;
        loadHint.textContent = !option?.value ? ''
            : total === 0 ? t('No other open deliveries.')
            : (day ? thatDay + ' ' + t('other delivery(ies) on this date') + ' · ' : '') + total + ' ' + t('open in total');
        loadHint.classList.toggle('warn', thatDay > 0);
    };
    function syncDriver(fill) {
        const option = driverAccount?.selectedOptions[0]?.dataset || {};
        const app = !!driverAccount?.value;
        if (fill && app) {
            [['driver_name', option.name], ['trucker', option.trucker], ['plate_no', option.plate]].forEach(([name, value]) => { if (value) field(name).value = value; });
        }
        fromDriver.forEach(input => { input.readOnly = app; });
        if (unlock) unlock.hidden = !app;
        showLoad();
        syncStatusOptions();
    }
    if (driverAccount) driverAccount.addEventListener('change', () => syncDriver(true));
    if (unlock) unlock.addEventListener('click', () => { fromDriver.forEach(input => { input.readOnly = false; }); unlock.hidden = true; fromDriver[0]?.focus(); });
    field('scheduled_date').addEventListener('change', showLoad);

    // Plate numbers are saved as "ABC 1234".
    field('plate_no').addEventListener('blur', () => {
        const m = field('plate_no').value.toUpperCase().replace(/[\s\-.]+/g, '').match(/^([A-Z]{3})(\d{3,4})$/);
        if (m) field('plate_no').value = m[1] + ' ' + m[2];
    });

    // "Check this address on the map" opens the full address in Google Maps.
    const mapLink = form.querySelector('[data-map-check]');
    if (mapLink) mapLink.addEventListener('click', () => {
        const parts = ['delivery_house_no', 'delivery_street', 'delivery_address'].map(n => field(n).value.trim()).filter(Boolean);
        mapLink.href = 'https://www.google.com/maps/search/?api=1&query=' + encodeURIComponent(parts.join(', ') + ', Philippines');
    });

    document.querySelectorAll('[data-delivery-edit]').forEach(button => {
        button.addEventListener('click', () => {
            let delivery;
            try { delivery = JSON.parse(button.dataset.delivery); } catch { return; }
            form.reset();
            field('delivery_id').value = delivery.delivery_id || '';
            field('trucker').value = delivery.trucker || '';
            field('driver_name').value = delivery.driver_name || '';
            if (field('driver_user_id')) field('driver_user_id').value = delivery.driver_user_id || '';
            field('plate_no').value = delivery.plate_no || '';
            field('scheduled_date').value = delivery.scheduled_date || '';
            field('scheduled_time').value = (delivery.scheduled_time || '').slice(0, 5);
            const address = splitAddress(delivery.delivery_address || '');
            field('delivery_house_no').value = address.house;
            field('delivery_street').value = address.street;
            field('delivery_address').value = address.place;
            const contactParts = (delivery.receiving_contact || '').split(' · ', 2);
            field('contact_name').value = contactParts[0] || '';
            window.PhoneInput ? PhoneInput.set(field('contact_phone'), contactParts[1] || '') : (field('contact_phone').value = contactParts[1] || '');
            field('delivered_date').value = delivery.delivered_date || '';
            field('scheduled_time_end').value = (delivery.scheduled_time_end || '').slice(0, 5);
            field('driver_notes').value = delivery.driver_notes || '';
            setContainers(delivery.container_ids || []);
            field('client_address_id').value = delivery.client_address_id || '';
            if (savedSelect) savedSelect.value = delivery.client_address_id ? String(delivery.client_address_id) : '';
            if (savedHint) savedHint.textContent = delivery.client_address_id ? t('Pinned on the map by the client. The driver navigates to this pin.') : '';
            savedStatus = delivery.status || 'scheduled';
            statusInputs.forEach(input => { input.checked = input.value === savedStatus; });
            title.textContent = t('Edit Delivery Details');
            syncDriver(false);
            syncStatusFields();
            dialog.showModal();
        });
    });

    dialog.querySelectorAll('[data-delivery-close]').forEach(button => button.addEventListener('click', () => dialog.close()));
    form.addEventListener('submit', event => {
        if (!form.reportValidity()) { event.preventDefault(); return; }
        save.disabled = true;
        save.textContent = t('Saving…');
        note.textContent = t('Saving delivery details. Please wait.');
    });

    /*
     * "N226, Rizal Street, Brgy. Santol, ..." -> house no., street and place. An address without a
     * "Brgy." part (or too long for the boxes) stays whole in Delivery Address, so saving never changes it.
     */
    function splitAddress(text) {
        const at = text.indexOf(', Brgy. ');
        const whole = { house: '', street: '', place: text };
        if (at < 0) return whole;
        const front = text.slice(0, at);
        const place = text.slice(at + 2);
        const comma = front.indexOf(', ');
        let house = comma >= 0 ? front.slice(0, comma) : front;
        let street = comma >= 0 ? front.slice(comma + 2) : '';
        if (!/\d/.test(house)) { house = ''; street = front; }
        return house.length > 50 || street.length > 100 ? whole : { house, street, place };
    }

    setupAddressSuggestions(field('delivery_address'));

    if (dialog.dataset.autoOpen === '1') {
        title.textContent = field('delivery_id').value ? t('Edit Delivery Details') : t('Schedule Delivery');
        // Reopened after a validation error: keep the choices the office had.
        savedStatus = field('delivery_id').value ? selectedStatus() : null;
        syncDriver(false);
        syncStatusFields();
        dialog.showModal();
    }

    /*
     * Delivery Address suggestions from the app's own PH place list (PSGC); no maps service.
     * Only the part after the last comma is searched, so "Blk 5 Lot 12, santol" suggests barangays
     * named Santol and picking one keeps "Blk 5 Lot 12, " in front.
     */
    function setupAddressSuggestions(input) {
        const url = input?.dataset.suggestUrl;
        if (!input || !url) return;
        const list = document.createElement('ul');
        list.className = 'address-suggest';
        list.id = 'deliveryAddressSuggest';
        list.setAttribute('role', 'listbox');
        list.hidden = true;
        input.insertAdjacentElement('afterend', list);
        input.setAttribute('aria-controls', list.id);
        input.setAttribute('aria-autocomplete', 'list');
        input.setAttribute('autocomplete', 'off');

        let items = [];
        let active = -1;
        let timer = null;
        let request = null;
        const cache = new Map();

        const typedPart = () => {
            const value = input.value;
            const comma = value.lastIndexOf(',');
            return { before: comma >= 0 ? value.slice(0, comma + 1) : '', term: (comma >= 0 ? value.slice(comma + 1) : value).trim() };
        };
        const close = () => { list.hidden = true; items = []; active = -1; input.removeAttribute('aria-activedescendant'); };
        const highlight = index => {
            active = index;
            Array.from(list.children).forEach((li, i) => li.setAttribute('aria-selected', String(i === index)));
            if (index >= 0) { input.setAttribute('aria-activedescendant', list.children[index].id); list.children[index].scrollIntoView({ block: 'nearest' }); }
        };
        const pick = index => {
            const item = items[index];
            if (!item) return;
            const { before } = typedPart();
            input.value = (before ? before.trimEnd() + ' ' : '') + item.label;
            close();
            input.focus();
            input.setSelectionRange(input.value.length, input.value.length);
        };
        const render = results => {
            items = results;
            list.replaceChildren(...results.map((item, i) => {
                const li = document.createElement('li');
                li.id = 'deliveryAddressOption' + i;
                li.setAttribute('role', 'option');
                const name = document.createElement('span');
                name.textContent = item.label;
                const kind = document.createElement('small');
                kind.textContent = { barangay: t('Barangay'), city: t('City'), municipality: t('Town'), province: t('Province') }[item.type] || '';
                li.append(name, kind);
                li.addEventListener('mousedown', event => { event.preventDefault(); pick(i); });
                return li;
            }));
            list.hidden = results.length === 0;
            highlight(-1);
        };
        const search = () => {
            const { term } = typedPart();
            if (term.replace(/[^a-z0-9]/gi, '').length < 2) { close(); return; }
            const key = term.toLowerCase();
            if (cache.has(key)) { render(cache.get(key)); return; }
            request?.abort();
            request = new AbortController();
            fetch(url + '?q=' + encodeURIComponent(term), { headers: { Accept: 'application/json' }, signal: request.signal })
                .then(response => (response.ok ? response.json() : { items: [] }))
                .then(data => {
                    const results = Array.isArray(data.items) ? data.items : [];
                    cache.set(key, results);
                    if (typedPart().term.toLowerCase() === key) render(results);
                })
                .catch(() => {});
        };

        input.addEventListener('input', () => { clearTimeout(timer); timer = setTimeout(search, 200); });
        input.addEventListener('keydown', event => {
            if (list.hidden) return;
            if (event.key === 'ArrowDown') { event.preventDefault(); highlight((active + 1) % items.length); }
            else if (event.key === 'ArrowUp') { event.preventDefault(); highlight(active <= 0 ? items.length - 1 : active - 1); }
            else if ((event.key === 'Enter' || event.key === 'Tab') && active >= 0) { event.preventDefault(); pick(active); }
            else if (event.key === 'Escape') { event.preventDefault(); event.stopPropagation(); close(); }
        });
        input.addEventListener('blur', () => setTimeout(close, 120));
        dialog.addEventListener('close', close);
    }
})();
