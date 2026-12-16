# Task 5 — cheap live version for dashboard and reports

Server tests: `php artisan test --filter LiveVersionTest` (6 tests). Browser checks, signed in as admin:

## A. Endpoint on the real database (/admin/dashboard)

```js
const r1 = await fetch('/admin/live/version', { headers: { Accept: 'application/json' }, cache: 'no-store' });
const r2 = await fetch('/admin/live/version', { headers: { Accept: 'application/json', 'If-None-Match': r1.headers.get('ETag') }, cache: 'no-store' });
({ first: r1.status, second: r2.status })
```

Expected: `{ first: 200, second: 304 }`

## B. An idle dashboard makes no full-page requests

```js
performance.clearResourceTimings(); await new Promise(r => setTimeout(r, 34000));
performance.getEntriesByType('resource').filter(e => /live\/version|admin\/dashboard/.test(e.name)).map(e => e.name)
```

Expected: one `/admin/live/version` request after about 15 s (the next one after about 30 s more) and no `/admin/dashboard` request.

## C. A change downloads the page once

Fake the version for one check, then trigger the check at once:

```js
const real = window.fetch; const seen = [];
window.fetch = (u, o) => { const url = String(u); seen.push(url.replace(location.origin, ''));
  if (url.includes('/live/version')) return Promise.resolve(new Response('{"version":"pretend-change"}', { status: 200 }));
  return real(u, o); };
document.dispatchEvent(new Event('visibilitychange')); await new Promise(r => setTimeout(r, 1500));
document.dispatchEvent(new Event('visibilitychange')); await new Promise(r => setTimeout(r, 1500));
window.fetch = real; seen
```

Expected: `['/admin/live/version', '/admin/dashboard', '/admin/live/version']`. The page is downloaded once for the change and not again for the same version.

On /admin/reports, do the same, then press Pause and Resume. While paused there are no requests. On Resume it checks at once. The label reads "Live · updated 11:04 PM" (a clock time, refreshed only when data arrives).

Result 2026-12-15: A, B and C passed on the dashboard and on reports. An unchanged check returns a 354-byte reply, where re-downloading the whole dashboard page means 53 KB of HTML every 15 s. The "unknown error when fetching the script" console message comes from the browser pane refusing service-worker registration. `sw.js` loads with status 200, and the app already catches the error. It isn't related to this task.
