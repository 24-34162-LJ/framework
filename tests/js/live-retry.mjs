// Runs the real LivePoll onData code from the dashboard and reports Blade views with a fake
// LivePoll and a page download that fails once: the change must be retried, not dropped.
// Usage: node tests/js/live-retry.mjs   (exit 1 on failure)
import { readFileSync } from 'node:fs';

const views = {
    dashboard: 'resources/views/admin/dashboard.blade.php',
    reports: 'resources/views/admin/reports/index.blade.php',
};
let failed = 0;

for (const [name, path] of Object.entries(views)) {
    const src = readFileSync(path, 'utf8');
    const start = src.indexOf('onData: (data) => {');
    let i = src.indexOf('{', start), depth = 0, end = i;
    for (; end < src.length; end++) { if (src[end] === '{') depth++; if (src[end] === '}' && --depth === 0) break; }
    const body = src.slice(i + 1, end);

    // a small world for the snippet: known, load(), and the reports page's status bits
    const world = { known: 'v1', loads: 0, failNext: true };
    const fn = new Function('world', `
        const window = { location: { href: '/page' } }; let known = world.known; let poll = { stop() { world.stopped = true; } };
        const t = s => s; const text = {}; const dot = { classList: { add() {} } }; const setStatus = () => {};
        const load = () => { world.loads++; const ok = !world.failNext; world.failNext = false; return Promise.resolve(ok); };
        const onData = (data) => {${body}};
        return { onData, get known() { return known; } };
    `);
    const page = fn(world);
    page.onData({ version: 'v2' });            // change seen, download fails
    await new Promise(r => setTimeout(r, 0));
    page.onData({ version: 'v2' });            // same version on the next check: must download again
    await new Promise(r => setTimeout(r, 0));
    const ok = world.loads === 2 && page.known === 'v2';
    console.log(`${name}: loads=${world.loads} known=${page.known} -> ${ok ? 'PASS' : 'FAIL'}`);
    if (!ok) failed++;
}
process.exit(failed ? 1 : 0);
