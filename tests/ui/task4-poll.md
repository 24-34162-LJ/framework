# Task 4 — LivePoll (the one polling loop)

Run in the browser pane on http://127.0.0.1:8080 (any app page, signed in). It stubs `fetch`, so no server requests are made.

## A. Backs off while nothing changes; stops for good on 419

```js
const real = fetch; let calls = 0, status = 200;
window.fetch = async () => { calls++; return new Response(JSON.stringify({ v: 1 }), { status, headers: { ETag: '"1"' } }); };
const p = LivePoll.start({ url: '/x', every: 100, max: 400, onData: () => false });
await new Promise(r => setTimeout(r, 1000)); const backedOff = calls <= 5;      // 100,200,400,400…
status = 419; await new Promise(r => setTimeout(r, 900)); const c1 = calls;
await new Promise(r => setTimeout(r, 900)); const stopped = calls === c1;
p.stop(); window.fetch = real; ({ backedOff, stopped })
```

Expected: `{ backedOff: true, stopped: true }`

## B. Resets to the base interval when data changes; never two requests at once; sends If-None-Match; 304 = unchanged

```js
const real = fetch; let calls = 0, inFlight = 0, maxInFlight = 0, sentTag = null, status = 200;
window.fetch = async (u, o) => { calls++; inFlight++; maxInFlight = Math.max(maxInFlight, inFlight);
  sentTag = o.headers['If-None-Match'] || sentTag;
  await new Promise(r => setTimeout(r, 150)); inFlight--;
  return new Response(status === 304 ? null : '{"v":2}', { status, headers: { ETag: '"7"' } }); };
let changed = 0;
const p = LivePoll.start({ url: '/x', every: 50, max: 800, onData: () => { changed++; return true; } });
p.now(); p.now();                                     // extra pokes must not overlap
await new Promise(r => setTimeout(r, 700));
const fastWhileChanging = calls >= 3;
status = 304; const c0 = changed; await new Promise(r => setTimeout(r, 500));
p.stop(); window.fetch = real;
({ fastWhileChanging, maxInFlight, sentTag, onDataNotCalledOn304: changed === c0 })
```

Expected: `{ fastWhileChanging: true, maxInFlight: 1, sentTag: '"7"', onDataNotCalledOn304: true }`

## C. Hidden tab and idle stop (simulated)

```js
const real = fetch; let calls = 0;
window.fetch = async () => { calls++; return new Response('{}', { status: 200 }); };
let hidden = true; Object.defineProperty(document, 'hidden', { configurable: true, get: () => hidden });
const p = LivePoll.start({ url: '/x', every: 100, onData: () => true });
await new Promise(r => setTimeout(r, 600)); const whileHidden = calls;
hidden = false; document.dispatchEvent(new Event('visibilitychange'));
await new Promise(r => setTimeout(r, 30)); const onReturn = calls;
p.stop(); calls = 0;
const q = LivePoll.start({ url: '/x', every: 100, idleStop: 300, onData: () => true });
await new Promise(r => setTimeout(r, 1400)); const idle = calls;
window.dispatchEvent(new Event('keydown')); await new Promise(r => setTimeout(r, 30));
const woke = calls > idle; q.stop(); delete document.hidden; window.fetch = real;
({ whileHidden, onReturn, idle, woke })
```

Expected: `{ whileHidden: 0, onReturn: 1, idle: 0, woke: true }`. Here `idle` is 0 because the page has had no input for longer than 300 ms.

Real-tab version: start a real loop (`LivePoll.start({ url: location.pathname, every: 1000, onData: () => false })`). Switch to another tab for 20 s, and check the Network panel: no requests while the tab is hidden, and one request on return.

Result 2026-12-15: A, B and C (simulated) passed. A: 3 calls in 1 s, then stopped on 419. B: never more than one request in flight, If-None-Match is sent, and a 304 doesn't call onData. C: no requests while hidden, one on return, and an idle tab wakes on a key press.
