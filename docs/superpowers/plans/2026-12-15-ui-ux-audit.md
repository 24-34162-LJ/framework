# UI/UX Audit Phase (Web + Mobile) Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Bring every AstraTrack page up to one UI/UX standard at web, tablet and phone sizes, and keep it there with automated checks.

**Architecture:** Automate first, eyeball second. Task 0 builds the foundation: design tokens, shared Blade components, and a Playwright suite that runs axe-core, screenshots and Lighthouse on every page per role and viewport. Area tasks then run the suite, fix by severity (P0 → P1; P2 logged), migrate pages onto tokens/components, and do a short manual pass for what tools can't judge (copy, hierarchy, flow). Task 10 locks it in with `DESIGN.md` and a pre-merge gate.

**Tech Stack:** Laravel Blade, plain CSS in `public/assets/css/` (cache-busted `?v=N`), Chart.js, Node dev tooling: `@playwright/test`, `@axe-core/playwright`, `lighthouse` (or `@lhci/cli`), `stylelint`. ui-ux-pro-max skill for guidance lookups.

**Spec:** The checklist and standards in this file, agreed in the 2026-12-15 session.

## Global Constraints

- Viewports: **Web 1440×900**, **Tablet 768×1024**, **Phone 375×812** (spot-check 430 px + landscape). Phone runs also use 4× CPU slowdown + "Fast 4G" throttling.
- Accessibility: WCAG 2.2 AA. axe-core: **0 serious/critical** violations per page.
- Performance budgets (phone, throttled): **LCP < 2.5 s, CLS < 0.1, INP < 200 ms**, Lighthouse a11y ≥ 95, perf ≥ 80.
- Tap targets ≥ 44×44 px, ≥ 8 px apart. Text ≥ 12 px; form inputs 16 px on phone.
- Type scale only: 12 / 14 / 16 / 18 / 24 / 32 px. Spacing scale: 4 / 8 / 12 / 16 / 24 / 32 / 48.
- **No raw hex colours or ad-hoc px font sizes outside `public/assets/css/theme.css`** (tokens live there; Stylelint enforces).
- Colour meaning fixed (as tokens): `--color-primary #395886`, `--color-forecast #c2410c`, `--color-success #2f855a`, `--color-danger #c53030`.
- No horizontal page scroll at any viewport; wide tables scroll inside `.table-wrap`.
- Every CSS change bumps that file's `?v=N` in every view that links it.
- Chart.js self-hosted (`public/assets/vendor/chart.umd.min.js`), loaded only on pages with charts.
- Node tooling is dev-only (`devDependencies`); nothing new ships to production hosting (Hostinger shared).
- Sign-in in tests uses seeded test accounts only (`database/seeders`); never real credentials.
- Strings stay in `__()`; layouts must survive +30 % longer text.

## Severity

