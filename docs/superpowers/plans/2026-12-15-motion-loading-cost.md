# Motion, Loading States and Running Cost Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Every wait in AstraTrack shows clear, cheap feedback (busy buttons, a navigation bar, one spinner), and nothing the browser does in the background costs the server, the network or a phone battery more than it must.

**Architecture:** Three small shared scripts loaded by `app-layout` replace per-page code: `busy_forms.js` (submit feedback and double-submit guard), `nav_progress.js` (top bar for slow page loads) and `live_poll.js` (the one polling loop: pauses when hidden or idle, backs off, never overlaps). Live pages stop downloading whole HTML pages to look for changes. They ask a cached JSON "version" endpoint first and fetch HTML only when it changes. Motion stays CSS-first (transform/opacity only, `prefers-reduced-motion` respected), with one spinner and one set of durations in `theme.css`.

**Tech Stack:** Laravel 12 Blade, plain ES2020 JavaScript (no framework, no new npm packages), CSS in `public/assets/css`, PHPUnit feature tests, `scripts/ui-check.mjs` gate.

**Spec:** this plan (no separate spec). It is based on the inventory of 2026-12-15 (below) and the budgets in `DESIGN.md`.

### What exists today (inventory, 2026-12-15)

| Cost | Where | Today |
|---|---|---|
| **Full-page polling** | `resources/views/admin/dashboard.blade.php:207-236`, `admin/reports/index.blade.php:20,196-306` | every 15 s each open tab re-requests **the whole page** (all controller queries + layout, ~54 KB HTML, 75–150 ms server) and diffs it with `DOMParser`; reports also runs `setInterval(setStatus, 5000)` |
| Version polling | `public/assets/js/auto_refresh.js` (shipment pages, 10 s) → `ShipmentVersionController` | endpoint loads the shipment **and every child row** and hashes them on each call |
| Map feed | `public/assets/js/delivery_map.js:88` | 30 s `setInterval`, own loop |
| ID check | `client/identity/panel.blade.php:98-112` | up to 60 `setTimeout` tries, own loop |
| Driver GPS | `delivery_map.js:58` | `watchPosition({enableHighAccuracy:true})` runs while the page is open, even in a background tab; posts every 30 s even when parked |
| Double submit | 29 views have POST forms; only 10 scripts lock their submit button | most forms (billing, payments, users, clients, requests, notes) can be sent twice and give no feedback |
| Page loads | none | a slow server response shows nothing until the new page paints |
| Spinners | 6 different `@keyframes` spinners (`ui-spin` ×2, `idv-spin`, `sf-rot`, …) | inconsistent, duplicated |
| Scripts on every app page | `app-layout`: 13 local scripts + intl-tel-input CSS/JS from cdn.jsdelivr.net | intl-tel-input loads even where no phone field exists |
| Reload timers | `client_documents.js:149,172,253,276` | `setTimeout(reload, 1500–3500)` after uploads, no visible countdown |

## Global Constraints

- No new npm or Composer packages; nothing downloaded from the internet (self-hosting a library is out of scope unless the user approves the download).
- Run PHP with the app's PHP: `C:\Users\braga\AppData\Local\Programs\PHP\8.5.12\php.exe` (the PHP on PATH is 8.2 and fails Composer's platform check). Below, `PHP` means that path.
- Animate only `transform` and `opacity`. Durations: `--m-fast: 120ms` (press/hover), `--m-base: 200ms` (show/hide), `--m-slow: 320ms` (panels); easing `--m-ease: cubic-bezier(.16, 1, .3, 1)`.
- Under `prefers-reduced-motion: reduce`: no travel or scale, and spinners become a static "…" label. State changes stay visible.
- Never hide content until a script runs (Task 8 audit lesson): loading UI is added by script, not assumed by CSS.
- Every changed stylesheet gets its `?v=` raised in every view that loads it (`npm run ui:check` enforces this).
- Polling defaults: base interval 15 s; back off ×2 per unchanged/failed check, up to 120 s; pause while `document.hidden`; stop after 30 min with no user input; one request in flight; stop on HTTP 401/403/419.
- Budgets (phone): LCP < 2.5 s, CLS < 0.1, INP < 200 ms; an idle open tab makes **≤ 1 request/min** after 5 quiet minutes.

