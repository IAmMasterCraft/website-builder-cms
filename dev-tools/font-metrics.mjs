// Dev only (Addendum F6): measures how wide each bundled font sets display
// words and figures, in em per character, and stores it in themes/fonts.json
// as "fit": {"upper", "mixed", "figures"}. design.php turns these into the
// --fit-display and --fit-figure tokens that size display heads and figures
// by their column (layout.css, .fit). Re-run after adding a font:
//   node dev-tools/font-metrics.mjs http://127.0.0.1:8080
// The widest of several long words is kept, measured at weight 800 (or the
// heaviest face) so lighter settings only ever have room to spare.
import { createRequire } from 'node:module';
import { readFileSync, writeFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import { execFileSync } from 'node:child_process';
import path from 'node:path';

const here = path.dirname(fileURLToPath(import.meta.url));
const root = path.resolve(here, '..');
const require = createRequire(import.meta.url);
const { chromium } = require(process.env.PLAYWRIGHT_CORE || path.resolve(here, '../../../node_modules/playwright-core'));
const chrome = process.env.CHROME || '/Applications/Google Chrome.app/Contents/MacOS/Google Chrome';
const base = process.argv[2];
if (!base) { console.error('Usage: node dev-tools/font-metrics.mjs <base-url>'); process.exit(2); }

const php = process.env.PHP || 'php';
const fonts = JSON.parse(execFileSync(php, ['-r', 'require "src/load.php"; $o = []; foreach (design_fonts() as $k => $f) { if (!empty($f["family"])) { $o[$k] = ["family" => $f["family"], "weights" => array_values(array_unique(array_map(static fn ($x) => (string) ($x["weight"] ?? "400"), $f["faces"])))]; } } echo json_encode($o);'], { cwd: root }).toString());
const WORDS = ['Neighbours', 'Photography', 'Community', 'Association', 'Harbourside', 'Programmes', 'Membership', 'Wednesday', 'Volunteers', 'Workshops', 'Gathering', 'Welcome'];
const FIGURES = ['1,200+', '£12,500', '24/7', '100%', '3,450', '£45.00', '2026'];

const browser = await chromium.launch({ executablePath: chrome, headless: true });
const page = await browser.newPage();
await page.goto(`${base}/theme.css?t=civic&plain=1`);
const css = await page.evaluate(() => document.body.innerText);
// Same origin, so the @font-face URLs resolve.
await page.evaluate((text) => { document.body.replaceChildren(); const st = document.createElement('style'); st.textContent = text; document.head.append(st); }, css);
const out = {};
for (const [key, f] of Object.entries(fonts)) {
  const weight = f.weights.some((w) => w.includes(' ')) ? 800 : Math.min(800, Math.max(...f.weights.map(Number)));
  out[key] = await page.evaluate(async ({ family, weight, WORDS, FIGURES }) => {
    await document.fonts.load(`${weight} 100px "${family}"`, 'AZaz09');
    const s = document.createElement('span');
    s.style.cssText = `font: ${weight} 100px "${family}", serif; white-space: nowrap; position: absolute; letter-spacing: 0;`;
    document.body.append(s);
    const widest = (list, f2) => Math.max(...list.map((w) => { s.textContent = f2(w); return s.getBoundingClientRect().width / 100 / [...f2(w)].length; }));
    const r = { upper: widest(WORDS, (w) => w.toUpperCase()), mixed: widest(WORDS, (w) => w), figures: widest(FIGURES, (w) => w) };
    s.remove();
    return Object.fromEntries(Object.entries(r).map(([k, v]) => [k, Math.round(v * 1000) / 1000]));
  }, { family: f.family, weight, WORDS, FIGURES });
}
await browser.close();
const file = path.join(root, 'themes/fonts.json');
const reg = JSON.parse(readFileSync(file, 'utf8'));
for (const [key, fit] of Object.entries(out)) if (reg.families[key]) reg.families[key].fit = fit;
writeFileSync(file, JSON.stringify(reg, null, 1) + '\n');
const vals = Object.values(out);
console.log(`${vals.length} fonts measured; upper ${Math.min(...vals.map((v) => v.upper))}-${Math.max(...vals.map((v) => v.upper))}, mixed ${Math.min(...vals.map((v) => v.mixed))}-${Math.max(...vals.map((v) => v.mixed))}`);
