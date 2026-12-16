/*
 * FILE PURPOSE
 * File   : public/assets/js/search_suggest.js
 * Feature: Core
 * Purpose: Suggestion dropdown for every search bar marked with data-suggest="shipment,client,...".
 */
document.addEventListener("DOMContentLoaded", () => {
    const url = document.querySelector('meta[name="suggest-url"]')?.content;
    if (!url) return;

    document.querySelectorAll("input[data-suggest]").forEach((input, n) => {
        const list = document.createElement("ul");
        let items = [], active = -1, timer, request;
        list.className = "suggest-list";
        list.id = "suggest-" + n;
        list.setAttribute("role", "listbox");
        list.setAttribute("aria-label", t("Suggestions"));
        list.hidden = true;
        document.body.append(list); // outside cards, so overflow never clips it
        input.autocomplete = "off";
        input.setAttribute("role", "combobox");
        input.setAttribute("aria-autocomplete", "list");
        input.setAttribute("aria-expanded", "false");
        input.setAttribute("aria-controls", list.id);

        const place = () => {
            const box = input.getBoundingClientRect();
            const page = document.documentElement.clientWidth;
            const width = Math.min(Math.max(box.width, 260), page - 16);
            list.style.width = width + "px";
            list.style.left = Math.max(8, Math.min(box.left, page - width - 8)) + scrollX + "px";
            list.style.top = box.bottom + scrollY + 6 + "px";
        };
        const close = () => {
            clearTimeout(timer);
            request?.abort();
            list.hidden = true;
            active = -1;
            input.setAttribute("aria-expanded", "false");
            input.removeAttribute("aria-activedescendant");
        };
        const highlight = (index) => {
            active = index;
            [...list.children].forEach((row, i) => row.setAttribute("aria-selected", String(i === index)));
            input.setAttribute("aria-activedescendant", list.children[index].id);
            list.children[index].scrollIntoView({ block: "nearest" });
        };
        const choose = (index) => {
            input.value = items[index].value;
            close();
            input.form?.requestSubmit();
        };
        const label = (text, query) => {
            const span = document.createElement("span");
            const at = text.toLowerCase().indexOf(query.toLowerCase());
            span.className = "suggest-value";
            if (at < 0) {
                span.textContent = text;
                return span;
            }
            const mark = document.createElement("mark");
            mark.textContent = text.slice(at, at + query.length);
            span.append(text.slice(0, at), mark, text.slice(at + query.length));
            return span;
        };
        const load = async (query) => {
            const controller = request = new AbortController();
            const params = new URLSearchParams({ q: query, kinds: input.dataset.suggest });
            if (input.dataset.suggestClient) params.set("client", input.dataset.suggestClient);
            try {
                const res = await fetch(url + "?" + params, {
                    headers: { Accept: "application/json" },
                    credentials: "same-origin",
                    signal: controller.signal
                });
                const found = res.ok ? await res.json() : [];
                if (controller.signal.aborted || document.activeElement !== input) return;
                items = found;
                if (!items.length) return close();
                list.replaceChildren(...items.map((item, i) => {
                    const row = document.createElement("li");
                    const text = document.createElement("span");
                    const hint = document.createElement("small");
                    const type = document.createElement("span");
                    row.id = list.id + "-" + i;
                    row.setAttribute("role", "option");
                    row.setAttribute("aria-selected", "false");
                    text.className = "suggest-text";
                    hint.textContent = item.hint;
                    type.className = "suggest-type";
                    type.textContent = item.type;
                    text.append(label(item.value, query), hint);
                    row.append(text, type);
                    row.addEventListener("click", () => choose(i));
                    return row;
                }));
                active = -1;
                list.hidden = false;
                input.setAttribute("aria-expanded", "true");
                place();
            } catch (error) {
                if (error.name !== "AbortError") close(); // search still works without suggestions
            }
        };

        list.addEventListener("mousedown", (e) => e.preventDefault()); // keep focus in the input
        input.addEventListener("input", () => {
            close();
            const query = input.value.trim();
            if (query.length >= 2) timer = setTimeout(() => load(query), 200);
        });
        input.addEventListener("keydown", (e) => {
            if (list.hidden || e.isComposing) return;
            if (e.key === "ArrowDown" || e.key === "ArrowUp") {
                e.preventDefault();
                const step = e.key === "ArrowDown" ? 1 : -1;
                highlight(active < 0 ? (step > 0 ? 0 : items.length - 1) : (active + step + items.length) % items.length);
            } else if (e.key === "Enter" && active >= 0) {
                e.preventDefault();
                choose(active);
            } else if (e.key === "Escape") {
                e.preventDefault();
                close();
            }
        });
        input.addEventListener("blur", close);
        input.form?.addEventListener("submit", close);
        addEventListener("resize", () => {
            if (!list.hidden) place();
        });
    });
});