## Review Focus

1. **Form that fails validation in the browser (`required` empty):** the submit button must not stay disabled. Test in Task 2.
2. **User presses Back to a page whose form was submitted (bfcache restore):** buttons are enabled again and the progress bar is hidden. Tests in Tasks 2 and 3.
3. **Session expires while a dashboard tab polls overnight:** polling stops on 401/419 and does not redirect-loop or hammer the server. Test in Task 4.
4. **Two tabs of the same dashboard:** each polls on its own schedule with jitter, so requests don't land together. The version endpoint is cached, so the database is hit at most once per 10 s. Tests in Tasks 4 and 5.
5. **Driver locks the phone mid-trip:** the GPS watch stops while hidden, resumes on return, and the next position posts at once. Test in Task 7.

---

## File Structure

| File | Responsibility |
|---|---|
| `public/assets/css/theme.css` (modify) | motion tokens, the one spinner `.spin`, `[aria-busy]` button state, `#navProgress` bar |
| `public/assets/js/busy_forms.js` (create) | submit feedback + double-submit guard for every POST form |
| `public/assets/js/nav_progress.js` (create) | top progress bar during slow navigations |
| `public/assets/js/live_poll.js` (create) | `window.LivePoll.start(options)`: the only polling loop |
| `app/Http/Controllers/Admin/LiveVersionController.php` (create) | cheap cached JSON version for dashboard/reports |
| `app/Http/Controllers/ShipmentVersionController.php` (modify) | cheap version + ETag/304 |
| `resources/views/components/app-layout.blade.php` (modify) | load the three scripts; phone script only on demand |
| `resources/views/admin/dashboard.blade.php`, `admin/reports/index.blade.php`, `client/identity/panel.blade.php` (modify) | use `LivePoll` |
| `public/assets/js/auto_refresh.js`, `delivery_map.js`, `client_documents.js`, `phone_input.js` (modify) | use `LivePoll` / lazy load / visible countdown |
| `scripts/ui-check.mjs` (modify) | rules that keep it this way |
| `DESIGN.md` (modify) | "Motion and loading" section |
| `tests/Feature/LiveVersionTest.php`, `tests/Feature/ShipmentVersionTest.php` (create) | server tests |
| `tests/ui/*.md` (create) | browser checks, each a list of JS assertions run in the browser pane on `http://127.0.0.1:8080` |

Browser checks: there is no JS test runner in the project, and adding one breaks the no-new-packages rule. Each browser step below gives exact JavaScript to paste into the browser pane (signed in as the named test role) and the exact value it must return. Save each step's script in the task's `tests/ui/<task>.md` so it can be re-run.

---

### Task 1: Motion tokens and the one spinner

**Files:** Modify `public/assets/css/theme.css` (append a "Motion & loading" block; raise `theme.css?v=` in `components/app-layout.blade.php`), every CSS file that defines a spinner keyframe (`grep -rn "@keyframes .*\(spin\|rot\)" public/assets/css`). Create `tests/ui/task1-motion.md`.

**Interfaces:**
- Produces: CSS custom properties `--m-fast`, `--m-base`, `--m-slow`, `--m-ease`; class `.spin` (1em ring, `currentColor`); rule `button[aria-busy="true"]` (cursor `progress`, opacity .7, shows a `.spin` before the label); `@keyframes at-spin`.

- [ ] **Step 1: Write the browser check** in `tests/ui/task1-motion.md` (admin, any page):
  ```js
  const s = getComputedStyle(document.documentElement);
  const el = Object.assign(document.createElement('span'), { className: 'spin' }); document.body.append(el);
  const r = { fast: s.getPropertyValue('--m-fast').trim(), base: s.getPropertyValue('--m-base').trim(),
              anim: getComputedStyle(el).animationName };
  el.remove(); r   // expect { fast: '120ms', base: '200ms', anim: 'at-spin' }
  ```
