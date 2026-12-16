# AstraTrack design guide

How the AstraTrack screens look and behave, and the rules a change must keep. Written from the shipped CSS after the December 2026 UI/UX audit ([docs/ui-audit/FINDINGS.md](docs/ui-audit/FINDINGS.md)).

## Where styles live

| File | Used by |
|---|---|
| `public/assets/css/theme.css` | every app page (admin, staff, client): tokens, shared components, the phone **touch block** |
| `public/assets/css/<page>.css` | one screen or area (`billing.css`, `forecasting.css`, `staff.css`, …) |
| `public/assets/css/driver.css` | the driver app (`driver-layout`) |
| `public/assets/taste/system.css` + `resources/views/auth/partials/styles.blade.php` | landing page and sign-in pages |

Stylesheets are linked with a cache-buster: `{{ asset('assets/css/billing.css') }}?v=12`. **When you change a stylesheet, raise its `?v=` in every view that loads it.** Otherwise phones keep the old file. `npm run ui:check` fails if you forget.

## Tokens (`theme.css` `:root`)

Use these, not raw hex values. New raw hex in app CSS is flagged by `ui:check`.

| Token | Value | Use |
|---|---|---|
| `--color-primary` | `#395886` | buttons, links, active nav, focus ring |
| `--color-primary-hover` | `#2e476b` | primary hover |
| `--color-on-primary` | `#ffffff` | text on primary |
| `--color-ink` | `#1e2f4d` | headings, body text, sidebar |
| `--color-muted` | `#4f5f78` | secondary text |
| `--color-bg` | `#f0f3fa` | page background |
| `--color-surface` | `#ffffff` | cards |
| `--color-border` | `#c9d4ea` | card edges, dividers (decorative only) |
| `--color-border-input` | `#7d8da8` | text fields, selects (3:1 against white) |
| `--color-success` / `-text` | `#25844c` / `#1e7a46` | paid, delivered |
| `--color-warning` / `-text` | `#a86b12` / `#8a5a00` | pending, due soon |
| `--color-danger` | `#b42318` | the one red: errors, overdue, delete |
| `--color-info` / `-text` | `#148599` / `#0e6e80` | in transit, informational |

Type is Fira Sans (`--font-text`), with Fira Code (`--font-mono`) for reference numbers. Body text is at least 14 px, and nothing is smaller than 12 px.

Breakpoints:
- **phone:** `max-width: 640px`
- **compact:** `480px`
- **tablet:** `860px`
- **wide:** `min-width: 1024px`

## Layouts

`<x-app-layout title="…" active="…">` wraps every admin, staff and client page. It has these variants:

| Prop | When |
|---|---|
| *(default)* | page header with breadcrumbs: `:breadcrumbs="[['Dashboard', route('admin.dashboard')], ['Search', null]]"` |
| `legacy-dashboard` | dashboards with the search bar in the header |
| `profile-header` | profile/account screens |
| `plain-layout` | **avoid**: no top bar or menu on phones (the admin search page had to be moved off it) |

`<x-driver-layout>` is the driver app. It has a bottom tab bar, and its main actions are pinned above it.

## Shared patterns

- **Buttons:** `.btn` (primary), `.btn-outline`, `.btn-sm`, `.icon-btn`. An icon-only button needs `aria-label`:
  ```blade
  <button class="icon-btn" type="submit" aria-label="{{ __('Logout') }}"><svg class="i"><use href="#i-logout"></use></svg></button>
  ```
- **Cards:** `.card`, `.fcard`, `.stat`. The layout fades in cards below the fold as they scroll into view (`app_reveal.js`). Cards on screen at load are never hidden. Don't add CSS that hides content until a script runs: on a slow phone that's a blank page.
- **Tables:** On phones (≤640 px), table rows become cards. Each `td` shows its column name from `data-label`. `list_tools.js` fills a missing `data-label` from the header, but write it yourself where the header is an icon:
  ```blade
  <td data-label="{{ __('Reference') }}"><a class="row-link" href="…">AST-2026-0149</a></td>
  ```
