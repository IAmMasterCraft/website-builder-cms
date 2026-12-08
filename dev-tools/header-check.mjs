// Dev-only render check for the public header (Addendum E1b): in every theme
// and at every width from 320 to 1920 px, the site name must not overlap the
// main navigation or the header actions, must never cut a word, and must not
// make the page scroll sideways. It also tries a short and a long site name.
// Runs with and without JavaScript, logged out (the widest header: Join us, Listen live, Search) by
// swapping the page's /theme.css for each theme's plain CSS (?t=<key>&plain=1).
//   node dev-tools/header-check.mjs http://127.0.0.1:8080 [key,key,...] [/,/news]
// Exit code 1 when anything fails. Needs Google Chrome and playwright-core.
import { createRequire } from 'node:module';
import { readdirSync, existsSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import path from 'node:path';

const here = path.dirname(fileURLToPath(import.meta.url));
const root = path.resolve(here, '..');
const require = createRequire(import.meta.url);
const { chromium } = require(process.env.PLAYWRIGHT_CORE || path.resolve(here, '../../../node_modules/playwright-core'));
const chrome = process.env.CHROME || '/Applications/Google Chrome.app/Contents/MacOS/Google Chrome';

const [base, only, pagesArg] = process.argv.slice(2);
if (!base) {
  console.error('Usage: node dev-tools/header-check.mjs <base-url> [key,key,...] [/,/page]');
  process.exit(2);
}
const keys = (only ? only.split(',') : readdirSync(path.join(root, 'themes')))
  .filter((k) => /^[a-z0-9-]+$/.test(k) && existsSync(path.join(root, 'themes', k, 'theme.json')));
const pages = (pagesArg || '/').split(',');
const widths = [320, 360, 414, 768, 1024, 1100, 1180, 1280, 1366, 1440, 1680, 1920];
// The site's own name first; then a one-word name and a long one.
const names = [null, 'Kestrel', 'Northfield and District Allotment Holders Society'];

const browser = await chromium.launch({ executablePath: chrome, headless: true });
const failures = [];
let runs = 0;
for (const key of keys) for (const js of [true, false]) {
  const ctx = await browser.newContext({ viewport: { width: 1280, height: 800 }, reducedMotion: 'reduce', javaScriptEnabled: js });
  await ctx.route(/\/theme\.css(\?|$)/, (route) => route.continue({ url: `${base}/theme.css?t=${encodeURIComponent(key)}&plain=1` }));
  const page = await ctx.newPage();
  for (const url of pages) {
    await page.goto(base + url, { waitUntil: 'networkidle' });
    const own = await page.evaluate(() => document.querySelector('.site-header .brand-name')?.textContent ?? '');
    for (const name of js ? names : [null]) {
      if (name !== null) await page.evaluate((n) => { const el = document.querySelector('.site-header .brand-name'); if (el) el.textContent = n; }, name);
      for (const w of widths) {
        await page.setViewportSize({ width: w, height: 800 });
        // Without JavaScript the page runs no callbacks (requestAnimationFrame never fires), so wait from here.
        if (js) await page.evaluate(async () => { await document.fonts.ready; await new Promise((r) => requestAnimationFrame(() => requestAnimationFrame(r))); });
        else await page.waitForTimeout(150);
        const r = await page.evaluate(() => {
          const box = (el) => { if (!el) return null; const b = el.getBoundingClientRect(); return b.width && b.height ? { l: b.left, r: b.right, t: b.top, b: b.bottom } : null; };
          const overlap = (a, b) => a && b && a.l < b.r - 0.5 && b.l < a.r - 0.5 && a.t < b.b - 0.5 && b.t < a.b - 0.5;
          const header = document.querySelector('.site-header');
          const brand = header.querySelector('.brand');
          const nameEl = header.querySelector('.brand-name');
          const nav = header.querySelector('.site-nav');
          const navBar = nav && getComputedStyle(nav).position !== 'fixed' && getComputedStyle(header.querySelector('.nav-toggle') || nav).display === 'none';
          const items = navBar ? [...nav.querySelectorAll(':scope > ul > li')].map(box).filter(Boolean) : [];
          const actions = box(header.querySelector('.header-actions'));
          const brandBox = box(brand);
          const nameBox = box(nameEl);
          const problems = [];
          // The visible extent of the brand: its own box or its text, whichever is wider.
          const ext = brandBox && nameBox ? { l: Math.min(brandBox.l, nameBox.l), r: Math.max(brandBox.r, nameBox.r), t: Math.min(brandBox.t, nameBox.t), b: Math.max(brandBox.b, nameBox.b) } : brandBox;
          if (items.length && overlap(ext, items[0])) problems.push(`brand overlaps the first nav item (brand right ${Math.round(ext.r)}, nav left ${Math.round(items[0].l)})`);
          if (items.length && ext && ext.r > items[0].l + 0.5 && ext.t < items[0].b && items[0].t < ext.b) problems.push('brand runs into the nav');
          if (items.length && overlap(items[items.length - 1], actions)) problems.push('nav overlaps the header actions');
          if (overlap(ext, actions)) problems.push('brand overlaps the header actions');
          if (nameEl && nameBox) {
            // A word is cut when one word's text spans two line boxes.
            const text = nameEl.firstChild;
            if (text && text.nodeType === 3) {
              const re = /\S+/g; let m;
              while ((m = re.exec(text.data))) {
                const range = document.createRange();
                range.setStart(text, m.index); range.setEnd(text, m.index + m[0].length);
                const rects = [...range.getClientRects()].filter((x) => x.width > 0);
                const tops = new Set(rects.map((x) => Math.round(x.top)));
                if (tops.size > 1) problems.push(`word cut: ${m[0]}`);
              }
              const lh = parseFloat(getComputedStyle(nameEl).lineHeight) || parseFloat(getComputedStyle(nameEl).fontSize) * 1.05;
              const lines = Math.round(nameBox.b - nameBox.t) / lh;
              if (nameBox.r > window.innerWidth + 0.5) problems.push('brand runs off the screen');
              return { problems, lines: Math.round(lines) };
            }
          }
          if (document.documentElement.scrollWidth > window.innerWidth + 1) problems.push('page scrolls sideways');
          return { problems, lines: 0 };
        });
        runs++;
        // Two lines at most for the site's own name; a long name may take three.
        if (name === null && r.lines > 2) r.problems.push(`${r.lines} lines`);
        if (r.problems.length) failures.push(`${key.padEnd(12)}${js ? '' : ' (no JS)'} ${url} ${String(w).padStart(4)} ${name === null ? own : name}: ${r.problems.join('; ')}`);
      }
    }
  }
  await ctx.close();
  process.stderr.write(`${key}${js ? '' : ' (no JS)'}: done, ${failures.length} failure(s) so far\n`);
}
await browser.close();
for (const f of failures) console.log('FAIL ' + f);
console.log(`${keys.length} themes, ${runs} header layouts, ${failures.length} failed`);
process.exit(failures.length ? 1 : 0);
