/*
 * FILE PURPOSE
 * File   : public/assets/js/password_toggle.js
 * Feature: Security / Accounts
 * Purpose: Adds a show / hide eye button to every password field in the signed-in pages
 *          (Change password in My Account and the client profile). Fields that already have
 *          their own eye (inside .pw-wrap or .password-wrap) are left alone.
 */
(() => {
    'use strict';
    const EYE = '<path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/>';
    const EYE_OFF = '<path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94"/><path d="M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19"/><path d="M1 1l22 22"/>';

    const style = document.createElement('style');
    style.textContent = `
        .pw-reveal { position: relative; display: block; }
        .pw-reveal > input { width: 100%; padding-right: 46px !important; }
        .pw-reveal-btn { position: absolute; top: 0; right: 0; bottom: 0; width: 44px; display: grid; place-items: center;
            border: 0; background: transparent; color: #64748b; cursor: pointer; border-radius: 0 8px 8px 0; }
        .pw-reveal-btn:hover { color: #1e2d4d; }
        .pw-reveal-btn:focus-visible { outline: 2px solid #395886; outline-offset: -2px; }`;
    document.head.append(style);

    document.querySelectorAll('input[type="password"]').forEach(input => {
        if (input.closest('.pw-wrap, .password-wrap, .pw-reveal')) return;
        const wrap = document.createElement('span');
        wrap.className = 'pw-reveal';
        input.before(wrap);
        wrap.append(input);

        const button = document.createElement('button');
        button.type = 'button';
        button.className = 'pw-reveal-btn';
        button.setAttribute('aria-label', t('Show password'));
        button.setAttribute('aria-pressed', 'false');
        button.innerHTML = '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' + EYE + '</svg>';
        wrap.append(button);

        button.addEventListener('click', event => {
            event.preventDefault();
            const show = input.type === 'password';
            input.type = show ? 'text' : 'password';
            button.firstChild.innerHTML = show ? EYE_OFF : EYE;
            button.setAttribute('aria-label', show ? t('Hide password') : t('Show password'));
            button.setAttribute('aria-pressed', String(show));
            input.focus();
        });
        // Back to hidden before sending, so the browser never keeps it as plain text.
        input.form?.addEventListener('submit', () => {
            input.type = 'password';
            button.firstChild.innerHTML = EYE;
            button.setAttribute('aria-label', t('Show password'));
            button.setAttribute('aria-pressed', 'false');
        });
    });
})();
