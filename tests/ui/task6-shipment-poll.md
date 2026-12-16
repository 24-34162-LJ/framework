# Task 6 — shipment, map and ID pages on LivePoll

Server tests: `php artisan test --filter shipment_version` (ETag/304, at most 8 queries, version changes and access rules).

Browser checks (signed in as admin):

## A. Shipment page backs off and gets 304s (/shipments/151)

Wait 32 s after loading, then:

```js
performance.getEntriesByType('resource').filter(e => /\/version/.test(e.name)).map(e => [Math.round(e.startTime / 1000), e.responseStatus])
```

Expected: one request at load (200), then 304s spaced out more and more (10 s → 20 s → … up to 60 s). It used to make a request every 10 s.

## B. A change reloads, but not while someone is typing

```js
const real = window.fetch;
window.fetch = (u, o) => String(u).includes('/version') ? Promise.resolve(new Response('{"version":"pretend-change"}', { status: 200 })) : real(u, o);
sessionStorage.setItem('t6', 'before');
const box = Object.assign(document.createElement('input'), { id: 't6input' }); document.body.append(box); box.focus();
document.dispatchEvent(new Event('visibilitychange'));
await new Promise(r => setTimeout(r, 3000));
const stillHereWhileTyping = sessionStorage.getItem('t6') === 'before';
window.fetch = real; box.blur(); box.remove(); stillHereWhileTyping
```

Expected: `true`. About 2 s after the blur, the page reloads (`performance.getEntriesByType('navigation')[0].type === 'reload'`).

## C. Delivery map polls through LivePoll

A stand-in map element in `in_transit` state, with `/__feed` faked, re-routes to the new truck position and shows "Truck seen <time>". Each check is one feed request. See the session transcript for the script.

Result 2026-12-15: A, B and C passed. The ID panel only appears while an ID is being read, so it wasn't opened live. Its script passed a syntax check, and it uses the same LivePoll calls as the checks above.
