/*
 * FILE PURPOSE
 * File   : public/assets/js/form_suggest.js
 * Feature: Core - Forms
 * Purpose: Type-or-pick for free-text fields. An input with data-suggest="field" shows values already
 *          saved in the database (from /form-suggestions) as you type; pick one or keep typing a new value.
 *          An input with a <datalist> (filled from the database when the page is built, e.g. the client on
 *          Add Shipment) gets the same styled list instead of the browser's own pop-up.
 *          The browser's own autofill is turned off on these fields so only database values appear.
 *          An input with data-unique="field" is checked against the database while typing (from /form-check)
 *          and warns when the value is already used ("Already in use"), without saying by whom.
 *          data-unique-ignore names the hidden field holding the id of the record being edited.
 *          Every other text field in the app also has the browser's memory turned off, so no list appears
 *          that does not come from the database.
 */
document.addEventListener("DOMContentLoaded", () => {
    const url = document.querySelector('meta[name="form-suggest-url"]')?.content;
    const LIMIT = 20;
    let counter = 0;

    const enhance = (input) => {
        if (input.closest(".picker")) return false;
        const field = input.dataset.suggest;
        const datalist = input.list;
        if (!datalist && (!field || !url)) return false;
        // Values from the page's datalist; the list attribute is removed so the browser's pop-up never shows
        const known = datalist ? [...datalist.options].map((o) => o.value.trim()).filter(Boolean) : null;
        if (datalist) input.removeAttribute("list");
        const cache = new Map();
        const wrap = document.createElement("div");
        wrap.className = "picker picker-free";
        const list = document.createElement("div");
        list.className = "picker-list";
        list.id = "formSuggest" + counter++;
        list.setAttribute("role", "listbox");
        list.hidden = true;
        input.before(wrap);
        wrap.append(input, list);
        // Chrome ignores "off" on email, name and address fields; an unknown token turns its own lists off
        input.setAttribute("autocomplete", "db-" + (field || "list"));
        input.setAttribute("role", "combobox");
        input.setAttribute("aria-autocomplete", "list");
        input.setAttribute("aria-expanded", "false");
        input.setAttribute("aria-controls", list.id);

        let active = -1;
        let timer = 0;
        let seq = 0;
        const close = () => {
            list.hidden = true;
            active = -1;
            input.setAttribute("aria-expanded", "false");
            input.removeAttribute("aria-activedescendant");
        };
        const render = (values, total = values.length) => {
            list.replaceChildren();
            const typed = input.value.trim().toLowerCase();
            values.filter((v) => v.toLowerCase() !== typed || values.length > 1).forEach((value, i) => {
                const item = document.createElement("div");
                item.className = "picker-option";
                item.id = list.id + "-" + i;
                item.setAttribute("role", "option");
                item.textContent = value;
                list.append(item);
            });
            if (!list.children.length) return close();
            const note = document.createElement("div");
            note.className = "picker-note";
            note.textContent = total > values.length
                ? `Showing ${values.length} of ${total}. Type to narrow the list, or type a new name.`
                : known ? t("Pick one, or keep typing a new name") : t("Saved before · pick one or keep typing a new value");
            list.append(note);
            active = -1;
            list.hidden = false;
            input.setAttribute("aria-expanded", "true");
        };
        const load = () => {
            const q = input.value.trim();
            if (known) {
                const found = known.filter((v) => v.toLowerCase().includes(q.toLowerCase()));
                return render(found.slice(0, LIMIT), found.length);
            }
            if (cache.has(q)) return render(cache.get(q));
            const mine = ++seq;
            fetch(url + "?field=" + encodeURIComponent(field) + "&q=" + encodeURIComponent(q), { headers: { Accept: "application/json" }, credentials: "same-origin" })
                .then((r) => (r.ok ? r.json() : { values: [] }))
                .then((data) => {
                    cache.set(q, data.values || []);
                    if (mine === seq && document.activeElement === input) render(data.values || []);
                })
                .catch(() => close());
        };
        const pick = (value) => {
            input.value = value;
            close();
            input.dispatchEvent(new Event("input", { bubbles: true }));
            input.dispatchEvent(new Event("change", { bubbles: true }));
        };
        const move = (step) => {
            const items = [...list.querySelectorAll(".picker-option")];
            if (!items.length) return;
            active = (active + step + items.length) % items.length;
            items.forEach((item, i) => item.classList.toggle("is-active", i === active));
            items[active].scrollIntoView({ block: "nearest" });
            input.setAttribute("aria-activedescendant", items[active].id);
        };

        input.addEventListener("focus", load);
        input.addEventListener("click", () => { if (list.hidden) load(); });
        input.addEventListener("input", (event) => {
            if (!event.isTrusted) return;
            clearTimeout(timer);
            timer = setTimeout(load, known ? 0 : 200);
        });
        input.addEventListener("keydown", (event) => {
            if (event.key === "ArrowDown" || event.key === "ArrowUp") {
                event.preventDefault();
                if (list.hidden) return load();
                move(event.key === "ArrowDown" ? 1 : -1);
            } else if (event.key === "Enter" && !list.hidden && active >= 0) {
                event.preventDefault();
                pick(list.querySelectorAll(".picker-option")[active].textContent);
            } else if (event.key === "Escape" && !list.hidden) {
                event.preventDefault();
                event.stopPropagation();
                close();
            }
        });
        input.addEventListener("blur", () => setTimeout(close, 120));
        list.addEventListener("mousedown", (event) => {
            event.preventDefault();
            const item = event.target.closest(".picker-option");
            if (item) pick(item.textContent);
        });
        return true;
    };

    document.querySelectorAll("input[data-suggest], input[list]").forEach(enhance);

    // No browser-memory pop-ups on the app's text fields (fields that set autocomplete themselves keep it)
    const quiet = (input) => { if (!input.hasAttribute("autocomplete") || input.getAttribute("autocomplete") === "off") input.setAttribute("autocomplete", "db-off"); };
    document.querySelectorAll('form input[type="text"], form input[type="email"], form input[type="tel"], form input:not([type])').forEach(quiet);

    // Live "already used" check for values that must be unique
    const checkUrl = document.querySelector('meta[name="form-check-url"]')?.content;
    const watchUnique = (input) => {
        if (!checkUrl || input.dataset.uniqueReady) return;
        input.dataset.uniqueReady = "1";
        const note = document.createElement("small");
        note.className = "unique-note";
        note.setAttribute("role", "status");
        note.hidden = true;
        (input.closest(".picker, .iti") || input).after(note);
        let timer = 0;
        let seq = 0;
        const run = () => {
            const value = input.value.trim();
            const ignoreField = input.dataset.uniqueIgnore && input.form?.elements[input.dataset.uniqueIgnore];
            const ignore = ignoreField && "value" in ignoreField ? ignoreField.value : "";
            const companyField = input.dataset.uniqueCompany && input.form?.elements[input.dataset.uniqueCompany];
            const company = companyField && "value" in companyField ? companyField.value : "";
            if (!value) { note.hidden = true; return; }
            const mine = ++seq;
            fetch(checkUrl + "?field=" + encodeURIComponent(input.dataset.unique) + "&value=" + encodeURIComponent(value) + (ignore ? "&ignore=" + encodeURIComponent(ignore) : "") + (company ? "&company=" + encodeURIComponent(company) : ""),
                { headers: { Accept: "application/json" }, credentials: "same-origin" })
                .then((r) => (r.ok ? r.json() : { taken: false }))
                .then((data) => {
                    if (mine !== seq) return;
                    note.hidden = !data.taken;
                    note.textContent = data.taken ? (input.type === "tel" ? t("This mobile number is already in use.") : t("Already in use. Enter a different value.")) : "";
                    input.setAttribute("aria-invalid", data.taken ? "true" : "false");
                })
                .catch(() => { note.hidden = true; });
        };
        input.addEventListener("input", () => { clearTimeout(timer); timer = setTimeout(run, 350); });
        input.addEventListener("change", run);
        input.form?.addEventListener("reset", () => { note.hidden = true; });
    };
    document.querySelectorAll("input[data-unique]").forEach(watchUnique);
    document.addEventListener("focusin", (event) => {
        const input = event.target.closest?.("input");
        if (!input) return;
        if (input.matches("input[data-unique]")) watchUnique(input);
        if (input.form && input.matches('input[type="text"], input[type="email"], input[type="tel"], input:not([type])')) quiet(input);
    });
    // Fields added later (e.g. a new charge row): set up on first focus, then show the list
    document.addEventListener("focusin", (event) => {
        const input = event.target.closest?.("input[data-suggest], input[list]");
        if (input && enhance(input)) {
            input.focus();
            input.dispatchEvent(new Event("focus"));
        }
    });
});
