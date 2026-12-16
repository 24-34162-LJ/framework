# Task 2 — busy forms (Saving… + double-submit guard)

Run in the browser pane on http://127.0.0.1:8080, signed in as admin. It uses any app page and a throw-away form, so nothing is saved.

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
document.removeEventListener('submit', stay);         // only busy_forms may cancel the second submit
const seen = []; const watch = e => { seen.push(e.defaultPrevented); e.preventDefault(); };   // window: runs last
window.addEventListener('submit', watch); f.requestSubmit(b); window.removeEventListener('submit', watch);
const second = seen[0] ? 0 : 1;                                     // cancelled by busy_forms = blocked
window.dispatchEvent(new PageTransitionEvent('pageshow', { persisted: true }));
const restored = !b.disabled && b.textContent.trim() === 'Save';
document.removeEventListener('submit', stay); f.remove();
({ invalidOk, locked, blockedSecond: second === 0, restored })
```

Expected: all `true`.

The script also stays out of the way in two cases:
- A page script already disabled the button itself.
- The submit was cancelled (`defaultPrevented`, e.g. a confirm dialog or a fetch handler).

Check that:

```js
const g = Object.assign(document.createElement('form'), { method: 'post', action: '/__noop' });
g.innerHTML = '<button type="submit">Delete</button>'; document.body.append(g);
const d = g.querySelector('button');
g.addEventListener('submit', e => e.preventDefault());   // page script handles it
g.requestSubmit(d);
const untouched = !d.disabled && d.getAttribute('aria-busy') === null;
g.remove(); untouched
```

Expected: `true`.

Result 2026-12-15: all checks passed, and the pressed button's `name=value` is still sent while it is disabled. The first version of this check counted the second submit with a listener on the form. That listener runs before busy_forms.js, so it always counted the event. It now checks whether busy_forms.js cancelled the submit instead.
