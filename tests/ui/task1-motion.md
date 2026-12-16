# Task 1 — motion tokens and the shared spinner

Run in the browser pane on http://127.0.0.1:8080, signed in as admin. Paste each script into the console.

## A. Tokens and `.spin` (any app page, e.g. /account)

```js
const s = getComputedStyle(document.documentElement);
const el = Object.assign(document.createElement('span'), { className: 'spin' }); document.body.append(el);
const r = { fast: s.getPropertyValue('--m-fast').trim(), base: s.getPropertyValue('--m-base').trim(),
            anim: getComputedStyle(el).animationName };
el.remove(); r
```

Expected: `{ fast: '120ms', base: '200ms', anim: 'at-spin' }`

## B. Page spinners use the shared animation and stop under reduced motion

On /shipments/151, the `sf-spin` animation is `at-spin`. On /admin/identity, the `idv-spinner` animation is `at-spin`.

With DevTools "Emulate CSS prefers-reduced-motion: reduce" turned on, `.spin`, `.sf-spin` and `.idv-spinner` have `animation-name: none`, and `.spin` shows "…".

Result 2026-12-15: A passed. B passed: both spinners use `at-spin`, and the reduced-motion rules are present in the page's styles. The pane cannot emulate reduced motion, so those rules were checked by reading the styles, not by seeing the spinner stop.