- **Tabs:** `.tabs` / `.report-tabs` scroll sideways on phones (they don't wrap), and `tab_scroll.js` keeps the active tab in view.
- **Forms:**
  - Every field has a visible `<label>`.
  - Phone fields use `phone_input.js`.
  - Set `autocomplete` (`name`, `email`, `tel`, `current-password`, `new-password`).
  - Number fields for money and weight get `inputmode="decimal"`.
  - Show errors under the field with `aria-invalid` + `aria-describedby`, and move focus to the first error.
  - Disable the submit button and show "Saving…" while the form sends.
- **Dialogs:** `<dialog>` with a close control named `aria-label="Close"`. The touch block makes it 44 px.
- **Error pages:** `errors/layout.blade.php` (403/404/405/419/429/500/503).

## Motion and loading

Every wait should show something, and nothing in the background should cost more than it needs to.

**Timings** (`theme.css` `:root`):

| Token | Value | Use |
|---|---|---|
| `--m-fast` | 120ms | press, hover |
| `--m-base` | 200ms | show / hide |
| `--m-slow` | 320ms | panels |
| `--m-ease` | `cubic-bezier(.16, 1, .3, 1)` | everything |

Animate only `transform` and `opacity`. Animating `width`, `height`, `top` or `margin` makes the browser re-lay out the page on every frame.

**Which feedback to use:**

| Wait | Use | Comes from |
|---|---|---|
| under 300 ms | nothing (a flash is worse than a pause) | — |
| a form is sending | the button's busy state: spinner + "Saving…" for save buttons, and a second press is ignored | `busy_forms.js`, automatic for every POST form; opt out with `data-no-busy` |
| the next page is loading | the thin top bar, after 300 ms | `nav_progress.js`, automatic; opt out with `data-no-progress` |
| a part of the page is loading | `aria-busy="true"` on it, plus `<span class="spin" aria-hidden="true"></span>` | `theme.css` (`driver.css` on driver pages) |

There is one spinner, `.spin`, and it takes the text color. Don't add new `@keyframes` spinners. With reduced motion turned on, it shows "…" instead of turning.

**Never hide content until a script runs.** On a slow phone that's a blank page. Loading states are added by script, never assumed by CSS (Task 8 of the UI audit).

**Live updates go through `LivePoll`** (`live_poll.js`, loaded in both layouts):

```js
document.addEventListener('DOMContentLoaded', () => {
    const live = LivePoll.start({
        url: '/admin/live/version',              // small JSON; answer 304 when unchanged
        every: 15000,                            // max: 120000, idleStop: 30 min by default
        onData: data => changed(data) ? (refresh(), true) : false,   // false = nothing new, wait longer
    });
});
```

`LivePoll` waits longer while nothing changes, pauses in a hidden tab, stops when nobody uses the page or the session ends, and never sends two requests at once. Don't write your own `setInterval` polling (`ui:check` fails it). Endpoints it polls should be cheap: cache the answer, send an `ETag`, and answer `304` when it matches. See `Admin\LiveVersionController` and `ShipmentVersionController`.

**Driver GPS:** track only while the page is on screen and the trip is on the way. Send a position at most every 30 s, and only after moving 50 m or every 2 min. When the trip isn't on the way, take one rough fix and stop (`delivery_map.js`).

**Heavy libraries load only where they're used:** intl-tel-input loads when a phone field exists (`phone_input.js`), and Chart.js is `defer` and only on chart pages.

## Rules every screen keeps

Check each change at **1440 px and 375 px**:

1. **No sideways scroll** at 375 px. Wide tables become cards; tabs scroll inside their own row.
2. **Tap targets are 44×44 px** on phones and touch screens. Add the selector to the touch block at the end of `theme.css` (`@media (pointer: coarse), (max-width: 640px)`) instead of resizing it for desktop.
3. **Form inputs use 16 px text** on phones, or iOS zooms in when the field is focused.
4. **One `<h1>` per page**, and heading levels don't skip.
5. **Everything has a name:** labels on fields, `alt` on images (`alt=""` if decorative), `aria-label` on icon-only controls. A field must not be labelled only by an `aria-hidden` icon.
6. **Never block zoom** in the viewport meta.
7. **Visible focus:** keep the focus ring and never remove `outline` without a replacement.
8. **Respect reduced motion:** wrap entrance animations in `@media (prefers-reduced-motion: no-preference)`. Don't hide the page's largest content (the hero image, the first cards) behind an animation or a script.
9. **Role isolation:** a page for one role returns the styled 403 to another role. Another user's record returns 404.

### Severity when you find a problem

| | Meaning | Action |
|---|---|---|
| **P0** | blocks a task, or a WCAG A/AA failure on a main path | fix before merging |
| **P1** | broken or confusing on a main path (e.g. a phone layout that squeezes text word by word, 20 px buttons) | fix before merging |
| **P2** | polish | log it in `docs/ui-audit/FINDINGS.md` |

Performance budget (phone): **LCP < 2.5 s, CLS < 0.1, INP < 200 ms**.

## Before you merge

```powershell
npm run ui:check
```

It needs only Node and git, and checks the whole tree plus what your branch changes compared with `origin/main`:

| Rule | Fails when |
|---|---|
| `viewport-zoom` | a viewport meta blocks zoom |
| `img-alt` | an `<img>` has no `alt` |
| `icon-button-name` | an icon-only `<button>`/`<a>` has no `aria-label`/`title` |
| `field-name` | a field's only label is an `aria-hidden` icon |
| `login-route` | a link goes to `/login.php` instead of `route('login')` |
| `cache-bust` | a stylesheet changed but no view raised its `?v=` |
| `no-raw-hex` | *(warning; `--strict` fails)* new CSS uses a raw colour instead of a token |
| `no-setinterval` | a script polls with `setInterval` instead of `LivePoll` |
| `shared-scripts` | a layout stops loading `busy_forms.js`, `nav_progress.js` or `live_poll.js` |
| `infinite-animation` | *(warning)* an endless CSS animation other than the shared spinner |
| `layout-animation` | *(warning)* a transition or `@keyframes` animates width/height/position/margin |

GitHub runs the same check on every pull request that touches views, CSS or JS (`.github/workflows/ui.yml`).

`ui:check` reads the code; it doesn't open a browser. For layout, still look at the page at 1440 and 375 px. A browser suite (Playwright + axe + Lighthouse) was planned but not built (Task 0 of `docs/superpowers/plans/2026-12-15-ui-ux-audit.md`). Add it when the project can take the extra dependencies.
