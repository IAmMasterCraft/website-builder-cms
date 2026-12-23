// Browser half of the site agent's checks: every public page in the sitemap at
// 375 and 1440 px, with axe-core (serious and critical), browser errors, broken
// pictures and sideways scrolling. Exit 1 when anything is found.
//   node dev-tools/agent-browser-check.mjs http://127.0.0.1:8092
import { createRequire } from 'node:module';
import { readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import path from 'node:path';

const here = path.dirname(fileURLToPath(import.meta.url));
const require = createRequire(import.meta.url);
const { chromium } = require(process.env.PLAYWRIGHT_CORE || path.resolve(here, '../../../node_modules/playwright-core'));
const axe = readFileSync(require.resolve('axe-core/axe.min.js'), 'utf8');
const base = (process.argv[2] || '').replace(/\/$/, '');
if (!['localhost', '127.0.0.1'].includes(new URL(base).hostname)) { console.error('Local sites only.'); process.exit(2); }

const xml = await (await fetch(base + '/sitemap.xml')).text();
const pages = [...xml.matchAll(/<loc>([^<]+)<\/loc>/g)].map((m) => new URL(m[1]).pathname);
const jobs = pages.flatMap((p) => [[p, 375], [p, 1440]]);
const found = [];
const browser = await chromium.launch({ executablePath: process.env.CHROME || '/Applications/Google Chrome.app/Contents/MacOS/Google Chrome', headless: true,
  // Nothing on the page may reach another website from here.
  args: ['--host-resolver-rules=MAP * ~NOTFOUND, EXCLUDE 127.0.0.1, EXCLUDE localhost'] });
async function worker() {
  for (let job = jobs.shift(); job; job = jobs.shift()) {
    const [p, width] = job;
    const say = (what) => found.push(`${p} at ${width}: ${what}`);
    const ctx = await browser.newContext({ viewport: { width, height: 850 }, reducedMotion: 'reduce', bypassCSP: true });
    const page = await ctx.newPage();
    page.on('pageerror', (e) => say(`script error: ${e.message}`));
    page.on('console', (m) => { if (m.type() === 'error') say(`browser error: ${m.text()}`); });
    // A page that hangs is a finding, not a check that never ends.
    const hung = setTimeout(() => { say('did not finish within 40 seconds'); ctx.close().catch(() => {}); }, 40000);
    try {
      const r = await page.goto(base + p, { waitUntil: 'networkidle', timeout: 30000 });
      if (r.status() !== 200) say(`answers ${r.status()}`);
      const h = await page.evaluate(() => document.documentElement.scrollHeight);
      for (let y = 0; y < h; y += 700) { await page.evaluate((v) => window.scrollTo(0, v), y); await page.waitForTimeout(30); }
      const seen = await page.evaluate(() => ({ over: document.documentElement.scrollWidth - innerWidth, broken: [...document.images].filter((i) => i.complete && !i.naturalWidth).map((i) => i.src) }));
      if (seen.over > 1) say(`scrolls sideways by ${seen.over}px`);
      seen.broken.forEach((s) => say(`broken picture ${s}`));
      await page.evaluate(axe);
      const res = await page.evaluate(() => window.axe.run(document, { resultTypes: ['violations'] }));
      for (const v of res.violations) if (['serious', 'critical'].includes(v.impact)) say(`${v.id}: ${v.help} (${v.nodes[0].target})`);
    } catch (e) { say(e.message.split('\n')[0]); }
    clearTimeout(hung);
    await ctx.close().catch(() => {});
  }
}
await Promise.all(Array.from({ length: 4 }, worker));
await browser.close();
found.sort().forEach((f) => console.log(f));
console.log(`${pages.length} pages at 2 widths: ${found.length} findings`);
process.exit(found.length ? 1 : 0);
