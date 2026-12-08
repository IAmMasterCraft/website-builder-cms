// Dev-only: render the theme gallery's preview images (E4, DE4) from the demo
// content. For each theme it opens the home page with ?theme_preview=<key>
// (staff only, so it logs in first), waits for fonts and images, and saves the
// top of the page as themes/<key>/preview.webp (600x375, from a 1200x750 view).
// Usage:
//   node dev-tools/theme-previews.mjs http://127.0.0.1:8080 email:password [key,key,...]
import { createRequire } from 'node:module';
import { writeFileSync, readdirSync, existsSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import path from 'node:path';

const here = path.dirname(fileURLToPath(import.meta.url));
const root = path.resolve(here, '..');
const require = createRequire(import.meta.url);
const { chromium } = require(process.env.PLAYWRIGHT_CORE || path.resolve(here, '../../../node_modules/playwright-core'));
const chrome = process.env.CHROME || '/Applications/Google Chrome.app/Contents/MacOS/Google Chrome';

const [base, login, only] = process.argv.slice(2);
if (!base || !login || !login.includes(':')) {
  console.error('Usage: node dev-tools/theme-previews.mjs <base-url> <email:password> [key,key,...]');
  process.exit(2);
}
const keys = (only ? only.split(',') : readdirSync(path.join(root, 'themes')))
  .filter((k) => /^[a-z0-9-]+$/.test(k) && existsSync(path.join(root, 'themes', k, 'theme.json')));

const browser = await chromium.launch({ executablePath: chrome, headless: true });
const ctx = await browser.newContext({ viewport: { width: 1200, height: 750 }, deviceScaleFactor: 1, reducedMotion: 'reduce' });
const page = await ctx.newPage();
const [email, pass] = [login.slice(0, login.indexOf(':')), login.slice(login.indexOf(':') + 1)];
await page.goto(base + '/login');
await page.fill('input[name=email]', email);
await page.fill('input[name=password]', pass);
await Promise.all([page.waitForNavigation(), page.click('form[action="/login"] button[type=submit]')]);
if (new URL(page.url()).pathname === '/login') throw new Error('Login failed for ' + email + ' (still on /login)');

const cdp = await ctx.newCDPSession(page);
let total = 0;
for (const key of keys) {
  await page.goto(`${base}/?theme_preview=${encodeURIComponent(key)}`, { waitUntil: 'networkidle' });
  await page.evaluate(async () => { await document.fonts.ready; });
  await page.waitForTimeout(300);
  const shot = await cdp.send('Page.captureScreenshot', {
    format: 'webp', quality: 72,
    clip: { x: 0, y: 0, width: 1200, height: 750, scale: 0.5 },
  });
  const buf = Buffer.from(shot.data, 'base64');
  writeFileSync(path.join(root, 'themes', key, 'preview.webp'), buf);
  total += buf.length;
  console.log(key.padEnd(16), String(Math.round(buf.length / 1024)).padStart(4), 'KB');
}
console.log(`${keys.length} previews, ${(total / 1024).toFixed(0)} KB in all`);
await browser.close();
