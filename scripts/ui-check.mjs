#!/usr/bin/env node
/*
 * UI check (pre-merge gate) — see DESIGN.md "Before you merge".
 * No dependencies: Node 18+ and git.
 *
 *   npm run ui:check              whole-tree rules + rules on changes vs origin/main
 *   npm run ui:check -- --base X  compare changes against another ref
 *   npm run ui:check -- --strict  also fail on warnings (new raw hex colours)
 *
 * Whole-tree rules guard accessibility fixes from the 2026-12 UI/UX audit (docs/ui-audit/FINDINGS.md).
 * Change rules only look at what this branch adds, so old code does not block new work.
 * Exit code 1 when any rule fails.
 */
import { readFileSync, readdirSync, statSync, existsSync } from 'node:fs';
import { join, relative, basename } from 'node:path';
import { execSync } from 'node:child_process';

const root = process.cwd();
const VIEWS = 'resources/views';
const CSS = 'public/assets/css';
const args = process.argv.slice(2);
const base = args.includes('--base') ? args[args.indexOf('--base') + 1] : 'origin/main';

const strict = args.includes('--strict');
const failures = [];
const warnings = [];
const fail = (rule, file, line, msg) => failures.push({ rule, where: `${file}${line ? ':' + line : ''}`, msg });
const warn = (rule, file, line, msg) => (strict ? failures : warnings).push({ rule, where: `${file}${line ? ':' + line : ''}`, msg });

function walk(dir, ext) {
    const out = [];
    for (const name of readdirSync(dir)) {
        const p = join(dir, name);
        if (statSync(p).isDirectory()) out.push(...walk(p, ext));
        else if (p.endsWith(ext)) out.push(p);
    }
    return out;
}
const lineOf = (text, index) => text.slice(0, index).split('\n').length;
const rel = p => relative(root, p).replace(/\\/g, '/');

