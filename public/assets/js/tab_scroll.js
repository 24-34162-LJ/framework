/*
 * FILE PURPOSE
 * File   : public/assets/js/tab_scroll.js
 * Feature: Core
 * Purpose: Status filter row (.tabs) on phones: fades the edge that has hidden filters
 *          and scrolls the selected filter into view.
 */
(() => {
    'use strict';

    document.querySelectorAll('.tabs, .report-tabs').forEach((bar) => {
        const edges = () => {
            const max = bar.scrollWidth - bar.clientWidth;
            bar.classList.toggle('has-left', bar.scrollLeft > 2);
            bar.classList.toggle('has-right', bar.scrollLeft < max - 2);
        };

        const active = bar.querySelector('.tab.active, a.active');
        if (active && bar.scrollWidth > bar.clientWidth) {
            const b = bar.getBoundingClientRect(), t = active.getBoundingClientRect();
            bar.scrollLeft += (t.left - b.left) - (b.width - t.width) / 2;
        }

        edges();
        bar.addEventListener('scroll', edges, { passive: true });
        window.addEventListener('resize', edges);
    });
})();
