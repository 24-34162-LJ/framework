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
            button.textContent = expanded ? 'Show less' : 'Show more';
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
        const show = name => {
            panels.forEach(panel => { panel.hidden = panel.dataset.tab !== name; });
            names.forEach((other, index) => {
                tabBar.children[index].setAttribute('aria-selected', String(other === name));
                tabBar.children[index].tabIndex = other === name ? 0 : -1;
            });
        };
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
        show(fromHash() || (names.includes(saved) ? saved : names[0]));
        tabBar.hidden = false;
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

    const openAdd = () => {
        form.reset();
        field('delivery_id').value = '';
        ['trucker', 'driver_name', 'plate_no', 'scheduled_date', 'scheduled_time', 'delivery_house_no', 'delivery_street', 'delivery_address', 'contact_name', 'contact_phone', 'delivered_date'].forEach(name => { field(name).value = ''; });
        statusInputs.forEach(input => { input.checked = input.value === 'scheduled'; });
        title.textContent = 'Schedule Delivery';
        syncStatusFields();
        dialog.showModal();
    };
    document.querySelectorAll('[data-delivery-add]').forEach(button => button.addEventListener('click', openAdd));

    document.querySelectorAll('[data-delivery-edit]').forEach(button => {
        button.addEventListener('click', () => {
            let delivery;
            try { delivery = JSON.parse(button.dataset.delivery); } catch { return; }
            form.reset();
            field('delivery_id').value = delivery.delivery_id || '';
            field('trucker').value = delivery.trucker || '';
            field('driver_name').value = delivery.driver_name || '';
            field('plate_no').value = delivery.plate_no || '';
            field('scheduled_date').value = delivery.scheduled_date || '';
            field('scheduled_time').value = (delivery.scheduled_time || '').slice(0, 5);
            const address = splitAddress(delivery.delivery_address || '');
            field('delivery_house_no').value = address.house;
            field('delivery_street').value = address.street;
            field('delivery_address').value = address.place;
            const contactParts = (delivery.receiving_contact || '').split(' · ', 2);
            field('contact_name').value = contactParts[0] || '';
            field('contact_phone').value = contactParts[1] || '';
            field('delivered_date').value = delivery.delivered_date || '';
            statusInputs.forEach(input => { input.checked = input.value === (delivery.status || 'scheduled'); });
            title.textContent = 'Edit Delivery Details';
            syncStatusFields();
            dialog.showModal();
        });
    });

    dialog.querySelectorAll('[data-delivery-close]').forEach(button => button.addEventListener('click', () => dialog.close()));
    form.addEventListener('submit', event => {
        if (!form.reportValidity()) { event.preventDefault(); return; }
        save.disabled = true;
        save.textContent = 'Saving…';
        note.textContent = 'Saving delivery details. Please wait.';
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
        title.textContent = field('delivery_id').value ? 'Edit Delivery Details' : 'Schedule Delivery';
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
                kind.textContent = { barangay: 'Barangay', city: 'City', municipality: 'Town', province: 'Province' }[item.type] || '';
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