// ---------------------------------------------------------------- whole-tree rules (Blade views)
const views = walk(join(root, VIEWS), '.blade.php');
for (const file of views) {
    // blank Blade echoes/comments (same length, so line numbers hold): "{{ $a->b }}" would end a tag at "->"
    const src = readFileSync(file, 'utf8')
        .replace(/\{\{--[\s\S]*?--\}\}|\{!![\s\S]*?!!\}|\{\{[\s\S]*?\}\}|@(?:php)\b[\s\S]*?@endphp/g, m => m.replace(/[^\n]/g, 'x'));
    const f = rel(file);

    // 1. never block pinch zoom (WCAG 1.4.4)
    for (const m of src.matchAll(/<meta[^>]+name=["']viewport["'][^>]*>/gi)) {
        if (/user-scalable\s*=\s*(no|0)|maximum-scale\s*=\s*1(\.0)?\b/i.test(m[0])) {
            fail('viewport-zoom', f, lineOf(src, m.index), 'viewport blocks zoom (user-scalable=no / maximum-scale=1)');
        }
    }

    // 2. every <img> has alt (alt="" for decoration)
    for (const m of src.matchAll(/<img\b[^>]*>/gi)) {
        if (!/\balt\s*=/.test(m[0])) fail('img-alt', f, lineOf(src, m.index), 'image without alt');
    }

    // 3. icon-only buttons/links need a name (aria-label or title)
    for (const m of src.matchAll(/<(button|a)\b([^>]*)>([\s\S]*?)<\/\1>/gi)) {
        const [, , attrs, inner] = m;
        if (/aria-label(ledby)?\s*=|\btitle\s*=/.test(attrs)) continue;
        const text = inner
            .replace(/<svg[\s\S]*?<\/svg>/gi, '')
            .replace(/<span[^>]*aria-hidden=["']true["'][^>]*>[\s\S]*?<\/span>/gi, '')
            .replace(/<[^>]+>/g, '')
            .replace(/\{\{--[\s\S]*?--\}\}/g, '')
            .trim();
        const hasIcon = /<svg|aria-hidden=["']true["']|@include\(['"]partials\.[^'"]*icon/i.test(inner);
        if (hasIcon && !text) fail('icon-button-name', f, lineOf(src, m.index), `icon-only <${m[1]}> without aria-label/title`);
    }

    // 4. sign-in links use the route, not the old PHP path
    for (const m of src.matchAll(/href=["']\/login\.php["']/g)) {
        fail('login-route', f, lineOf(src, m.index), 'use {{ route(\'login\') }} instead of /login.php');
    }

    // 5. a form field's only label must not be a decorative glyph (audit Task 5: staff Track input)
    for (const m of src.matchAll(/<label\b[^>]*>\s*<span[^>]*aria-hidden=["']true["'][^>]*>[^<]*<\/span>\s*<(input|select|textarea)\b([^>]*)>/gi)) {
        if (!/aria-label(ledby)?\s*=/.test(m[2])) fail('field-name', f, lineOf(src, m.index), 'field labelled only by an aria-hidden icon: add aria-label');
    }
}

// ---------------------------------------------------------------- whole-tree rules (motion & loading, see DESIGN.md)
const JS = 'public/assets/js';
const stripJsComments = t => t.replace(/\/\*[\s\S]*?\*\//g, m => m.replace(/[^\n]/g, ' ')).replace(/(^|[^:'"])\/\/.*$/gm, '$1');

// 6. polling goes through LivePoll (pauses when hidden/idle, backs off, stops on logout): no setInterval
for (const file of [...walk(join(root, JS), '.js'), ...views]) {
    const f = rel(file);
    if (f.endsWith('/live_poll.js') || f.endsWith('.min.js')) continue;
    const src = stripJsComments(readFileSync(file, 'utf8'));
    for (const m of src.matchAll(/\bsetInterval\s*\(/g)) {
        fail('no-setinterval', f, lineOf(src, m.index), 'use LivePoll.start({ url, every, onData }) (live_poll.js) instead of setInterval');
    }
}

// 7. both layouts load the shared loading scripts (busy buttons, page-load bar, polling loop)
for (const layout of ['components/app-layout.blade.php', 'components/driver-layout.blade.php']) {
    const path = join(root, VIEWS, layout);
    if (!existsSync(path)) continue;
    const src = readFileSync(path, 'utf8');
    for (const script of ['busy_forms.js', 'nav_progress.js', 'live_poll.js']) {
        if (!src.includes(`assets/js/${script}`)) fail('shared-scripts', `${VIEWS}/${layout}`, 0, `must load ${script}`);
    }
}

// 10. a page on the standard layout (breadcrumb bar) must load the page-frame CSS: .fig-main, .crumbs,
// .page-head and .tabs live in shipments.css (copies in a few page files), not in the layout itself
const FRAME_CSS = /(shipments|clint_shipment|shipment_list|staff_shipment|shipment_details|activity|notifications|queue_tiles)\.css/;
for (const file of views) {
    const src = readFileSync(file, 'utf8');
    const tag = src.match(/<x-app-layout\b[^>]*>/);
    if (!tag || /legacy-dashboard|profile-header|plain-layout/.test(tag[0])) continue;
    if (!FRAME_CSS.test(src)) fail('page-frame-css', rel(file), lineOf(src, tag.index), "standard layout without shipments.css: header, breadcrumb and tabs render unstyled");
}

// 8 + 9. CSS motion: endless animations only for the shared spinner; animate transform/opacity, not layout
const LAYOUT_PROPS = /\b(width|height|max-height|min-height|top|left|right|bottom|margin(-\w+)?|padding(-\w+)?)\b/;
for (const file of walk(join(root, CSS), '.css')) {
    const f = rel(file);
    const src = readFileSync(file, 'utf8').replace(/\/\*[\s\S]*?\*\//g, m => m.replace(/[^\n]/g, ' '));
    for (const m of src.matchAll(/animation(-iteration-count)?\s*:[^;}]*\binfinite\b[^;}]*/g)) {
        if (/\bat-spin\b/.test(m[0])) continue;
        warn('infinite-animation', f, lineOf(src, m.index), `"${m[0].trim().slice(0, 50)}": endless motion costs battery; use the shared .spin, or stop it`);
    }
    for (const m of src.matchAll(/transition(-property)?\s*:([^;}]*)/g)) {
        const parts = m[2].split(',').map(p => p.trim().split(/\s+/)[0]);
        const bad = parts.find(p => LAYOUT_PROPS.test(p) && !/^(var|transform|opacity)/.test(p));
        if (bad) warn('layout-animation', f, lineOf(src, m.index), `transition on "${bad}" re-lays out the page each frame; animate transform/opacity`);
    }
    for (const m of src.matchAll(/@keyframes\s+([\w-]+)\s*\{([\s\S]*?\})\s*\}/g)) {
        const prop = m[2].match(new RegExp('(?:^|[;{\\s])(' + LAYOUT_PROPS.source + ')\\s*:'));
        if (prop) warn('layout-animation', f, lineOf(src, m.index), `@keyframes ${m[1]} animates "${prop[1]}"; animate transform/opacity`);
    }
}

// ---------------------------------------------------------------- rules on this branch's changes
function git(cmd) {
    try { return execSync(`git ${cmd}`, { cwd: root, stdio: ['ignore', 'pipe', 'ignore'] }).toString(); }
    catch { return null; }
}
const hasBase = git(`rev-parse --verify --quiet ${base}`) !== null;
let changed = [];
let diff = '';
if (hasBase) {
    // committed branch changes + uncommitted work
    changed = (git(`diff --name-only ${base}...HEAD`) + '\n' + git('diff --name-only HEAD')).split('\n').filter(Boolean);
    diff = git(`diff -U0 ${base}...HEAD -- ${CSS}`) + '\n' + git(`diff -U0 HEAD -- ${CSS}`);
} else {
    console.warn(`ui:check: ${base} not found — skipping change rules (fetch it, or pass --base <ref>)`);
}
changed = [...new Set(changed)];
// new (untracked) stylesheets never show in a diff: scan them whole for the colour rule
const untrackedCss = hasBase ? (git(`ls-files --others --exclude-standard -- ${CSS}`) || '').split('\n').filter(p => p.endsWith('.css')) : [];
for (const p of untrackedCss) {
    const lines = readFileSync(join(root, p), 'utf8').split('\n');
    diff += `\n+++ b/${p}\n@@ -0,0 +1,${lines.length} @@\n` + lines.map(l => '+' + l).join('\n');
}

// 6. no new raw hex colors in app CSS: use the tokens in theme.css :root
{
    let file = null, line = 0;
    for (const l of diff.split('\n')) {
        const h = l.match(/^\+\+\+ b\/(.*)$/); if (h) { file = h[1]; continue; }
        const at = l.match(/^@@ -\d+(?:,\d+)? \+(\d+)/); if (at) { line = +at[1]; continue; }
        if (!file || !l.startsWith('+') || l.startsWith('+++')) continue;
        // comments and var(--token, #fallback) are fine: only a bare colour skips the tokens
        const code = l.slice(1).replace(/\/\*.*?\*\//g, '').replace(/var\(\s*--[\w-]+\s*,[^)]*\)/g, 'var()');
        // a mask's #000 is an alpha stop, not a colour
        if (basename(file) !== 'theme.css' && /#[0-9a-f]{3,8}\b/i.test(code) && !/^\s*(--|(-webkit-)?mask)/.test(code)) {
            warn('no-raw-hex', file, line, `raw colour "${code.trim().slice(0, 60)}": use a var(--color-…) token`);
        }
        line++;
    }
}

// 7. a changed stylesheet must have its ?v= bumped where views load it, or browsers keep the old file
const changedCss = changed.filter(p => p.startsWith(CSS + '/') && p.endsWith('.css') && existsSync(join(root, p)));
if (changedCss.length) {
    // compare the ?v= number each view uses now against the same view on the base branch
    const vOf = (text, name) => { const m = text && text.match(new RegExp(name.replace(/\./g, '\\.') + "'\\) \\}\\}\\?v=(\\d+)")); return m ? +m[1] : null; };
    for (const css of changedCss) {
        const name = basename(css);
        const users = views.filter(v => readFileSync(v, 'utf8').includes(`${name}')`));
        if (!users.length) continue;
        const bumped = users.some(v => {
            const now = vOf(readFileSync(v, 'utf8'), name);
            const before = vOf(git(`show ${base}:${rel(v)}`), name);
            return now !== null && (before === null || now > before);
        });
        if (!bumped) fail('cache-bust', css, 0, `changed, but no view raises its ?v= (e.g. ${name}') }}?v=N+1), so browsers keep the old file`);
    }
}

// ---------------------------------------------------------------- report
const rules = 12;
if (warnings.length) {
    const byRule = {};
    for (const w of warnings) (byRule[w.rule] ||= {})[w.where.split(':')[0]] = (byRule[w.rule]?.[w.where.split(':')[0]] || 0) + 1;
    for (const [rule, files] of Object.entries(byRule)) {
        const n = Object.values(files).reduce((a, b) => a + b, 0);
        console.warn(`ui:check — ${n} warning(s) [${rule}]`);
        for (const [k, c] of Object.entries(files)) console.warn(`  ${k}: ${c}`);
    }
    console.warn('  (run with --strict to list them and fail)\n');
}
if (failures.length) {
    console.error(`ui:check — ${failures.length} problem(s):\n`);
    for (const x of failures) console.error(`  [${x.rule}] ${x.where}  ${x.msg}`);
    console.error('\nSee DESIGN.md → "Before you merge".');
    process.exit(1);
}
console.log(`ui:check — ${views.length} views, ${rules} rules${hasBase ? `, changes vs ${base}` : ''}: all passed`);
