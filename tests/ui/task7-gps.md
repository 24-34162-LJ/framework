# Task 7 — driver GPS battery

Run in the browser pane on any app page at http://127.0.0.1:8080. The check doesn't use a real driver delivery: it uses a stand-in map element, a fake GPS (`window.__geo`) and a fake network, so no position is saved.

```js
window.__geo = { started: 0, cleared: 0, cb: null,
  watchPosition(cb) { this.started++; this.cb = cb; return 1; }, clearWatch() { this.cleared++; },
  getCurrentPosition(cb) { cb({ coords: { latitude: 14.40, longitude: 120.94 } }); } };
const real = window.fetch; let posts = 0;
window.fetch = (u, o) => { if (String(u).includes('/__pos')) { posts++; return Promise.resolve(new Response('{}')); } return real(u, o); };
const box = document.createElement('div');
box.setAttribute('data-delivery-map', ''); box.setAttribute('data-mode', 'driver');
box.setAttribute('data-position-url', '/__pos'); box.setAttribute('data-address', 'Calamba, Laguna');
box.setAttribute('data-state', JSON.stringify({ status: 'in_transit' }));
box.innerHTML = '<div class="dmap-canvas" aria-label="map"></div><p data-map-note></p>';
document.body.append(box);
const s = document.createElement('script'); s.src = '/assets/js/delivery_map.js?test=' + Date.now(); document.body.append(s);
await new Promise(r => s.onload = r);
const fix = lat => __geo.cb({ coords: { latitude: lat, longitude: 120.94 } });
__dmap.onVisibility('hidden'); __dmap.onVisibility('visible');
fix(14.40000); fix(14.40009); fix(14.40018);           // ~10 m apart, same minute
await new Promise(r => setTimeout(r, 100));
const r = { started: __geo.started, cleared: __geo.cleared, posts, dmapPosts: __dmap.posts };
window.fetch = real; box.remove(); delete window.__geo; r
```

Expected: `{ started: 2, cleared: 1, posts: 1, dmapPosts: 1 }`

Also check a parked delivery (status not `in_transit`/`arrived`): the script makes one low-accuracy `getCurrentPosition` call and no `watchPosition` call.

Result 2026-12-15:
- Live trip: `{ started: 2, cleared: 1, posts: 1, dmapPosts: 1 }`.
- Parked delivery: no watch, one `getCurrentPosition` with `enableHighAccuracy: false`, no posts.
- Fake-clock run: first fix sent; 40 s later and 10 m away not sent; after moving 66 m sent; 10 s later not sent (under 30 s); parked for 2+ min sent as a keep-alive. That's 3 posts.
- Office map on /shipments/151 still draws (delivery_map.js v7).
- Not run on a real phone.
