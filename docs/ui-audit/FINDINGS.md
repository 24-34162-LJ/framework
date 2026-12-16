# UI/UX Audit Findings

Plan: `docs/superpowers/plans/2026-12-15-ui-ux-audit.md`. Severity: P0 blocks a task / WCAG A-AA fail · P1 broken or confusing on a main path · P2 polish.

Task 0 (automated suite) not run yet — Task 1 checked by hand with a scripted DOM check (overflow, tap size, labels, alt text, heading order, text size, zoom) at 1440 and 375 px.

## Task 1 — Public and auth pages (2026-12-15)

| Sev | Page | Viewport | Check | Problem | Fix | Status |
|---|---|---|---|---|---|---|
| P1 | landing | all | B-A3 | Footer jumped h2 → h4 (Services/Company/Contact) | `<h2 class="footer__title">`, same look via `system.css` | Fixed |
| P1 | landing | 375 | M-T1 | Logo 32×32, "Contact our office" / "See the 3 steps" 26 px tall | `.nav__logo, .link { min-height: 44px }` on touch / ≤639 px in `system.css` | Fixed |
| P1 | login | 375 | M-T1 | "Forgot password?" 22 px tall, logo 28 px | `.auth__link` and `.auth__bar .nav__logo` min-height 44 px | Fixed |
| P1 | forgot-password | 375 | M-T1 | Bottom "Back to sign in" 17 px tall | same `.auth__link` fix | Fixed |
| P2 | forgot-password | all | B-N3 | "Back to sign in" links used legacy `/login.php` | `route('login')` | Fixed |
| P2 | forgot-password | all | B-C2 | "Back to sign in" appears twice (top bar + under form) | keep one | Open |
| P2 | errors/* | all | B-C1 | Signed-out visitors see "Go to my dashboard" (leads to sign-in) | show "Sign in" when guest | Open |
| — | landing | all | B-S2 | Hero and cards fade in via animation; if JS/animation stalls, content stays hidden | consider no-JS / reduced-motion fallback | Watch |

Passed: no horizontal scroll at 375 px on any page · one h1 per page · all images have alt · no text under 12 px · zoom not blocked · `lang="en"` · login/reset inputs 16 px with labels and correct `autocomplete` (password managers work) · login errors inline under fields, `aria-invalid` + `aria-describedby`, focus moves to first error · 404 page clear with two exits.

## Task 2 — Admin dashboard, reports, forecasting, activity, search (2026-12-15)

Signed in as the admin test account. Checked at 1440 and 375 px.

| Sev | Page | Viewport | Check | Problem | Fix | Status |
|---|---|---|---|---|---|---|
| P1 | admin/search | 375 | M-N1 / B-N3 | Used `plain-layout`: no top bar, no menu button, no breadcrumb. On a phone the only way out was the browser Back button | Standard layout + breadcrumbs, loads `staff.css`/`shipments.css` like other admin pages, content wrapped in `.page`; removed page-level `.main` overrides | Fixed |
| P1 | admin/search | 375 | M-T1 | Result links 18 px tall | `.search-result a` min-height 44 px | Fixed |
| P2 | admin/search | 1440 | W-L2 | Search box shrank to 189 px (suggest wrapper wasn't stretching) | `.record-search-form > .picker { flex: 1 }`, input 16 px / 44 px | Fixed |
| P1 | reports, forecasting (all report tabs) | 375 | M-N2 | Report tabs wrapped onto 3 rows (148 px) | One sideways-scrolling row on ≤640 px, 44 px tabs, edge fade; `tab_scroll.js` now also scrolls the active `.report-tabs` link into view | Fixed |
| P1 | admin/reports | 375 | M-T1 | "Pause" live-update button 25 px tall | min-height 44 px on touch / ≤640 px | Fixed |
| P1 | forecasting | 375 | M-T1 | "Customers to watch" links 20 px tall | min-height 44 px on ≤640 px | Fixed |
| P2 | forecasting | 375 | M-D1 | Chart 340 px tall on phone | `.fc-chart-wrap` 340 px desktop / 280 px phone | Fixed |
| P2 | forecasting | all | B-A6 | Chart canvas had `aria-label` but no `role="img"` | added `role="img"` | Fixed |
| P2 | all admin pages | 375 | M-T1 | Bell button 40×40 (shared top bar, `admin.css .icon-btn`) | 44 px — do in shared-layout pass (Task 0) | Open |
| P2 | admin/dashboard | 375 | M-D2 | Forecast table scrolls inside its card; trend column hidden until scrolled | show fewer columns or stacked rows on phone | Open |
| P2 | forecasting, reports | all | perf | Chart.js loaded from CDN | self-host (Task 0 / Task 8) | Open |

Passed: one h1 per page, no heading skips, no text under 12 px, all visible fields labelled (the overview client picker's native select is a hidden `aria-hidden` backing field behind a labelled combobox), no sideways page scroll at 375 px, form inputs 16 px on phone, activity table scrolls inside `.report-table-wrap`, reports chart 270 px with `role="img"`, 2026-12-15 forecasting layout fixes confirmed on the live page.

## Task 3 — Admin management: shipments, clients, users, ID verification, archive (2026-12-15)

Checked at 1440 and 375 px, plus the Add User and Add Client dialogs on a phone.

| Sev | Page | Viewport | Check | Problem | Fix | Status |
|---|---|---|---|---|---|---|
| P0 | admin/activity, admin/archive (+ report tables) | 375 | M-L1 / M-D2 | Phone CSS (`staff.css`) stacks rows into cards, but `.activity-table` (760 px) / `.report-table` (850 px) kept their desktop min-width, so each card was 760 px wide in a scroll box. Values are right-aligned, so the activity list showed **only empty lines**, and the archive "Nothing archived here." was off-screen | `reports.css`: min-width 0 on ≤640 px | Fixed |
| P1 | activity, archive, reports tables | 375 | B-A4 / M-D2 | Stacked cards showed values with no field names (no `data-label` on cells) | `list_tools.js` fills `data-label` from the column header when a cell has none | Fixed |
| P1 | admin/clients, admin/users | 375 | M-T1 | Row buttons 32 px (clients) / 36 px (users) tall | shared touch block in `theme.css`: `.cm-btn`, `.act` min 44×44 | Fixed |
| P1 | admin/shipments | 375 | M-T1 | "Assign" 26 px, "⋮" 27 px wide, pager "Go" 36 px, row checkboxes 20 px | same `theme.css` block (44 px; checkboxes 24 px = WCAG 2.5.8 AA) | Fixed |
| P1 | Add User / Add Client dialogs | 375 | M-O3 / M-T1 | Close "×" 15×28 and 13 px wide | `dialog .x` / `dialog [aria-label=Close]` min 44×44 on touch | Fixed |
| P1 | Add Client (and every phone field) | all | B-A4 | intl-tel-input puts the flag button first inside the wrapping `<label>`, so the label named the button and the number box had no name | `phone_input.js` gives the box `aria-label` from the label text | Fixed |
| P2 | admin/users | all | B-N3 | Bell hidden (`:show-notifications="false"`), unlike every other admin page | bell turned on | Fixed |
| P2 | all admin pages | 375 | M-T1 | Bell 40×40 (carried over from Task 2) | `.icon-btn` 44×44 on touch in `theme.css` | Fixed |
| P1 | admin/identity/{id} | 375 | M-T1 | "View user account", "View client company", "Open full size" 18 px tall | `identity.css` min-height 44 px on touch | Fixed |
| P2 | admin/identity | 375 | M-T1 | "View all IDs" 28 px plain link | styled as `.btn` | Fixed |
| P2 | admin/users | all | B-N1 | Uses `legacy-dashboard` header: no breadcrumb, unlike other admin pages | move to standard layout | Open |
| P2 | admin/clients | 1440 | W-L1 | Company names wrap to 3 lines in a narrow column; empty Phone column takes space | widen name column / hide empty column | Open |
| P2 | admin/clients | all | B-H1 | Red "Deactivate" on every row competes with View/Edit | move into a "More" menu like users | Open |
| P2 | Add User dialog | all | B-F1 | Full name / email lack `autocomplete` hints | `autocomplete="name"` / `"email"` (admin is creating someone else's account, so low value) | Open |
| P2 | admin/identity/{id} | 375 | B-N1 | Top bar title shows only "#2" | "ID check #2" | Open |

Passed: one h1 per page, no heading skips, no text under 12 px, all fields labelled (after the phone fix), no sideways page scroll at 375 px, form inputs 16 px on phone, shipments rows become readable cards, dialogs fit the phone screen with focus moved inside and Save/Cancel reachable, ID images have descriptive alt text, empty states on identity and archive are clear. Desktop layout of tables re-checked after the shared changes: unchanged.

## Task 4 — Shipment pages, billing, transactions, notifications, account (2026-12-15)

Checked at 1440 and 375 px: shipments create / show / edit, summary, delivery receipt, shipment requests, billing, transactions, notifications, My Account. Create form opened in manual mode on a phone.

| Sev | Page | Viewport | Check | Problem | Fix | Status |
|---|---|---|---|---|---|---|
| P1 | shipments/create | 375 | M-L2 / M-X3 | Fields stayed two-up (Client + Assigned staff), so placeholders were cut off ("Select or type a cl…") | `.three-col` one column on ≤480 px | Fixed |
| P1 | shipments/create | 375 | M-T1 | Sticky footer Save / Cancel 36–38 px | 44 px on touch / ≤640 px | Fixed |
| P1 | shipments/edit | 375 | M-L2 | "This shipment is Delivered" banner squeezed into three narrow columns; text wrapped word by word | banner wraps on ≤640 px, status line moves under the message | Fixed |
| P2 | shipments/{id} | 375 | M-T1 | Section tabs (Overview, Customs…) 40 px | added to shared touch block in `theme.css` → 44 px | Fixed |
| P2 | shipment-requests | 375 | M-T1 | "View all requests" plain 28 px link, text not translatable | `.btn` + `__()` | Fixed |
| P2 | shipments/edit | 375 | B-F1 | Weight, CBM and freight amount are `type=number` with no `inputmode="decimal"` (iOS shows the wrong keypad) | add `inputmode="decimal"` | Open |
| P2 | transactions | 375 | B-A4 | The two date filters show only "mm/dd/yyyy" — no visible "From" / "To" | visible labels | Open |
| P2 | billing, transactions | 375 | M-T1 | Row reference links 38–40 px (above the 24 px AA minimum, below 44) | pad to 44 px | Open |
| P2 | shipments/create | 375 | B-N3 | Top bar has no bell, unlike other pages | check layout variant | Open |
| P2 | account | all | B-F1 | Read-only email field has no `autocomplete` | low value (read-only) | Open |

Passed: one h1 per page, no heading skips, no text under 12 px, every field labelled, inputs 16 px on phone, no sideways scroll at 375 px; Save on create/edit is disabled until required details are filled (status line says why) and both lock the button with "Saving…" on submit, so a double tap or slow network can't create duplicates (Review Focus 5); My Account uses `name` / `current-password` / `new-password` autocomplete (password managers work); summary and delivery receipt fit a phone and have print styles; billing and transactions tables become cards on a phone; notifications list readable with clear "View shipment" links.

## Task 5 — Staff pages and role isolation (2026-12-15)

Signed in as the staff test account. Checked at 1440 and 375 px: staff dashboard (incl. Shipment Tracking), staff shipments, the 403 page; opened every admin-only URL as staff.

| Sev | Page | Viewport | Check | Problem | Fix | Status |
|---|---|---|---|---|---|---|
| P1 | staff dashboard | all | B-A1 | Track input's label held only the decorative ⌕ (aria-hidden), so its only name was the placeholder; error not tied to the field | `aria-label` "Shipment reference number" + `aria-describedby="trackError"` | Fixed |
| P2 | staff dashboard | all | B-F | Track input had no `name`, so a submit without JS sent no reference and landed on the raw JSON error | `name="ref"` | Fixed |
| P2 | staff dashboard | 375 | M-T1 | Reference buttons in Recent Shipments 40 px | added `.ref-button` to shared touch block → 44 px | Fixed |
| P2 | all app pages | 375 | M-T1 | Account menu (avatar) button in the top bar 36 px | added `.user-menu > summary.profile` to shared touch block → 44 px | Fixed |
| P2 | /staff/track | all | B-N | Opened directly (or with JS off) it shows raw JSON, not a page | render the result page when not requested by `fetch` | Open |
| P2 | staff dashboard | all | copy | Hint says "Check any shipment", but staff only find shipments assigned to them ("No shipment matches" for others) | reword to "your shipments" | Open |

Role isolation passed: staff menu shows only staff items; `/admin/users`, `/admin/reports`, `/admin/reports/forecasting`, `/admin/activity`, `/admin/archive`, `/admin/identity`, `/admin/search` all return a styled 403 "Access denied" page (44 px "Go to my dashboard" / "Home page", fits a phone); the top-bar search posts to the staff dashboard, not the admin search.

Also passed: one h1, no heading skips, no small text, all fields labelled, 16 px inputs, no sideways scroll; staff shipments list becomes cards on a phone with 44 px actions; Track handles empty (inline error, focus stays in the field), unknown (clear message) and valid references (result panel with progress timeline, 44 px close).

## Task 6 — Client portal (2026-12-15)

Signed in as the example client test account. Checked at 1440 and 375 px: home, My Shipments, shipment detail (`/client-management/clint_shipment.php?id=151`), Shipment Requests, Billing, Transactions, Notifications, My Profile; opened staff/admin URLs and another client's shipment as this client.

| Sev | Page | Viewport | Check | Problem | Fix | Status |
|---|---|---|---|---|---|---|
| P1 | My Profile | 375 | M-T1 | "Edit" address button 32 px, "Edit company details" / "+ Add address" 38 px, "View pin on map" 18 px | 44 px on touch / ≤640 px | Fixed |
| P2 | My Profile | 375 | M-T1 | ID-check consent checkbox drawn at 13 px (whole paragraph is its label, so it's tappable — but hard to see) | 22 px box | Fixed |
| P2 | My Shipments | 375 | M-T1 | Reference link in each card 20 px tall (each card also has a full-width "View Details" button) | pad link to 44 px | Fixed (Task 9) |
| P2 | Billing, Transactions | 375 | M-T1 | Row reference links 38–40 px (same as admin, Task 4) | shared fix | Open |
| P2 | — | all | naming | Client URLs carry typos (`client_dashbroad.php`, `clint_shipment.php`) — visible in the address bar and shared links | add correctly spelled routes, redirect old ones | Open |

Role isolation passed: client menu shows only client items (Home, Shipments, Requests, Billing, More); `/admin/*`, `/staff/*`, `/shipments/create` and the staff shipment page return a styled 403; another client's shipment (`/client/shipments/150`) returns 404 — it doesn't confirm the record exists; `/billing` and `/transactions` serve the client's own "My Billing & Payments" / "My Transactions" (9 rows = their 9 shipments).

Also passed: one h1, no heading skips, no small text, images have alt, every field labelled, 16 px inputs, no sideways scroll at 375 px; phone bottom navigation (Home, Shipments, Requests, Billing, More); shipment cards with full-width "View Details"; "Skip to main content" link present (hidden until focused).

## Task 7 — Driver pages (2026-12-15)

Signed in as the driver test account. Checked at 375 px first, then 1440: My Deliveries (Today / Upcoming / Done), delivery detail (on-the-way #93, scheduled #104, done #105), Notifications, My Account. No status buttons were pressed (they change real deliveries).

No P0 or P1 found — no code changes.

| Sev | Page | Viewport | Check | Problem | Suggested fix | Status |
|---|---|---|---|---|---|---|
| P2 | delivery detail | 375 | B-H (error prevention) | "I've arrived" / "Start trip" change the delivery on one tap with no undo or confirm; a pocket tap would notify the client | short undo toast, or confirm on "Can't deliver" only | Open |
| P2 | My Account | 375 | M-T1 | SMS / WhatsApp checkbox 20 px (label row is tappable) | 24 px box | Open |

Role isolation passed: `/admin/*`, `/staff/*`, `/shipments/{id}`, `/billing`, `/transactions`, `/shipment-requests` return a styled 403; another driver's delivery (`/driver/deliveries/94`) returns 404; a client URL redirects to `/driver`; own completed delivery (#105, in the Done tab) and its receipt open.

Also passed: one h1 per page, no heading skips, no small text, every field labelled, 16 px inputs, no sideways scroll; main actions 48 px and pinned above the bottom tab bar; bottom tab bar (Deliveries, Notifications, Account) never covers the last card; Logout icon button named and 48 px; map with "Directions" link and a clear "Turn on location" message; desktop shows a clean two-column layout.

## Task 8 — Performance (2026-12-15)

Lighthouse (`npm run ui:lh`) was part of the skipped Task 0, so the six pages were measured in the browser with the Performance APIs (LCP, CLS, FCP, TTFB, page weight, render-blocking files) at 375 px. **Caveat:** localhost, no network throttling — real phones on mobile data will be slower, so the numbers show where time goes, not final field values.

| Page | LCP before | LCP after | CLS | Weight | Notes |
|---|---|---|---|---|---|
| Landing `/` | 1,756 ms | **428 ms** (desktop 244 ms) | 0 | 910 KB | hero photo was held at opacity 0 by the scroll-reveal script |
| Login | 1,084 ms | — | 0 | 262 KB | text LCP delayed ~0.9 s by the entrance animation (P2) |
| Admin dashboard | 1,128 ms | **232 ms** | 0 | 396 KB | cards hidden until `app_reveal.js` ran |
| Forecasting | 724 ms | paints with the HTML | 0 | 499 KB | same cause |
| Client dashboard | — | **188 ms** | 0 | 538 KB | measured after the fix |
| Driver | 232 ms | — | 0 | 77 KB | already fast |

Server response when warm: 50–120 ms on every page (first hit after a cache clear 380–640 ms).

| Sev | Where | Problem | Fix | Status |
|---|---|---|---|---|
| P1 | landing | Hero photo (the LCP) sat at `opacity:0` until the deferred reveal script marked it `.is-in`, then faded 0.7 s; on a slow network the hero was blank for up to 3 s | hero taken out of the JS reveal; it uses its CSS-only entrance (zoom settle everywhere, the "door" wipe on ≥1024 px only, since the wipe also hides the LCP image for 0.9 s) | Fixed |
| P1 | all app pages (`app-layout`) | Head CSS hid **every** card until `app_reveal.js` (one of 14 deferred scripts) ran → blank dashboard on slow phones | only cards the script marks `.rv` are hidden; cards already on screen are left as painted (no flash, no re-fade); cards below the fold still fade in on scroll | Fixed |
| P2 | app pages | 12–14 render-blocking stylesheets per page (theme, admin, fonts, navbar, sidebar, notifications, search_suggest, intl-tel-input, phone_input, client_picker, mobile…) | bundle into one or two files at build time | Open |
| P2 | app pages | `intl-tel-input` CSS/JS and Chart.js load from cdn.jsdelivr.net on every page (extra DNS + TLS on mobile; stops working if the CDN is blocked) | self-host; load Chart.js only on chart pages, intl-tel-input only where a phone field exists | Open |
| P2 | login | Entrance animation delays the main text ~0.9 s | start visible, animate transform only | Open |
| P2 | landing | Below-fold photos (container-truck 1168 px, ship-at-sea ~180 KB) switch to eager loading after `load` by design; on metered data that is ~370 KB a visitor may never scroll to | keep lazy on phones | Open |

Verified after fixes: CLS 0 on all six; landing below-fold sections still reveal on scroll; on forecasting every card is revealed by normal scrolling and none stay hidden after jumping to the bottom; desktop landing still plays the door wipe.

## Task 9 — Final sweep (2026-12-15)

The planned `npm run ui:test` / `lint:css` suite belongs to the skipped Task 0, so the sweep re-ran the scripted page check (sideways scroll, one h1, heading order, labels, button names, alt text, phone tap size ≥ 24 px AA floor, 16 px inputs, content stuck at opacity 0 on screen) on every reachable page at 375 and 1440 px: 21 admin/shared pages and 10 client pages (incl. 404). Driver and staff pages were re-checked in Tasks 5, 7 and 8 after the shared changes.

| Sev | Page | Viewport | Check | Problem | Fix | Status |
|---|---|---|---|---|---|---|
| P2 | client My Shipments (and any `td .row-link`) | 375 | M-T1 | Reference link 20 px tall | 44 px in the shared touch block (`theme.css`) | Fixed |
| P2 | forecasting | 375 | M-T1 | "N customers have not enough data yet" disclosure 20 px tall | 44 px; custom chevron (flex removes the native arrow) that turns when open | Fixed |

No regressions from the shared CSS/JS changes (touch block, `list_tools.js` labels, `app_reveal.js`, `phone_input.js`). Flags checked and dismissed: forecasting "h1→h3" (its h2 is a screen-reader-only heading), opacity-0 file input on the request drop zone and opacity-0 checkbox in the WhatsApp toggle (both styled controls).

Not opened in the browser (would change real data or need a server fault), reviewed in code instead:
- `errors/405, 419, 429, 500, 503` — all extend `errors.layout`, the same layout verified on a phone with 403/404.
- `driver/proof`, `driver/fail`, `driver/done` — every field labelled, camera capture on photo inputs, signature canvas has an `aria-label`, "Clear", check rows and reason rows ≥ 44 px.

## Summary

| Severity | Fixed | Open |
|---|---|---|
| P0 | 1 | 0 |
| P1 | 22 | 0 |
| P2 | 15 | 25 |

Every P0 and P1 is fixed and re-checked in the browser. The open P2s are listed in each task section above; the biggest ones are bundling the 12–14 render-blocking stylesheets per app page, self-hosting the CDN scripts (intl-tel-input, Chart.js), `inputmode="decimal"` on weight/CBM/amount fields, visible "From/To" labels on transaction date filters, and the misspelled client URLs (`client_dashbroad.php`, `clint_shipment.php`).

Limits of this audit: checks were scripted DOM checks plus screenshots in Chromium only (no Safari/iOS, no screen-reader run, no axe/Lighthouse); performance was measured on localhost without throttling.

## Task 10 — Lock it in (2026-12-15)

- `DESIGN.md`: tokens, layouts, shared patterns with examples, the nine rules every screen keeps, severity levels, performance budget, and how to run the check.
- `npm run ui:check` (`scripts/ui-check.mjs`, Node + git only, no packages): 5 whole-tree rules (zoom-blocking viewport, `img` without alt, icon-only button/link without a name, field labelled only by an aria-hidden icon, `/login.php` links) and 2 rules on the branch's changes (stylesheet changed without raising its `?v=`; new raw hex colours — warning, `--strict` fails). Each rule was proved with a deliberate mistake that it caught; the current tree passes.
- `.github/workflows/ui.yml`: runs the check on pull requests that touch views, CSS or JS.
- Open: 61 new raw hex colours in uncommitted CSS (billing, client_documents, client_picker, client_profile, navbar, reports, shipment_details, shipments) predate this audit — shown as warnings; move them to tokens, then run the gate with `--strict`. The Playwright + axe + Lighthouse suite (plan Task 0) is still not built.
