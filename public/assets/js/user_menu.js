/*
 * FILE PURPOSE
 * File   : public/assets/js/user_menu.js
 * Feature: Core
 * Purpose: Closes the top-right account menu (<details data-user-menu>) on outside click or Escape.
 */

(() => {
    const menus = () => document.querySelectorAll("details[data-user-menu][open]");
    document.addEventListener("click", (event) => {
        menus().forEach((menu) => { if (!menu.contains(event.target)) menu.open = false; });
    });
    document.addEventListener("keydown", (event) => {
        if (event.key !== "Escape") return;
        menus().forEach((menu) => { menu.open = false; menu.querySelector("summary")?.focus(); });
    });
})();

/* Currency picker in the account menu: type a code or name ("usd", "yen"), pick with click, Enter or arrows */
(() => {
    const form = document.querySelector("[data-currency-picker]");
    if (!form) return;
    const combo = form.querySelector(".currency-combo");
    const input = form.querySelector("#currencySearch");
    const list = form.querySelector("#currencyList");
    const select = form.querySelector(".currency-fallback");
    const items = [...list.querySelectorAll("li")];
    const label = (li) => `${li.dataset.code} · ${li.querySelector("span").textContent}`;
    const current = items.find((li) => li.getAttribute("aria-selected") === "true");
    let active = -1;

    combo.hidden = false;
    select.hidden = true;

    const visible = () => items.filter((li) => !li.hidden);
    const setActive = (index) => {
        const shown = visible();
        items.forEach((li) => li.classList.remove("active"));
        active = Math.max(-1, Math.min(index, shown.length - 1));
        const li = shown[active];
        if (li) { li.classList.add("active"); li.scrollIntoView({ block: "nearest" }); input.setAttribute("aria-activedescendant", li.id); }
        else input.removeAttribute("aria-activedescendant");
    };
    const open = (show) => {
        list.hidden = !show;
        input.setAttribute("aria-expanded", String(show));
    };
    const filter = () => {
        const q = input.value.trim().toLowerCase();
        items.forEach((li) => {
            const text = (li.dataset.code + " " + li.textContent).toLowerCase();
            li.hidden = q !== "" && !text.includes(q);
        });
        open(true);
        setActive(q ? 0 : -1);
    };
    const choose = (li) => {
        if (!li) return;
        input.value = label(li);
        open(false);
        if (li === current) return;
        select.value = li.dataset.code;
        form.submit();
    };
    const reset = () => { input.value = current ? label(current) : ""; open(false); };

    input.addEventListener("focus", () => { input.select(); items.forEach((li) => { li.hidden = false; }); open(true); setActive(-1); });
    input.addEventListener("input", filter);
    input.addEventListener("keydown", (event) => {
        if (event.key === "ArrowDown") { event.preventDefault(); if (list.hidden) filter(); setActive(active + 1); }
        else if (event.key === "ArrowUp") { event.preventDefault(); setActive(active - 1); }
        else if (event.key === "Enter") { event.preventDefault(); choose(visible()[active] || (visible().length === 1 ? visible()[0] : null)); }
        else if (event.key === "Escape" && !list.hidden) { event.stopPropagation(); reset(); }
    });
    list.addEventListener("mousedown", (event) => event.preventDefault()); // keep focus in the box
    list.addEventListener("click", (event) => choose(event.target.closest("li")));
    input.addEventListener("blur", () => setTimeout(reset, 0));
})();

/* Language picker in the account menu: saves as soon as a language is chosen */
document.querySelectorAll("[data-language-picker]").forEach((select) => {
    select.addEventListener("change", () => select.form.requestSubmit());
});
