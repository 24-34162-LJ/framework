/*
 * FILE PURPOSE
 * File   : public/assets/js/list_tools.js
 * Feature: Core
 * Purpose: Small helpers for long lists on every app page.
 *          data-more="10"        show 10 items, then a "Show all" button (headings are not counted)
 *          data-more-phone="8"   the same, on phones only
 *          data-export           a download link that shows "Preparing" until the file is ready
 */

(() => {
    "use strict";
    const opened = new Set(); // lists the user expanded, kept when a live page redraws itself

    const setUp = () => {
        document.querySelectorAll("[data-more], [data-more-phone]").forEach((box, number) => {
            if (box.dataset.moreReady) return;
            box.dataset.moreReady = "1";
            const phone = box.hasAttribute("data-more-phone");
            if (phone && !window.matchMedia("(max-width: 640px)").matches) return;
            const limit = Number(phone ? box.dataset.morePhone : box.dataset.more) || 10;
            const items = [...box.children].filter((el) => !/^(H[1-6]|HEADER)$/.test(el.tagName));
            if (items.length <= limit) return;

            const key = (box.id || "list") + number;
            const anchor = box.closest("table") || box;
            const button = document.createElement("button");
            button.type = "button";
            button.className = "list-more";
            const draw = () => {
                const open = opened.has(key);
                items.slice(limit).forEach((el) => el.classList.toggle("is-more-hidden", !open));
                button.textContent = open ? "Show less" : `Show all ${items.length}`;
                button.setAttribute("aria-expanded", String(open));
            };
            button.addEventListener("click", () => {
                if (!opened.delete(key)) opened.add(key);
                else box.scrollIntoView({ block: "nearest" });
                draw();
            });
            if (anchor.tagName === "TABLE") anchor.after(button);
            else box.append(button);
            draw();
        });
    };

    document.addEventListener("click", async (event) => {
        const link = event.target.closest("a[data-export]");
        if (!link || event.ctrlKey || event.metaKey || event.shiftKey) return;
        event.preventDefault();
        if (link.getAttribute("aria-busy") === "true") return;
        const original = link.innerHTML;
        link.setAttribute("aria-busy", "true");
        link.textContent = "Preparing…";
        try {
            const response = await fetch(link.href, { credentials: "same-origin" });
            if (!response.ok || !/csv/.test(response.headers.get("Content-Type") || "")) throw new Error("not a file");
            const name = /filename="?([^";]+)/.exec(response.headers.get("Content-Disposition") || "");
            const url = URL.createObjectURL(await response.blob());
            const save = document.createElement("a");
            save.href = url;
            save.download = name ? name[1] : "export.csv";
            save.click();
            setTimeout(() => URL.revokeObjectURL(url), 10000);
        } catch (error) {
            window.location.assign(link.href); // fall back to a normal download
        } finally {
            link.innerHTML = original;
            link.removeAttribute("aria-busy");
        }
    });

    document.addEventListener("DOMContentLoaded", () => {
        setUp();
        const main = document.getElementById("mainContent") || document.body;
        let timer = 0;
        new MutationObserver(() => { clearTimeout(timer); timer = setTimeout(setUp, 60); }).observe(main, { childList: true, subtree: true });
    });
})();
