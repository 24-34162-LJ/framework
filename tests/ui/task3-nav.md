# Task 3 — navigation progress bar

Run in the browser pane on http://127.0.0.1:8080 (any app page, signed in). Rule: the bar's 300 ms timer re-checks `event.defaultPrevented` before showing, so a click a script cancelled never shows it.

```js
const a = Object.assign(document.createElement('a'), { href: '/notifications' }); document.body.append(a);
const stay = e => e.preventDefault(); document.addEventListener('click', stay);   // cancelled navigation
a.click(); await new Promise(r => setTimeout(r, 350));
const cancelledHidden = !document.getElementById('navProgress')?.classList.contains('is-on');
document.removeEventListener('click', stay);
window.__navProgress.start();                         // test hook: same path a real navigation takes
await new Promise(r => setTimeout(r, 350));
const shown = document.getElementById('navProgress').classList.contains('is-on');
window.dispatchEvent(new PageTransitionEvent('pageshow', { persisted: true }));
const cleared = !document.getElementById('navProgress').classList.contains('is-on');
a.remove(); ({ cancelledHidden, shown, cleared })
```

Expected: all `true`.

Manual check: turn on DevTools network throttling ("Slow 4G") and click a sidebar link. The bar appears after about 0.3 s. It doesn't appear on fast loads, on export/download links, or on `#` links.

Result 2026-12-15: all three checks passed. `#x` links and `?export=` links didn't start the bar. Its height is 3px and its color is primary (`rgb(57, 88, 134)`). The pane can't slow the network, so the bar was started with the test hook and inspected over the sidebar and the header. It now has a light 1px edge because it was nearly invisible on the dark sidebar.