- **P0** — blocks a task or is a WCAG A/AA failure (e.g. driver can't submit proof on phone). Fix now.
- **P1** — confusing or broken layout on a main path. Fix now.
- **P2** — polish. Log in `FINDINGS.md`, schedule later.

## Review Focus

1. **Long data** (long client names, 100+ rows, long addresses) — wraps or truncates with full text available, never overflows. Fixture: one client named 60+ chars in the seeder; every table snapshot includes it.
2. **Empty data** (new client, no shipments, no forecast) — `<x-empty-state>` shown, never a blank box. Suite runs each list page as a fresh client.
3. **Form errors on phone** — error under its field, field keeps its value, focus moves to first error. Playwright test submits empty create-shipment and profile forms at 375 px.
4. **Role isolation** — client/staff/driver never see admin nav, including the mobile menu. Suite asserts nav links per role.
5. **Slow network double-submit** — submit buttons disable + show busy state; test double-clicks under throttling and asserts one record created.

---

## Checklist (manual pass — only what tools can't judge)

IDs go in findings, e.g. `P1 M-T3 driver/proof`.

**Both (B)**
- B-C1 plain wording, no jargon · B-C2 no needlessly repeated figures · B-C3 helpful empty states · B-C4 error text clear and next to field
- B-H1 one clear primary action per screen · B-H2 visual hierarchy: key number/message reads first · B-H3 consistent with other pages
- B-F1 correct input `type`/`inputmode`/`autocomplete` · B-F2 password managers can fill sign-in · B-N1 filters in URL, Back works
- B-P1 print stylesheet for receipts/summaries

**Web (W)** — W-I1 hover states · W-I2 full Tab path, visible focus · W-L1 readable max width at 1920 px · W-TB1 tablet: 2-column grids, sidebar collapses

**Mobile (M)** — M-N1 menu button works · M-N2 tabs scroll in one row, active visible · M-T2 no hover-only actions · M-T3 native pickers, no overflow · M-D1 charts 260–320 px, labels don't collide · M-O1 landscape works · M-O3 dialogs fit, close reachable, keyboard doesn't hide the submit

(Contrast, labels, ARIA, headings, tap size, horizontal scroll, CLS, LCP are covered by the automated suite.)

---

### Task 0: Foundation — tokens, components, automated suite

**Files:**
- Modify: `public/assets/css/theme.css` (tokens), `package.json` (devDependencies + scripts)
- Create: `resources/views/components/stat-card.blade.php`, `filter-bar.blade.php`, `empty-state.blade.php`, `data-table.blade.php`, `button.blade.php`
- Create: `tests/ui/pages.ts` (page × role list), `tests/ui/a11y.spec.ts`, `tests/ui/visual.spec.ts`, `tests/ui/flows.spec.ts`, `tests/ui/auth.setup.ts`, `playwright.config.ts`, `lighthouserc.json`, `.stylelintrc.json`
- Create: `docs/ui-audit/FINDINGS.md`
- Create: `public/assets/vendor/chart.umd.min.js` (self-hosted 4.4.8)

**Interfaces:**
- Produces tokens: `--color-{primary,forecast,success,danger,text,muted,border,surface}`, `--fs-{12,14,16,18,24,32}`, `--space-{1..7}` (4…48), `--radius-{sm,md,lg}`, `--shadow-card`, `--focus-ring`.
- Produces components:
  - `<x-stat-card :label :value :note :accent="false">`
  - `<x-filter-bar :action>` slot: fields; named slot `actions` (auto-wraps on phone)
  - `<x-empty-state :title :message>` optional slot for an action button
  - `<x-data-table>` renders `.table-wrap` + `<table>`; columns via slot
  - `<x-button :variant="primary|outline|danger" :busy-on-submit="true">` (disables + spinner on form submit)
- Produces `tests/ui/pages.ts`: `export const pages: {path: string; role: 'admin'|'staff'|'client'|'driver'|'guest'; name: string}[]`
- `npm run ui:test` runs all specs; `npm run ui:lh` runs Lighthouse; `npm run lint:css` runs Stylelint.
- `FINDINGS.md` columns: `| Sev | Page | Viewport | Check | Problem | Fix | Status |`

- [ ] **Step 1:** Add tokens to `theme.css`; Stylelint rule `color-no-hex` (allowed only in `theme.css`) and `declaration-property-value-disallowed-list` for raw `font-size` px. Run `npm run lint:css` — expected: FAIL listing current violations (baseline count recorded in `FINDINGS.md`).
- [ ] **Step 2:** Build the five components using tokens only.
- [ ] **Step 3:** `auth.setup.ts` signs in once per seeded role and saves storage state. `pages.ts` lists every route from the view inventory below.
- [ ] **Step 4:** `a11y.spec.ts`: for each page × {1440, 375}, run axe; assert no `serious`/`critical`; assert `document.documentElement.scrollWidth <= innerWidth` (no horizontal scroll); assert every visible `a, button, input, select` ≥ 44×44 at 375.
- [ ] **Step 5:** `visual.spec.ts`: full-page screenshot per page × {1440, 768, 375}, `maxDiffPixelRatio: 0.01`. First run creates baselines.
- [ ] **Step 6:** `flows.spec.ts`: Review Focus 3, 4, 5 tests.
- [ ] **Step 7:** Run `npm run ui:test` — expected: suite runs end to end; failures are logged as baseline in `FINDINGS.md` with severity.
- [ ] **Step 8:** Shared layout fixes (sidebar, top bar, mobile menu, `.table-wrap`, focus ring, viewport meta without `user-scalable=no`) in `components/app-layout`, `sidebar`, `navbar.css`, `sidebar.css`, `mobile.css`. Re-run suite: shared failures gone.
- [ ] **Step 9:** Commit `feat(ui): design tokens, shared components and UI test suite`.

### Tasks 1–7: Area audits (same steps each)

For each area: **(a)** run `npx playwright test --grep "<area>"` and Lighthouse on its key page; **(b)** fix all P0/P1 failures; **(c)** move the area's pages onto tokens + components (stat cards, filter bars, tables, empty states, buttons) and remove raw hex from its CSS; **(d)** manual checklist pass at 1440 / 768 / 375; **(e)** log P2s; **(f)** re-run — area green, update screenshot baselines only for intended changes; **(g)** commit `fix(ui): <area> audit`.

| Task | Area | Views | Extra focus |
|---|---|---|---|
| 1 | Public & auth | `landing/index`, `auth/login`, `auth/password`, `errors/*` | B-F2 password managers; landing LCP image sized |
| 2 | Admin reports | `admin/dashboard`, `admin/reports/index` (all tabs), `admin/forecasting/index`, `admin/activity/index`, `admin/search/index` | Chart.js self-hosted + only on chart pages; chart text summaries; M-D1; forecasting fixes from 2026-12-15 moved to tokens |
| 3 | Admin management | `admin/shipments`, `admin/clients`, `admin/users`, `admin/identity/{index,show}`, `admin/archive` | long-name fixture in tables; M-O3 dialogs |
| 4 | Shipments & money | `shipments/{create,edit,show,summary,delivery_receipt,_delivery_*}`, `shipment-requests/index`, `transactions/index`, `billing/index`, `notifications/index`, `account/show` | Review Focus 3 & 5; B-F1 inputmode on phone/amount fields; B-P1 receipt print |
| 5 | Staff | `staff/dashboard`, `staff/shipments/index` | Review Focus 4 |
| 6 | Client portal | `client/dashboard`, `client/shipments/{index,show}`, `client/shipment-requests/index`, `client/profile/{show,_address_dialog}`, `client/identity/panel` | phone first; empty states as fresh client |
| 7 | Driver app | `driver/{index,show,proof,done,fail,account,notifications,_badge,_trucker_list}` | phone + landscape first, throttled; proof upload one-handed, busy state |

### Task 8: Performance pass

- [ ] **Step 1:** Run `npm run ui:lh` on: landing, login, admin dashboard, forecasting, client dashboard, driver index (phone, throttled).
- [ ] **Step 2:** Fix anything over budget (render-blocking CSS order, unsized images, unused CSS per page, font `display: swap`).
- [ ] **Step 3:** Re-run; all six within budget. Commit `perf(ui): meet mobile Core Web Vitals budgets`.

### Task 9: Final sweep

- [ ] **Step 1:** Full `npm run ui:test` + `npm run lint:css` — expected: 0 failures, 0 raw-hex violations.
- [ ] **Step 2:** Every `FINDINGS.md` P0/P1 row `Fixed`; P2s listed for later.
- [ ] **Step 3:** Commit `docs(ui): audit findings complete`.

### Task 10: Lock it in

**Files:** Create `DESIGN.md`; modify `package.json` scripts; add pre-merge check (GitHub Actions `ui.yml` if the repo uses GitHub, else a `composer`/`npm` pre-push script).

- [ ] **Step 1:** `DESIGN.md`: tokens table, each component with usage example, severity rules, how to run the suite and update baselines.
- [ ] **Step 2:** Pre-merge gate runs `lint:css` + `ui:test`; a PR that adds an axe violation or unapproved screenshot diff fails.
- [ ] **Step 3:** Commit `chore(ui): design doc and pre-merge UI gate`.

---

## View inventory (47 pages)

Public: `landing/index` · Auth: `auth/login`, `auth/password` · Errors: 403, 404, 405, 419, 429, 500, 503
Admin: `dashboard`, `reports/index`, `forecasting/index`, `activity/index`, `search/index`, `shipments/index`, `clients/index`, `users/index`, `identity/index`, `identity/show`, `archive/index`
Shared: `shipments/{create,edit,show,summary,delivery_receipt}`, `shipment-requests/index`, `transactions/index`, `billing/index`, `notifications/index`, `account/show`
Staff: `dashboard`, `shipments/index` · Client: `dashboard`, `shipments/index`, `shipments/show`, `shipment-requests/index`, `profile/show`, `identity/panel`
Driver: `index`, `show`, `proof`, `done`, `fail`, `account`, `notifications`
