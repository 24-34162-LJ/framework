/*
 * FILE PURPOSE
 * File   : public/assets/js/phone_input.js
 * Feature: Shared - phone fields
 * Purpose: Adds a country dropdown (flag + dial code, Philippines +63 first) to every <input type="tel">,
 *          and submits the number in international format (+639171234567).
 *          Opt out with data-no-intl. Loads intl-tel-input (CSS + JS from jsDelivr) only on pages that
 *          have a phone field, the first time one is found; other pages download none of it.
 */

(() => {
    const BASE = "https://cdn.jsdelivr.net/npm/intl-tel-input@25.3.1/build/";
    const UTILS = BASE + "js/utils.js";
    const instances = new WeakMap();
    const fields = 'input[type="tel"]:not([data-no-intl])';

    // Load the library once, on first need. Resolves when window.intlTelInput exists.
    let loading = null;
    const library = () => {
        if (window.intlTelInput) return Promise.resolve();
        if (loading) return loading;
        const css = document.createElement("link");
        css.rel = "stylesheet";
        css.href = BASE + "css/intlTelInput.min.css";
        // Before our own phone_input.css, so our overrides still win.
        const ours = document.querySelector('link[href*="phone_input.css"]');
        if (ours) ours.before(css); else document.head.appendChild(css);
        loading = new Promise((resolve, reject) => {
            const js = document.createElement("script");
            js.src = BASE + "js/intlTelInput.min.js";
            js.onload = resolve;
            js.onerror = () => { loading = null; reject(new Error("intl-tel-input did not load")); };
            document.head.appendChild(js);
        });
        return loading;
    };

    // Saved numbers are digits with country code (639171234567): give them back their "+"
    const toIntl = (value) => {
        const v = String(value || "").trim();
        return /^[1-9]\d{7,14}$/.test(v) ? "+" + v : v;
    };

    const init = (input) => {
        if (!input || instances.has(input) || input.hasAttribute("data-no-intl")) return;
        // Not loaded yet: load it, then come back. Until then the field works as a plain text box.
        if (!window.intlTelInput) { library().then(() => init(input), () => {}); return; }
        const start = toIntl(input.value);
        input.value = "";

        // The visible box is renamed; a hidden field with the real name carries +<code><number> to the server
        const name = input.name;
        if (name) input.name = name + "_display";
        const hidden = document.createElement("input");
        hidden.type = "hidden";
        hidden.name = name;
        input.after(hidden);
        hidden._phoneVisible = input;

        const iti = window.intlTelInput(input, {
            initialCountry: "ph",
            countryOrder: ["ph", "us", "sg", "jp", "hk", "cn", "kr", "au", "ae", "sa"],
            separateDialCode: true,
            nationalMode: true,
            formatAsYouType: true,
            autoPlaceholder: "aggressive",
            loadUtils: () => import(UTILS),
        });
        instances.set(input, iti);
        if (start) iti.setNumber(start);

        // The flag button now sits first inside a wrapping <label>, so the label names the button,
        // not the number box. Give the box its own name from the label's text (WCAG 1.3.1 / 4.1.2).
        const wrap = input.closest("label");
        if (wrap && !input.id && !input.hasAttribute("aria-label")) {
            const text = [...wrap.childNodes].filter((n) => n.nodeType === 3).map((n) => n.textContent).join(" ").replace(/\s+/g, " ").trim();
            if (text) input.setAttribute("aria-label", text);
        }

        // Keep the hidden field current; if the checker could not build a number, send what was typed
        const sync = () => {
            const typed = input.value.trim();
            hidden.value = typed === "" ? "" : (iti.getNumber() || typed);
        };
        ["input", "change", "countrychange"].forEach((ev) => input.addEventListener(ev, sync));
        input.form?.addEventListener("submit", sync, true);
        input._phoneSync = sync;
        sync();
    };

    window.PhoneInput = {
        /** Put a value into a phone field (accepts 09..., +63..., 639...) */
        set(input, value) {
            input = input?._phoneVisible || input;
            const iti = instances.get(input);
            if (iti) { iti.setNumber(toIntl(value)); if (!value) input.value = ""; input._phoneSync(); }
            else input.value = value || "";
        },
        /** True when empty or a valid number for the chosen country (falls back to true until the checker loads) */
        isValid(input) {
            input = input?._phoneVisible || input;
            const iti = instances.get(input);
            if (!iti || input.value.trim() === "") return true;
            return iti.isValidNumber() !== false;
        },
        init,
    };

    const start = () => document.querySelectorAll(fields).forEach(init);
    if (document.readyState === "loading") document.addEventListener("DOMContentLoaded", start);
    else start();
})();
