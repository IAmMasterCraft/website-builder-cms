// Dev-only render check for Addendum F (sibling of header-check.mjs). Logged in
// as staff, it previews every header style, hero posture, footer style and
// section composition (the specimen pages from dev-tools/layout-specimen.php)
// in every theme, at 320 to 1920 px, and fails on:
//   - the page scrolling sideways;
//   - text or controls outside the screen (unless inside a rail or other scroller);
//   - header parts overlapping (brand, nav items, actions, search);
//   - hero parts overlapping (title, lede, actions, aside, index, counter);
//   - content left hidden with JavaScript off or with reduced motion
//     (an element of a section with opacity 0 after load).
// Usage:
//   LC_EMAIL=admin@example.org LC_PASS=... node dev-tools/layout-check.mjs http://127.0.0.1:8080 [themes] [parts]
//   parts: header,hero,footer,sections,motion (default: all). Exit code 1 when anything fails.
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
  console.error('Usage: LC_EMAIL=... LC_PASS=... node dev-tools/layout-check.mjs <base-url> [key,key,...|all] [header,hero,footer,sections,motion]');
  process.exit(2);
}
const keys = (only && only !== 'all' ? only.split(',') : readdirSync(path.join(root, 'themes')))
  .filter((k) => /^[a-z0-9-]+$/.test(k) && existsSync(path.join(root, 'themes', k, 'theme.json')));
const parts = new Set((partsArg || 'header,hero,footer,sections,motion').split(','));
const HEADERS = ['edge', 'pill', 'masthead', 'slab', 'search', 'banner', 'rail'];
const FOOTERS = ['columns', 'mast', 'statement', 'colophon', 'newsletter', 'letter'];
const HEROES = ['settled', 'stage', 'banner', 'ledge', 'corridor', 'poster', 'counter', 'index'];
const WIDE = [320, 375, 414, 768, 1024, 1280, 1440, 1920];
const KEY = [375, 768, 1440];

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

async function check(page, label, url, widths, scope, js = true) {
  await page.goto(base + url, { waitUntil: 'networkidle' });
  for (const w of widths) {
    await page.setViewportSize({ width: w, height: 800 });
    await settle(page, js);
    const problems = await page.evaluate(measure, scope);
    runs++;
    if (problems.length) { const f = `${label.padEnd(36)} ${String(w).padStart(4)} ${url}: ${[...new Set(problems)].slice(0, 4).join("; ")}`; failures.push(f); process.stderr.write(`FAIL ${f}\n`); }
  }
}

for (const key of keys) {
  const ctx = await context(key);
  const page = await ctx.newPage();
  if (parts.has('header')) for (const s of HEADERS) await check(page, `${key} header ${s}`, `/?layout_try=header:${s}`, WIDE, 'header');
  if (parts.has('hero')) for (const s of HEROES) await check(page, `${key} hero ${s}`, `/?layout_try=hero:${s}`, KEY.concat([320, 1920]), 'hero');
  if (parts.has('footer')) for (const s of FOOTERS) await check(page, `${key} footer ${s}`, `/?layout_try=footer:${s}`, [320, 375, 768, 1440], 'footer');
  if (parts.has('sections')) for (let n = 1; n <= 4; n++) await check(page, `${key} sections ${n}`, `/layout-specimen-${n}`, KEY.concat([320]), 'main');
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
await browser.close();
for (const f of failures) console.log('FAIL ' + f);
console.log(`${keys.length} themes, ${runs} layouts measured, ${failures.length} failed`);
process.exit(failures.length ? 1 : 0);
