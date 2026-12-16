# Task 8 — load heavy libraries only where used

Run in the browser pane on http://127.0.0.1:8080, signed in as admin.

## A. No phone field → no phone library

On /admin/activity:

```js
performance.getEntriesByType('resource').filter(e => /intl-tel-input/.test(e.name)).length
```

Expected: `0` (it used to be 2).

## B. A page with a phone field still gets it

On /account, after about 1 s:
- the tel input sits inside `.iti` with a flag button
- its `aria-label` is "Mobile number"
- the intl CSS `<link>` comes before `phone_input.css`
- when the form is sent (block it with a `window` submit listener), the hidden `phone` field is `+63…`

## C. A script sets the phone before the library arrives

On /admin/users, `PhoneInput.set(input, '09181112222')` followed by `init` keeps the value and formats it once the library loads: the field shows `918 111 2222` and the hidden field is `+639181112222`.

## D. Charts still draw with Chart.js deferred

On /admin/dashboard, /admin/reports and /admin/reports/forecasting:

```js
[...document.querySelectorAll('canvas')].map(c => !!Chart.getChart(c))
```

Expected: all `true`.

Result 2026-12-15: A–D passed. In a sweep of 13 main admin pages, 10 no longer download intl-tel-input. The three with a phone field (/account, /admin/users, /shipments/151) still load it.
