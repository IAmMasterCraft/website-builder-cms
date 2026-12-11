// Dev-only render check for Addendum F (sibling of header-check.mjs). Logged in
// as staff, it previews every header style, hero posture, footer style and
// section composition (the specimen pages from dev-tools/layout-specimen.php)
// in every theme, at 320 to 1920 px, and fails on:
//   - the page scrolling sideways;
//   - text or controls outside the screen (unless inside a rail or other scroller);
//   - header parts overlapping (brand, nav items, actions, search);
//   - hero parts overlapping (title, lede, actions, aside, index, counter);
//   - content left hidden with JavaScript off or with reduced motion
//     (an element of a section with opacity 0 after load);
//   - a word broken across lines in a display head or figure (h1, h2, hero
//     title, banner name, footer mast/statement line, stat and metric figures,
//     point titles):
//     each word's Range must sit on one line box. Words break only at spaces,
//     hyphens and slashes; overflow-wrap is a safety net, never the layout;
//   - a stats or figure list whose last row is a single card under a fuller row;
//   - a fitted head (.fit, a size container) laid out narrower than the same
//     head without containment when that one fits (no shrink-wrapped column).
// Usage:
//   LC_EMAIL=admin@example.org LC_PASS=... node dev-tools/layout-check.mjs http://127.0.0.1:8080 [themes] [parts]
//   parts: header,hero,footer,sections,motion,chapters,partners (default: all). Exit code 1 when anything fails.
//   partners (Addendum H7): /groups, the first group pages it links to, /programmes and the first programme pages.
//   chapters (Addendum G8): /chapters and every chapter page it links to, and, when the site has
//   "Choose your country" on, each header style with the country panel open.
import { createRequire } from 'node:module';
import { readdirSync, existsSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import path from 'node:path';

const here = path.dirname(fileURLToPath(import.meta.url));
const root = path.resolve(here, '..');
const require = createRequire(import.meta.url);
const { chromium } = require(process.env.PLAYWRIGHT_CORE || path.resolve(here, '../../../node_modules/playwright-core'));
const chrome = process.env.CHROME || '/Applications/Google Chrome.app/Contents/MacOS/Google Chrome';
const [base, only, partsArg] = process.argv.slice(2);
if (!base || !process.env.LC_EMAIL || !process.env.LC_PASS) {
  console.error('Usage: LC_EMAIL=... LC_PASS=... node dev-tools/layout-check.mjs <base-url> [key,key,...|all] [header,hero,footer,sections,motion,chapters]');
  process.exit(2);
}
const keys = (only && only !== 'all' ? only.split(',') : readdirSync(path.join(root, 'themes')))
  .filter((k) => /^[a-z0-9-]+$/.test(k) && existsSync(path.join(root, 'themes', k, 'theme.json')));
const parts = new Set((partsArg || 'header,hero,footer,sections,motion,chapters,partners').split(','));
const HEADERS = ['edge', 'pill', 'masthead', 'slab', 'search', 'banner', 'rail'];
const FOOTERS = ['columns', 'mast', 'statement', 'colophon', 'newsletter', 'letter'];
const HEROES = ['settled', 'stage', 'banner', 'ledge', 'corridor', 'poster', 'counter', 'index'];
const ALL = [320, 375, 414, 768, 960, 1024, 1280, 1440, 1920];

const browser = await chromium.launch({ executablePath: chrome, headless: true });
const failures = [];
let runs = 0;

async function context(key, js = true, reduced = true) {
  const ctx = await browser.newContext({ viewport: { width: 1280, height: 800 }, reducedMotion: reduced ? 'reduce' : 'no-preference', javaScriptEnabled: js });
  // Log in with JavaScript on (the login form works either way), then keep the cookie.
  const login = await browser.newContext();
  const lp = await login.newPage();
  await lp.goto(base + '/login');
  await lp.fill('input[name=email]', process.env.LC_EMAIL);
  await lp.fill('input[name=password]', process.env.LC_PASS);
  await Promise.all([lp.waitForNavigation(), lp.click('form[action="/login"] button[type=submit]')]);
  await ctx.addCookies(await login.cookies());
  await login.close();
  await ctx.route(/\/theme\.css(\?|$)/, (route) => route.continue({ url: `${base}/theme.css?t=${encodeURIComponent(key)}&plain=1` }));
  return ctx;
}

async function settle(page, js) {
  if (js) await page.evaluate(async () => { await document.fonts.ready; await new Promise((r) => requestAnimationFrame(() => requestAnimationFrame(r))); });
  else await page.waitForTimeout(120);
}

/** The checks, run in the page. */
function measure(scope) {
  const box = (el) => { if (!el) return null; const b = el.getBoundingClientRect(); return b.width > 0.5 && b.height > 0.5 ? { l: b.left, r: b.right, t: b.top, b: b.bottom } : null; };
  const overlap = (a, b) => a && b && a.l < b.r - 1 && b.l < a.r - 1 && a.t < b.b - 1 && b.t < a.b - 1;
  // Pairs of elements (never one inside the other) whose boxes overlap.
  const clashes = (els, what) => {
    const list = els.filter((el) => el && visible(el) && box(el));
    for (let i = 0; i < list.length; i++) for (let j = i + 1; j < list.length; j++) {
      if (list[i].contains(list[j]) || list[j].contains(list[i])) continue;
      if (overlap(box(list[i]), box(list[j]))) problems.push(`${what} overlap: ${list[i].className || list[i].tagName} / ${list[j].className || list[j].tagName}`);
    }
  };
  const visible = (el) => { const s = getComputedStyle(el); return s.display !== 'none' && s.visibility !== 'hidden'; };
  const problems = [];
  if (document.documentElement.scrollWidth > window.innerWidth + 1) problems.push(`page scrolls sideways (${document.documentElement.scrollWidth - window.innerWidth}px)`);
  const scroller = (el) => { for (let p = el.parentElement; p && p !== document.body; p = p.parentElement) { const o = getComputedStyle(p).overflowX; if (o !== 'visible') return true; if (getComputedStyle(p).position === 'fixed' && p.closest('.site-nav')) return true; } return false; };
  const sel = scope === 'header' ? '.site-header, .site-banner' : scope === 'footer' ? '.site-footer' : 'main';
  document.querySelectorAll(`${sel} :is(h1, h2, h3, h4, p, a, button, input, label, li, figure, img)`).forEach((el) => {
    if (!visible(el) || el.closest('[hidden], .sr-only, [aria-hidden="true"], .skip-link, .marquee, .slider, .carousel-ui')) return;
    const b = box(el);
    if (!b || scroller(el)) return;
    if (b.r > window.innerWidth + 1 || b.l < -1) problems.push(`off screen: ${el.tagName.toLowerCase()}.${[...el.classList].slice(0, 2).join('.')} (${Math.round(b.l)}..${Math.round(b.r)})`);
  });
  if (scope === 'header') {
    const h = document.querySelector('.site-header');
    const navBar = h && getComputedStyle(h.querySelector('.nav-toggle') || h).display === 'none';
    if (h) clashes([h.querySelector('.brand'), ...h.querySelectorAll('.header-actions > *')].concat(navBar ? [...h.querySelectorAll('.site-nav > ul > li')] : []), 'header parts');
  }
  if (scope === 'hero') {
    const hero = document.querySelector('main .blk-hero');
    if (hero) {
      clashes(['.hero-title', '.lede', '.hero-actions', '.hero-aside', '.hero-index', '.hero-counter', '.hero-float', '.hero-controls', '.hero-proof'].map((s) => hero.querySelector(s)), 'hero parts');
    }
  }
  // Display heads and figures: no word may span two line boxes.
  const heads = scope === 'header' ? '.site-header .brand, .banner-name' : scope === 'footer' ? '.ftr-mast-word, .ftr-statement-line, .site-footer h2' : 'main :is(h1, h2, .hero-title, .stat-value, .metric-value, .sm-chip-value, .point > h3)';
  if (scope !== 'hidden') document.querySelectorAll(heads).forEach((el) => {
    if (!visible(el) || !box(el) || el.closest('[hidden], .sr-only, [aria-hidden="true"]')) return;
    const walker = document.createTreeWalker(el, NodeFilter.SHOW_TEXT);
    for (let n = walker.nextNode(); n; n = walker.nextNode()) {
      if (n.parentElement?.closest('.sr-only, [aria-hidden="true"]') && !n.parentElement.closest('.split-word')) continue;
      const re = /[^\s\-\u2010-\u2014\/]+/g;
      let m;
      while ((m = re.exec(n.data))) {
        if (m[0].length < 2) continue;
        const r = document.createRange();
        r.setStart(n, m.index); r.setEnd(n, m.index + m[0].length);
        const tops = new Set([...r.getClientRects()].filter((q) => q.width > 0.5).map((q) => Math.round(q.top / 3)));
        if (tops.size > 1) problems.push(`word breaks: "${m[0]}" in ${el.tagName.toLowerCase()}.${[...el.classList].slice(0, 2).join('.')}`);
      }
    }
  });
  if (scope === 'main' || scope === 'hero') document.querySelectorAll('main :is(.stats, .metrics)').forEach((ul) => {
    if (!visible(ul) || getComputedStyle(ul).display === 'flex') return;
    const rows = new Map();
    [...ul.children].forEach((li) => { const t = Math.round(li.getBoundingClientRect().top); rows.set(t, (rows.get(t) || 0) + 1); });
    const counts = [...rows.values()];
    if (counts.length > 1 && counts[counts.length - 1] === 1 && counts[0] > 1) problems.push(`orphan card: ${[...ul.classList].join('.')} rows ${counts.join('+')}`);
  });
  if (scope !== 'hidden') {
    const fits = [...document.querySelectorAll('.fit')].filter((el) => visible(el) && box(el));
    const before = fits.map((el) => el.getBoundingClientRect().width);
    // Without any size container that holds a fitted head, and at full size
    // (.figs and .points stay: they set the column layout of stats, figure grids and points).
    const boxes = [...new Set([...document.querySelectorAll('.fit-t')].flatMap((t) => { const up = []; for (let a = t.parentElement; a && a !== document.body; a = a.parentElement) if (getComputedStyle(a).containerType === 'inline-size' && !a.classList.contains('figs') && !a.classList.contains('points')) up.push(a); return up; }))];
    boxes.forEach((el) => { el.style.containerType = 'normal'; });
    fits.forEach((el) => { const t = el.querySelector(':scope > .fit-t'); if (t) t.style.fontSize = '1em'; });
    const after = fits.map((el) => el.getBoundingClientRect().width);
    // Did the uncontained head fit inside every ancestor (content box) up to its section's container?
    const fitsIn = fits.map((el) => {
      const r = el.getBoundingClientRect();
      const stop = el.closest('.container') || document.body;
      for (let a = el.parentElement; a; a = a.parentElement) {
        const b = a.getBoundingClientRect(); const cs = getComputedStyle(a);
        if (r.left < b.left + parseFloat(cs.paddingLeft) + parseFloat(cs.borderLeftWidth) - 1 || r.right > b.right - parseFloat(cs.paddingRight) - parseFloat(cs.borderRightWidth) + 1) return false;
        if (a === stop) break;
      }
      return true;
    });
    boxes.forEach((el) => { el.style.containerType = ''; });
    fits.forEach((el) => { const t = el.querySelector(':scope > .fit-t'); if (t) t.style.fontSize = ''; });
    // A real collapse: narrower than the uncontained head, which itself fitted its parent's content box.
    fits.forEach((el, i) => { if (before[i] < after[i] - 2 && fitsIn[i]) problems.push(`fitted head width changed: ${el.tagName.toLowerCase()}.${[...el.classList].slice(0, 2).join('.')} ${Math.round(after[i])} -> ${Math.round(before[i])}px`); });
  }
  if (scope === 'hidden') {
    // Everything inside the sections must be visible once the page has loaded (no-JS and reduced motion).
    document.querySelectorAll('main .blk [data-reveal], main .blk .split-word, main .blk .hero-title').forEach((el) => {
      if (el.closest('[hidden]')) return;
      let o = 1; for (let p = el; p && p !== document.body; p = p.parentElement) o *= parseFloat(getComputedStyle(p).opacity);
      if (o < 0.99) problems.push(`hidden after load: ${el.tagName.toLowerCase()}.${[...el.classList].slice(0, 2).join('.')} (opacity ${o.toFixed(2)})`);
    });
  }
  return problems;
}

async function check(page, label, url, widths, scope, js = true, prep = null) {
  await page.goto(base + url, { waitUntil: 'networkidle' });
  for (const w of widths) {
    await page.setViewportSize({ width: w, height: 800 });
    await settle(page, js);
    if (prep) { await page.evaluate(prep); await settle(page, js); }
    const problems = await page.evaluate(measure, scope);
    runs++;
    if (problems.length) { const f = `${label.padEnd(36)} ${String(w).padStart(4)} ${url}: ${[...new Set(problems)].slice(0, 4).join("; ")}`; failures.push(f); process.stderr.write(`FAIL ${f}\n`); }
  }
}

// Chapter pages to check: every one linked from /chapters (at most 8); is the country chooser on?
let chapterPages = [];
let hasCountryPick = false;
if (parts.has('chapters')) {
  const c0 = await context(keys[0]);
  const p0 = await c0.newPage();
  await p0.goto(base + '/chapters', { waitUntil: 'networkidle' });
  chapterPages = [...new Set(await p0.$$eval('main a[href^="/chapters/"]', (as) => as.map((a) => a.getAttribute('href'))))].slice(0, 8);
  hasCountryPick = (await p0.$('[data-country-pick]')) !== null;
  await c0.close();
}

// H7: group and programme pages to check (found from the lists; at most 3 of each).
let partnerPages = [];
if (parts.has('partners')) {
  const c0 = await context(keys[0]);
  const p0 = await c0.newPage();
  await p0.goto(base + '/groups', { waitUntil: 'networkidle' });
  const groups = [...new Set(await p0.$$eval('main a[href^="/groups/"]', (as) => as.map((a) => a.getAttribute('href'))))].slice(0, 3);
  const r = await p0.goto(base + '/programmes', { waitUntil: 'networkidle' });
  const programmes = r && r.status() === 200 ? ['/programmes', ...[...new Set(await p0.$$eval('main a[href^="/programmes/"]', (as) => as.map((a) => a.getAttribute('href'))))].slice(0, 3)] : [];
  partnerPages = ['/groups', ...groups, ...programmes];
  await c0.close();
}

for (const key of keys) {
  const ctx = await context(key);
  const page = await ctx.newPage();
  if (parts.has('header')) for (const s of HEADERS) await check(page, `${key} header ${s}`, `/?layout_try=header:${s}`, ALL, 'header');
  if (parts.has('hero')) for (const s of HEROES) await check(page, `${key} hero ${s}`, `/?layout_try=hero:${s}`, ALL, 'hero');
  if (parts.has('footer')) for (const s of FOOTERS) await check(page, `${key} footer ${s}`, `/?layout_try=footer:${s}`, ALL, 'footer');
  if (parts.has('sections')) for (let n = 1; n <= 8; n++) await check(page, `${key} sections ${n}`, `/layout-specimen-${n}`, ALL, n > 4 ? 'hero' : 'main');
  if (parts.has('partners')) for (const href of partnerPages) await check(page, `${key} partners`, href, ALL, 'main');
  if (parts.has('chapters')) {
    // G8: the chapters list and each chapter page (found from the list), then the header's country panel, open.
    await check(page, `${key} chapters list`, '/chapters', ALL, 'main');
    for (const href of chapterPages) await check(page, `${key} chapter`, href, ALL, 'main');
    if (hasCountryPick) for (const s of HEADERS) await check(page, `${key} country panel ${s}`, `/chapters?layout_try=header:${s}`, ALL, 'header', true, () => { const d = document.querySelector('[data-country-pick]'); if (d) d.open = true; });
  }
  await ctx.close();
  if (parts.has('motion')) {
    // No JavaScript, and reduced motion with JavaScript: everything shows, for each motion preset.
    for (const [js, label] of [[false, 'no JS'], [true, 'reduced motion']]) {
      const c2 = await context(key, js, true);
      const p2 = await c2.newPage();
      for (const m of ['still', 'subtle', 'lively']) await check(p2, `${key} ${label} ${m}`, `/?layout_try=motion:${m},header:pill`, [375, 1440], 'hidden', js);
      if (parts.has('header')) for (const s of ['masthead', 'search', 'rail']) await check(p2, `${key} ${label} header ${s}`, `/?layout_try=header:${s}`, [375, 1440], 'header', js);
      await c2.close();
    }
  }
  process.stderr.write(`${key}: done, ${failures.length} failure(s) so far\n`);
}
for (const f of failures) console.log('FAIL ' + f);
console.log(`${keys.length} themes, ${runs} layouts measured, ${failures.length} failed`);
// Report first: closing Chrome can hang after a long run.
await Promise.race([browser.close(), new Promise((r) => setTimeout(r, 5000))]);
process.exit(failures.length ? 1 : 0);
