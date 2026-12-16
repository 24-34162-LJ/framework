# Motion, loading and running cost: before and after

Measured 2026-12-15/16 on the local app (`127.0.0.1:8080`, XAMPP), in the built-in Chromium browser pane. This covers Task 10 of `docs/superpowers/plans/2026-12-15-motion-loading-cost.md`.

## 1. An idle admin dashboard tab, 10 minutes

| | Before | After |
|---|---|---|
| Full-page downloads | 40 (one every 15 s) | **0** |
| Small "has anything changed?" checks | — | **7** (at about 18 s, 49 s, 1:52, 3:56, 6:01, 8:06, 10:09) |
| Data sent to the browser | about 2.1 MB (40 × 53 KB of HTML) | **about 2 KB** (each "no change" reply is about 300 bytes) |
| Database work | the whole dashboard query set, 40 times per open tab | one small set of totals per 10 s, **shared by all open tabs** |
| After 5 quiet minutes | 4 per minute | **1 every 2 minutes** (target: at most 1 per minute) ✓ |
| Hidden tab | skipped the download, but the timer kept firing | **no timer, no requests**; one check on return |
| Session expired | kept trying | **stops** on 401/403/419 |

How it was measured: the first minute was measured live (Task 5: one 354-byte check at 17 s, no page download). The full 10 minutes was then run through the real `live_poll.js` with the page's settings (every 15 s, max 120 s), with time scaled 1,000× and a server that always answered "no change". A real 10-minute wait in the pane was started, then stopped.

The reports page behaves the same, and its 5-second label timer is gone. Shipment pages used to check every 10 s forever. They now start at 10 s and slow to once a minute while nothing changes (Task 6).

## 2. Driver GPS, 30 minutes (one GPS fix per second)

| | Before | After |
|---|---|---|
| Parked (port queue, traffic) | 60 position sends | **15** (target ≤ 15) ✓ |
| Driving (~40 km/h) | 60 | 60 (every 30 s; the truck really moves) |
| Page in the background or phone locked | GPS on, high accuracy | **GPS off**; on return, it restarts and sends at once |
| Delivery not on the way | GPS on, high accuracy, whole visit | **one rough fix**, then off |

How it was measured: the real `delivery_map.js` was run with a fake GPS and a fake clock (Task 7 harness). Not yet tried on a real phone.

## 3. Pages at phone size (375 px), after

| Page | Requests | KB | Render-blocking files | Phone library | Chart.js |
|---|---|---|---|---|---|
| /admin/dashboard | 37 | 54 | 11 | not loaded (was 2 files) | deferred (was blocking) |
| /admin/reports | 38 | 81 | 13 | not loaded (was 2) | deferred (was blocking) |
| /admin/reports/forecasting | 39 | 50 | 14 | not loaded (was 2) | deferred (was blocking) |
| /admin/activity | 38 | 41 | 14 | not loaded (was 2) | — |
| /admin/users | 40 | 137 | 12 | loaded (has a phone field) | — |
| /account | 41 | 38 | 13 | loaded (has a phone field) | — |
| /shipments/151 | 57 | 125 | 16 | loaded (has a phone field) | — |
| / (landing) | 30 | 51 | 10 | — | — |

In a sweep of 13 main admin pages, 10 no longer download intl-tel-input (2 files from cdn.jsdelivr.net, plus a third the library loads itself). Layout shift (CLS) was 0 everywhere in the UI audit.

**Not measured here:**
- **LCP:** the browser pane was hidden, so it recorded no paint timings. The UI audit's figures (Task 8, before these changes) stand: landing 0.43 s, admin dashboard 0.23 s on phone, unthrottled.
- **Server times:** on local XAMPP they varied between 0.13 and 0.87 s across repeated runs, so page-ready times aren't compared.
- **Slow connections:** the pane can't throttle the network.

## 4. What still costs the most (not in this plan)

1. **10–16 render-blocking files on every app page.** The biggest is Google Fonts (`fonts.googleapis.com/css2`, plus 7 font files from another host), followed by 9–15 separate stylesheets. Bundling them through the project's Vite build and self-hosting Fira Sans would remove most of these. That needs a decision: build step, and download of the font files.
2. **Three progress bars animate `width`** (`admin.css:437`, `client_documents.css:482`, `shipment_add.css:374`). `ui:check` warns about them; switching to `transform: scaleX()` needs a small JavaScript change.
3. **Chart.js and intl-tel-input still come from jsDelivr.** Self-hosting them removes a third-party connection, but needs the files downloaded once.
