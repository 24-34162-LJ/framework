/*
 * FILE PURPOSE
 * File   : public/assets/js/client_picker.js
 * Feature: Core
 * Purpose: Type-or-pick for database dropdowns: long client lists (select[name="client_id"] with more than 15
 *          options) and any select marked data-picker (staff, shipment, bill ...) become a type-to-search box
 *          showing up to 20 matches. The options come from the database when the page is built. The real <select> stays in the form, so submitting and other scripts work
 *          as before, and the plain dropdown still works without JavaScript.
 */

document.addEventListener("DOMContentLoaded", () => {
    const LIMIT = 20;
    const nativeValue = Object.getOwnPropertyDescriptor(HTMLSelectElement.prototype, "value");

    document.querySelectorAll('select[name="client_id"]:not([hidden]), select[data-picker]').forEach((select, number) => {
        if (select.closest(".picker")) return; // already turned into a picker
        if (!select.hasAttribute("data-picker") && select.options.length <= 15) return;

        const wrap = document.createElement("div");
        wrap.className = "picker";
        const input = document.createElement("input");
        input.type = "text";
        input.className = "picker-input";
        input.autocomplete = "off";
        input.setAttribute("role", "combobox");
        input.setAttribute("aria-autocomplete", "list");
        input.setAttribute("aria-expanded", "false");
        const label = select.labels?.[0]?.querySelector("span") || select.labels?.[0]?.firstChild;
        input.setAttribute("aria-label", (label?.textContent || "").replace("*", "").trim() || select.getAttribute("aria-label") || t("Choose"));
        const described = select.getAttribute("aria-describedby");
        if (described) input.setAttribute("aria-describedby", described);
        const list = document.createElement("div");
        list.className = "picker-list";
        list.id = "clientPickerList" + number;
        list.setAttribute("role", "listbox");
        list.hidden = true;
        input.setAttribute("aria-controls", list.id);

        select.before(wrap);
        wrap.append(input, list, select);
        select.classList.add("picker-native");
        select.tabIndex = -1;
        select.setAttribute("aria-hidden", "true");

        let active = -1;
        // Options hidden or disabled by the page (e.g. bills of another shipment) are not offered
        const choices = () => [...select.options].filter((o) => !o.hidden && !o.disabled).map((o) => ({ value: o.value, text: o.text.trim() }));
        const sync = () => {
            const option = select.options[select.selectedIndex];
            input.value = option && option.value ? option.text.trim() : "";
            input.placeholder = select.options[0] && !select.options[0].value ? select.options[0].text.trim() : t("Type to search");
        };
        const close = () => {
            list.hidden = true;
            active = -1;
            input.setAttribute("aria-expanded", "false");
            input.removeAttribute("aria-activedescendant");
        };
        const pick = (value) => {
            const changed = nativeValue.get.call(select) !== value;
            nativeValue.set.call(select, value);
            sync();
            close();
            if (changed) {
                select.dispatchEvent(new Event("input", { bubbles: true }));
                select.dispatchEvent(new Event("change", { bubbles: true }));
            }
        };
        const open = (query) => {
            const q = query.trim().toLowerCase();
            const found = choices().filter((c) => !q ? true : c.value && c.text.toLowerCase().includes(q));
            list.replaceChildren();
            found.slice(0, LIMIT).forEach((c, i) => {
                const item = document.createElement("div");
                item.className = "picker-option";
                item.id = list.id + "-" + i;
                item.setAttribute("role", "option");
                item.setAttribute("aria-selected", String(c.value === select.value));
                item.dataset.value = c.value;
                item.textContent = c.text;
                list.append(item);
            });
            if (found.length === 0 || found.length > LIMIT) {
                const note = document.createElement("div");
                note.className = "picker-note";
                note.textContent = found.length ? `Showing ${LIMIT} of ${found.length}. Type to narrow the list.` : t("No match. Check the spelling.");
                list.append(note);
            }
            active = -1;
            list.hidden = false;
            input.setAttribute("aria-expanded", "true");
        };
        const move = (step) => {
            const items = [...list.querySelectorAll(".picker-option")];
            if (!items.length) return;
            active = (active + step + items.length) % items.length;
            items.forEach((item, i) => item.classList.toggle("is-active", i === active));
            items[active].scrollIntoView({ block: "nearest" });
            input.setAttribute("aria-activedescendant", items[active].id);
        };

        // Some pages set select.value from code (for example Edit User): keep the text box in step.
        Object.defineProperty(select, "value", {
            configurable: true,
            get() { return nativeValue.get.call(this); },
            set(value) { nativeValue.set.call(this, value); sync(); }
        });
        select.form?.addEventListener("reset", () => setTimeout(sync));
        select.addEventListener("focus", () => input.focus());

        input.addEventListener("focus", () => { input.select(); });
        input.addEventListener("click", () => { if (list.hidden) open(""); });
        input.addEventListener("input", (event) => { event.stopPropagation(); open(input.value); });
        input.addEventListener("change", (event) => event.stopPropagation());
        input.addEventListener("keydown", (event) => {
            if (event.key === "ArrowDown" || event.key === "ArrowUp") {
                event.preventDefault();
                if (list.hidden) open("");
                move(event.key === "ArrowDown" ? 1 : -1);
            } else if (event.key === "Enter" && !list.hidden) {
                event.preventDefault();
                const items = list.querySelectorAll(".picker-option");
                const item = items[active] || (items.length === 1 ? items[0] : null);
                if (item) pick(item.dataset.value);
            } else if (event.key === "Escape" && !list.hidden) {
                event.preventDefault();
                event.stopPropagation();
                sync();
                close();
            }
        });
        // Leaving with an empty box clears the choice; unfinished text goes back to the current choice.
        input.addEventListener("blur", () => {
            if (input.value.trim() === "" && select.value !== "" && select.options[0]?.value === "") pick("");
            else { sync(); close(); }
        });
        list.addEventListener("mousedown", (event) => {
            event.preventDefault();
            const item = event.target.closest(".picker-option");
            if (item) pick(item.dataset.value);
        });
        list.addEventListener("click", (event) => event.preventDefault());

        sync();
    });
});
