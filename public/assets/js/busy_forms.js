/*
 * Purpose: Gives every POST form clear feedback while it sends and stops it being sent twice.
 * The submit button shows the shared spinner (theme.css .spin) and "Saving…" for save buttons,
 * or keeps its own words for other actions (Delete, Approve…).
 * Steps aside when a page script already handles the submit (it cancelled the event or disabled
 * the button itself), for forms that open in a new tab, and for forms marked data-no-busy.
 * Everything is undone when the page comes back from the back/forward cache, or after 20 s
 * (a download or a hung connection leaves the page where it is).
 */
(function () {
    'use strict';

    var RESTORE_MS = 20000;
    var t = window.t || function (text) { return text; };
    var locked = [];

    function buttonsOf(form, submitter) {
        if (submitter && submitter.matches('button, input[type=submit]')) return [submitter];
        return Array.prototype.slice.call(form.querySelectorAll('button[type=submit], button:not([type]), input[type=submit]'));
    }

    function lock(button) {
        var label = button.dataset.busyLabel
            || (/^\s*(save|update)/i.test(button.textContent || button.value) ? t('Saving…') : null);
        button.dataset.busyHtml = button.tagName === 'INPUT' ? button.value : button.innerHTML;
        button.setAttribute('aria-busy', 'true');
        button.disabled = true;
        if (button.tagName === 'INPUT') {
            if (label) button.value = label;
            return;
        }
        var spin = document.createElement('span');
        spin.className = 'spin';
        spin.setAttribute('aria-hidden', 'true');
        if (label) {
            button.textContent = ' ' + label;
        }
        button.insertBefore(spin, button.firstChild);
    }

    function unlock(button) {
        if (!('busyHtml' in button.dataset)) return;
        if (button.tagName === 'INPUT') button.value = button.dataset.busyHtml;
        else button.innerHTML = button.dataset.busyHtml;
        delete button.dataset.busyHtml;
        button.removeAttribute('aria-busy');
        button.disabled = false;
    }

    function restoreAll() {
        locked.forEach(function (entry) {
            entry.buttons.forEach(unlock);
            delete entry.form.dataset.busy;
            var carry = entry.form.querySelector('input[data-busy-carry]');
            if (carry) carry.remove();
            clearTimeout(entry.timer);
        });
        locked = [];
    }

    document.addEventListener('submit', function (event) {
        var form = event.target;
        if (!(form instanceof HTMLFormElement)) return;
        if (form.dataset.busy === '1') { event.preventDefault(); return; }   // second press while sending
        if (event.defaultPrevented) return;                                 // a page script handles it
        if ((form.getAttribute('method') || 'get').toLowerCase() !== 'post') return;
        if (form.hasAttribute('data-no-busy') || (form.target && form.target !== '_self')) return;

        var buttons = buttonsOf(form, event.submitter).filter(function (b) { return !b.disabled; });
        form.dataset.busy = '1';
        // A disabled button is left out of the request, so carry the pressed button's name/value
        // in a hidden field (forms with several actions, e.g. name="action" value="approve").
        var sub = event.submitter;
        if (sub && sub.name && !form.querySelector('input[data-busy-carry]')) {
            var carry = document.createElement('input');
            carry.type = 'hidden';
            carry.name = sub.name;
            carry.value = sub.value;
            carry.setAttribute('data-busy-carry', '');
            form.appendChild(carry);
        }
        buttons.forEach(lock);
        var entry = { form: form, buttons: buttons };
        entry.timer = setTimeout(function () {
            buttons.forEach(unlock);
            delete form.dataset.busy;
            var c = form.querySelector('input[data-busy-carry]');
            if (c) c.remove();
            locked = locked.filter(function (e) { return e !== entry; });
        }, RESTORE_MS);
        locked.push(entry);
    });

    window.addEventListener('pageshow', function (event) {
        if (event.persisted) restoreAll();
    });
})();