- [ ] **Step 2: Run it** — expected now: `fast: ''`, `anim: 'none'` (fails).
- [ ] **Step 3: Add the tokens, `.spin`, `@keyframes at-spin` (rotate only) and `button[aria-busy="true"]`** to `theme.css`. Under `prefers-reduced-motion: reduce`, set `.spin { animation: none }` and give it `::after { content: "…" }`. Replace the old spinner keyframes (`ui-spin`, `idv-spin`, `sf-rot`) with `at-spin` where their files load `theme.css`. Leave `taste/` (landing) alone.
- [ ] **Step 4: Re-run the check** — expected `{ fast: '120ms', base: '200ms', anim: 'at-spin' }`. With DevTools "Emulate prefers-reduced-motion: reduce": `anim: 'none'`.
- [ ] **Step 5: `npm run ui:check`** — expected `all passed` (raise each changed file's `?v=`).
- [ ] **Step 6: Commit** `feat(ui): motion tokens and one shared spinner`.

### Task 2: Busy forms (submit feedback + double-submit guard)

**Files:** Create `public/assets/js/busy_forms.js`, `tests/ui/task2-busy.md`. Modify `components/app-layout.blade.php` and `components/driver-layout.blade.php` (add `<script src=".../busy_forms.js?v=1" defer>`).

**Interfaces:**
- Consumes: `button[aria-busy]` style and `.spin` from Task 1.
- Produces: on any `form` whose `method` is `post` and which has no `data-no-busy`: on `submit` (bubbling, after other handlers), if `!event.defaultPrevented && form.checkValidity()`, set `aria-busy="true"` and `disabled` on the submitter (or every `[type=submit]`), set `form.dataset.busy = '1'`, swap the label to `submitter.dataset.busyLabel || 'Saving…'` (through the page's `__()` i18n helper if present), and block any second submit of that form. Restore everything on `pageshow` with `event.persisted`, and after 20 s as a fallback (network hang). Forms already locked by their own script (`shipment_add.js`, `shipment_edit.js` …) set `data-no-busy`.

- [ ] **Step 1: Write the browser check** in `tests/ui/task2-busy.md` (admin, any app page). It uses a throw-away form, so nothing is saved. `busy_forms.js` listens on `document` in the bubble phase, so a `document` listener added after it can cancel navigation without hiding the submit from it:
  ```js
  const f = Object.assign(document.createElement('form'), { method: 'post', action: '/__noop' });
  f.innerHTML = '<input name="x" required><button type="submit">Save</button>'; document.body.append(f);
  const b = f.querySelector('button');
  const stay = e => e.preventDefault();
  document.addEventListener('submit', stay);            // added after busy_forms.js: page never leaves
  f.requestSubmit(b);                                   // required field empty → browser blocks, no submit event
  const invalidOk = !b.disabled && b.getAttribute('aria-busy') !== 'true';
  f.x.value = 'a'; f.requestSubmit(b);
  const locked = b.disabled && b.getAttribute('aria-busy') === 'true' && /Saving/.test(b.textContent);
  let second = 0; f.addEventListener('submit', () => second++); f.requestSubmit(b);   // disabled: no event
  window.dispatchEvent(new PageTransitionEvent('pageshow', { persisted: true }));
  const restored = !b.disabled && b.textContent.trim() === 'Save';
  document.removeEventListener('submit', stay); f.remove();
  ({ invalidOk, locked, blockedSecond: second === 0, restored })   // expect all true
  ```
- [ ] **Step 2: Run** — expected `locked: false` (no script yet).
- [ ] **Step 3: Implement `busy_forms.js`** (IIFE, no globals; `document.addEventListener('submit', onSubmit)`, `window.addEventListener('pageshow', restoreAll)`). Add `data-no-busy` to the forms whose scripts already lock (grep `disabled = true` in `public/assets/js`, 10 files) and to GET forms (they are skipped by method anyway).
- [ ] **Step 4: Re-run** — expected `{ invalidOk: true, locked: true, blockedSecond: true, restored: true }`.
- [ ] **Step 5: Manual check (staff role):** add a payment note or similar real POST on a test record on a phone (375 px) with DevTools network "Slow 4G". The button shows spinner + "Saving…" within one frame, and a second tap does nothing.
- [ ] **Step 6: Commit** `feat(ui): busy state and double-submit guard on all POST forms`.

### Task 3: Navigation progress bar

**Files:** Create `public/assets/js/nav_progress.js`, `tests/ui/task3-nav.md`. Modify `theme.css` (bar style), both layouts (script tag), `driver.css` (same bar if the driver layout doesn't load `theme.css`).

**Interfaces:**
- Produces: element `#navProgress` (created by script, `role="progressbar"`, `aria-label="Loading page"`, fixed top, 3 px, `--color-primary`, `transform: scaleX()` only). Starts **300 ms after** a same-origin navigation begins: a left click on `a[href]` without modifier keys, `target`, `download` or `#`-only href, or a submit of a GET form. Trickles to 0.9 and completes on `pagehide`. Removed on `pageshow` (bfcache).

- [ ] **Step 1: Browser check** in `tests/ui/task3-nav.md`. Rule: the bar's 300 ms timer re-checks `event.defaultPrevented` before showing, so a click a script cancelled never shows it.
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
  a.remove(); ({ cancelledHidden, shown, cleared })   // expect all true
  ```
  `nav_progress.js` exposes `window.__navProgress = { start(): void, done(): void }` for this check.
- [ ] **Step 2: Run** — expected `#navProgress` missing.
- [ ] **Step 3: Implement.** Use the Task 1 tokens; under reduced motion the bar shows at full width without trickle.
- [ ] **Step 4: Re-run** — expect `{ cancelledHidden: true, shown: true, cleared: true }`. Manual: with "Slow 4G", click a sidebar link. The bar appears after ~0.3 s and never appears on fast loads.
- [ ] **Step 5: Commit** `feat(ui): top progress bar for slow page loads`.

### Task 4: One polling loop (`live_poll.js`)

**Files:** Create `public/assets/js/live_poll.js`, `tests/ui/task4-poll.md`. Modify `app-layout` (load it before page scripts, `defer`), `driver-layout`.

**Interfaces:**
- Produces: `window.LivePoll.start({ url, every = 15000, max = 120000, idleStop = 1800000, onData, headers }) → { stop(): void, now(): void }`.
  - Fetches `url` with `cache: 'no-store'`, `credentials: 'same-origin'` and `If-None-Match` (the last `ETag`). `304` counts as "unchanged".
  - Calls `onData(json)` on 200. If `onData` returns `false` ("nothing changed"), the delay doubles up to `max`; otherwise it resets to `every`. A network error or 5xx also doubles the delay.
  - Stops for good on 401/403/419.
  - Paused while `document.hidden`; runs `now()` on `visibilitychange` to visible.
  - Stops after `idleStop` ms with no `pointerdown`/`keydown`/`scroll`, and restarts on the next input.
  - Never two requests in flight. Each delay gets ±10 % jitter.

- [ ] **Step 1: Browser check** in `tests/ui/task4-poll.md`. Stub `fetch`, then drive the loop with small numbers:
  ```js
  const real = fetch; let calls = 0, status = 200;
  window.fetch = async () => { calls++; return new Response(JSON.stringify({ v: 1 }), { status, headers: { ETag: '"1"' } }); };
  const p = LivePoll.start({ url: '/x', every: 100, max: 400, onData: () => false });
  await new Promise(r => setTimeout(r, 1000)); const backedOff = calls <= 5;      // 100,200,400,400…
  status = 419; await new Promise(r => setTimeout(r, 900)); const c1 = calls;
  await new Promise(r => setTimeout(r, 900)); const stopped = calls === c1;
  p.stop(); window.fetch = real; ({ backedOff, stopped })   // expect both true
  ```
- [ ] **Step 2: Run** — expected `LivePoll is not defined`.
- [ ] **Step 3: Implement** (`setTimeout` chain, no `setInterval`).
- [ ] **Step 4: Re-run** — expected `{ backedOff: true, stopped: true }`. Second check: `document.hidden` can't be set directly. Instead switch browser tabs for 20 s with a real `every: 1000` loop and confirm no request was made in the Network panel.
- [ ] **Step 5: Commit** `feat(ui): shared LivePoll loop with backoff, idle stop and auth stop`.

### Task 5: Cheap live version for dashboard and reports

**Files:** Create `app/Http/Controllers/Admin/LiveVersionController.php`, `tests/Feature/LiveVersionTest.php`. Modify `routes/web.php` (admin group: `GET /admin/live/version` → name `admin.live.version`), `admin/dashboard.blade.php:205-240`, `admin/reports/index.blade.php:196-306`.

**Interfaces:**
- Consumes: `LivePoll.start` (Task 4).
- Produces: `GET /admin/live/version` → `200 {"version":"<sha1>"}` with `ETag: "<sha1>"` and `Cache-Control: no-cache, private`. `If-None-Match` equal to it → `304`. `version = sha1(json_encode([max updated_at and count of shipments, billings, payments, deliveries, shipment_requests, users]))`, cached with `Cache::remember('admin.live.version', 10, …)`. Admin only (staff/client → styled 403).
  The pages call `LivePoll.start({ url: version route, every: 15000, onData })`. `onData` compares with the last version: when it differs, run the page's existing `load(location.href)` HTML refresh once and return `true`; otherwise return `false`. Remove `setInterval(refresh, POLL_MS)`, the page's own idle/visibility code, and `setInterval(setStatus, 5000)`. Update the "updated N ago" label from the `onData` callback and on `visibilitychange`, not on a timer.

- [ ] **Step 1: Write failing tests** `tests/Feature/LiveVersionTest.php`:
  ```php
  public function test_admin_gets_version_and_etag(): void {
      $r = $this->actingAs($this->admin())->get('/admin/live/version');
      $r->assertOk()->assertJsonStructure(['version'])->assertHeader('ETag', '"'.$r->json('version').'"');
  }
  public function test_same_etag_returns_304(): void {
      $v = $this->actingAs($this->admin())->get('/admin/live/version')->json('version');
      $this->get('/admin/live/version', ['If-None-Match' => '"'.$v.'"'])->assertStatus(304);
  }
  public function test_version_changes_when_a_shipment_changes(): void {
      $a = $this->actingAs($this->admin())->get('/admin/live/version')->json('version');
      Cache::forget('admin.live.version'); $this->touchAnyShipment();
      $this->assertNotSame($a, $this->get('/admin/live/version')->json('version'));
  }
  public function test_staff_and_client_are_forbidden(): void {
      $this->actingAs($this->staff())->get('/admin/live/version')->assertForbidden();
      $this->actingAs($this->client())->get('/admin/live/version')->assertForbidden();
  }
  ```
  Helpers `admin()/staff()/client()/touchAnyShipment()` follow the existing feature tests' factories. Read `tests/Feature/AccountPageTest.php` for the pattern.
- [ ] **Step 2: Run** `PHP artisan test --filter LiveVersionTest` — expected 4 failures (404 route).
- [ ] **Step 3: Implement controller + route**, then switch both views to `LivePoll`.
- [ ] **Step 4: Re-run tests** — expected 4 passed.
- [ ] **Step 5: Browser check** (admin, `/account-management/admin.php`, Network panel filtered to `admin.php`). Leave the tab open and untouched for 5 min. Expected: **zero** extra `admin.php` requests, and `version` requests spaced 15 → 30 → 60 → 120 s. Change a shipment status in another tab: the dashboard updates within ≤ the current delay and makes exactly **one** `admin.php` request.
- [ ] **Step 6: Commit** `perf(admin): poll a cached version instead of re-rendering the dashboard`.

### Task 6: Cheaper shipment version + shared loops for shipment, map and ID pages

**Files:** Modify `app/Http/Controllers/ShipmentVersionController.php`, `public/assets/js/auto_refresh.js`, `public/assets/js/delivery_map.js:80-95`, `resources/views/client/identity/panel.blade.php:90-112`, `public/assets/js/client_documents.js:149,172,253,276`. Create `tests/Feature/ShipmentVersionTest.php`.

**Interfaces:**
- Consumes: `LivePoll.start` (Task 4).
- Produces: `GET /shipments/{id}/version` keeps its JSON `{version}` and access rules (client: own shipments, else 404; staff: assigned, else 404). The version is built from `shipments.updated_at` plus, for each child table it reads today, `MAX(updated_at)` (or `MAX(primary key)` where the table has no `updated_at`) and `COUNT(*)`, instead of loading every row. It sends `ETag` and answers `304` on match.
  - `auto_refresh.js` → `LivePoll.start({ every: 10000, … })`, and keeps its "don't reload while typing / dialog open" rule.
  - `delivery_map.js` feed → `LivePoll.start({ every: 30000, max: 120000 })`.
  - ID panel → `LivePoll.start({ every: 3000, max: 8000, idleStop: 600000 })`, stopped after the result arrives.
  - `client_documents.js`: replace silent `setTimeout(reload)` with a status line "Updated. Refreshing…" (`role="status"`) shown at once, then reload.

- [ ] **Step 1: Failing tests**:
  `test_version_is_stable_without_changes` (two calls equal),
  `test_version_changes_after_status_update` (insert a status update row, expect a different version),
  `test_etag_304`,
  `test_client_cannot_read_other_clients_version` (404),
  `test_query_count_is_small`: `DB::enableQueryLog()`, call the endpoint, `assertLessThanOrEqual(8, count(DB::getQueryLog()))`.
- [ ] **Step 2: Run** `PHP artisan test --filter ShipmentVersionTest` — expect the ETag and query-count tests to fail.
- [ ] **Step 3: Implement**, then switch the four scripts.
- [ ] **Step 4: Re-run** — all pass. `grep -rn "setInterval" public/assets/js resources/views` returns only `live_poll.js`, or nothing.
- [ ] **Step 5: Browser check** (client, `/client/shipments/151`): the page still reloads within ~10 s after an admin changes that shipment, and doesn't reload while a field has focus.
- [ ] **Step 6: Commit** `perf: cheap ETag shipment version; all polling through LivePoll`.

### Task 7: Driver GPS battery

**Files:** Modify `public/assets/js/delivery_map.js:54-75`. Create `tests/ui/task7-gps.md`.

**Interfaces:**
- Produces: `watchPosition` runs only while `document.visibilityState === 'visible'` **and** the delivery is live (`data-live="1"`). It is cleared with `clearWatch` on `hidden` and restarted on `visible`, posting the first fix at once. A position is posted only if ≥ 30 s since the last post **and** (moved ≥ 50 m, haversine, **or** ≥ 120 s since the last post). Use `enableHighAccuracy: true` only while live; otherwise call `getCurrentPosition` once with `enableHighAccuracy: false`.

- [ ] **Step 1: Browser check** in `tests/ui/task7-gps.md` (driver, a live delivery such as `/driver/deliveries/93`). For testability, `delivery_map.js` reads `window.__geo || navigator.geolocation` and exposes `window.__dmap = { onVisibility(state): void, posts: number }`. In the console, **before** the script runs, add a fake via a snippet in DevTools "Sources → Snippets" run at page start (or a `?gpsTest=1` reload that injects it). The fake records calls and lets the test push fixes:
  ```js
  window.__geo = { started: 0, cleared: 0, cb: null,
    watchPosition(cb) { this.started++; this.cb = cb; return 1; }, clearWatch() { this.cleared++; },
    getCurrentPosition(cb) { cb({ coords: { latitude: 14.40, longitude: 120.94 } }); } };
  ```
  Then, after load:
  ```js
  const fix = (lat) => __geo.cb({ coords: { latitude: lat, longitude: 120.94 } });
  __dmap.onVisibility('hidden'); __dmap.onVisibility('visible');
  fix(14.40000); fix(14.40009); fix(14.40018);           // ~10 m apart, same minute
  ({ started: __geo.started, cleared: __geo.cleared, posts: __dmap.posts })   // expect { started: 2, cleared: 1, posts: 1 }
  ```
- [ ] **Step 2: Run** — expect `__dmap` undefined (fails).
- [ ] **Step 3: Implement** `distanceM(a, b): number` (haversine) and the visibility handling.
- [ ] **Step 4: Re-run** — expected `{ started: 2, cleared: 1, posts: 1 }`; on a real phone, the location dot still moves during a drive.
- [ ] **Step 5: Commit** `perf(driver): stop GPS in background, post only on real movement`.

### Task 8: Load heavy libraries only where used

**Files:** Modify `components/app-layout.blade.php` (remove the intl-tel-input `<link>` and `<script>`), `public/assets/js/phone_input.js` (lazy loader), `admin/dashboard.blade.php`, `admin/forecasting/index.blade.php`, `admin/reports/index.blade.php` (Chart.js `defer`, loaded only when the chart canvas exists).

**Interfaces:**
- Produces: `phone_input.js` checks for `input[type=tel], input[data-phone]`; only then it injects the same intl-tel-input CSS and JS URLs (same version 25.3.1) and initialises the fields when loaded. Pages without phone fields make **no** request to cdn.jsdelivr.net for it.

- [ ] **Step 1: Browser check** (admin): on `/admin/activity`, `performance.getEntriesByType('resource').filter(e => /intl-tel-input/.test(e.name)).length` → expect `0` (today `2`). On `/account`: expect `2`, the phone field shows the country picker, and the Task 3 audit `aria-label` is still set.
- [ ] **Step 2: Run** — expect `2` on activity (fails).
- [ ] **Step 3: Implement.**
- [ ] **Step 4: Re-run** both pages; also client profile and Add User dialog phone fields work.
- [ ] **Step 5: Commit** `perf: load intl-tel-input and Chart.js only on pages that use them`.

### Task 9: Lock it in — `ui:check` rules and DESIGN.md

**Files:** Modify `scripts/ui-check.mjs`, `DESIGN.md`.

**Interfaces:**
- Produces new `ui:check` rules (whole tree):
  - `no-setinterval`: `setInterval(` in `public/assets/js/**` or `resources/views/**`, except `live_poll.js` → fail.
  - `post-form-busy`: a view with `<form … method="post">` whose page script locks the button itself must carry `data-no-busy`. Otherwise `busy_forms.js` covers it, so this rule only checks that `busy_forms.js` is loaded by both layouts → fail if missing.
  - `infinite-animation`: `animation: … infinite` in `public/assets/css/**` on any selector other than `.spin` and the driver "live" dot → warning.
  - `layout-animation`: `transition`/`@keyframes` animating `width|height|top|left|margin` → warning.

- [ ] **Step 1: Probe each rule with a deliberate mistake** (as in audit Task 10), using a temporary probe view/CSS. Each fires. Remove the probes.
- [ ] **Step 2: `npm run ui:check`** — expected `all passed` (warnings allowed).
- [ ] **Step 3: DESIGN.md "Motion and loading" section:**
  - the tokens
  - when to use the spinner, the busy button, the nav bar, or a skeleton (never for < 300 ms waits)
  - `LivePoll` usage, with a 5-line example
  - the GPS rule
  - the rule "no CSS that hides content until JS runs"
- [ ] **Step 4: Commit** `chore(ui): guard motion and polling rules in ui:check; document them`.

### Task 10: Measure before/after

**Files:** Create `docs/perf/2026-12-motion-cost.md`.

- [ ] **Step 1:** Using the Task 8 audit method, record at 375 px for landing, login, admin dashboard, forecasting, client dashboard and driver: LCP, CLS, request count, KB, number of render-blocking files.
- [ ] **Step 2:** Leave an admin dashboard tab open 10 min untouched. Record requests made and total bytes. Before this plan: 40 full-page requests (~2.1 MB). Target: ≤ 12 version requests, ≤ 20 KB, 0 full-page requests.
- [ ] **Step 3:** For a 30-min simulated driver trip in DevTools sensors (static location), count position POSTs. Target: ≤ 15 (120 s floor while parked), against ~60 before.
- [ ] **Step 4:** Commit `docs(perf): motion and polling cost before/after`.

---

**Out of scope (needs a decision first):** bundling the 12–14 stylesheets per page through the project's existing Vite setup; self-hosting intl-tel-input and Chart.js (needs a download); a real JS test runner (needs packages).
