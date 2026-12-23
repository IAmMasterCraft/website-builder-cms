// One JPEG of a local page, for the site agent's page_preview tool.
//   node dev-tools/page-shot.mjs <url> <out.jpg> desktop|phone
import { createRequire } from 'node:module';
import { fileURLToPath } from 'node:url';
import path from 'node:path';

const here = path.dirname(fileURLToPath(import.meta.url));
const require = createRequire(import.meta.url);
const { chromium } = require(process.env.PLAYWRIGHT_CORE || path.resolve(here, '../../../node_modules/playwright-core'));
const chrome = process.env.CHROME || '/Applications/Google Chrome.app/Contents/MacOS/Google Chrome';
const [url, out, width] = process.argv.slice(2);
if (!['localhost', '127.0.0.1'].includes(new URL(url).hostname)) process.exit(2);

const phone = width === 'phone';
const browser = await chromium.launch({ executablePath: chrome, headless: true,
  // Nothing on the page may reach another website from here.
  args: ['--host-resolver-rules=MAP * ~NOTFOUND, EXCLUDE 127.0.0.1, EXCLUDE localhost'] });
try {
  const ctx = await browser.newContext({ viewport: phone ? { width: 375, height: 812 } : { width: 1280, height: 800 }, deviceScaleFactor: 1, reducedMotion: 'reduce', isMobile: phone, hasTouch: phone });
  const page = await ctx.newPage();
  await page.goto(url, { waitUntil: 'networkidle', timeout: 20000 });
  const height = await page.evaluate(() => document.documentElement.scrollHeight);
  // Scroll through once so pictures that load late are there.
  for (let y = 0; y < Math.min(height, 6000); y += 700) { await page.evaluate((v) => window.scrollTo(0, v), y); await page.waitForTimeout(80); }
  await page.evaluate(() => window.scrollTo(0, 0));
  await page.waitForTimeout(200);
  await page.screenshot({ path: out, type: 'jpeg', quality: 70, fullPage: true, clip: { x: 0, y: 0, width: phone ? 375 : 1280, height: Math.min(height, phone ? 4000 : 3600) } });
} finally {
  await browser.close();
}
