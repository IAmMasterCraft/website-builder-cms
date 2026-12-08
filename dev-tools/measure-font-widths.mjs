// Dev-only: record how wide each self-hosted family sets text, so a wide display
// face (Bungee, Ultra, a monospace...) can step the site name and the display
// sizes down instead of overflowing a phone screen or wrapping a short name onto
// three lines (E1/E4). Reads the original fonts from the same google/fonts
// checkout build-fonts.mjs used (it only reads them, with HarfBuzz hb-shape) and
// writes `width` (advance per character, in em, at weight 700) into
// themes/fonts.json. Bricolage Grotesque, the face the layout was tuned with,
// is the reference: design_tokens() scales display text by reference / width.
// Usage:
//   node dev-tools/measure-font-widths.mjs <google/fonts checkout>
import { execFileSync } from 'node:child_process';
import { readFileSync, writeFileSync, existsSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import path from 'node:path';

const here = path.dirname(fileURLToPath(import.meta.url));
const root = path.resolve(here, '..');
const checkout = process.argv[2];
if (!checkout || !existsSync(checkout)) {
  console.error('Usage: node dev-tools/measure-font-widths.mjs <google/fonts checkout>');
  process.exit(2);
}
const SAMPLE = 'Harbourside Community Association neighbours helping';
const unicodes = [...SAMPLE].map((c) => 'U+' + c.codePointAt(0).toString(16).toUpperCase().padStart(4, '0')).join(',');
const registryFile = path.join(root, 'themes', 'fonts.json');
const registry = JSON.parse(readFileSync(registryFile, 'utf8'));

function measure(file, variable) {
  const args = ['--output-format=json', '--no-glyph-names', `--unicodes=${unicodes}`];
  if (variable) args.push('--variations=wght=700');
  const upem = Number(execFileSync('hb-info', ['--show-upem', file], { encoding: 'utf8' }).trim().split(/\s+/).pop());
  const out = JSON.parse(execFileSync('hb-shape', [...args, file], { encoding: 'utf8' }));
  const advance = out.reduce((s, g) => s + g.ax, 0);
  return advance / upem / [...SAMPLE].length;
}

for (const [key, f] of Object.entries(registry.families)) {
  const folder = (f.source || '').split('/').slice(-2).join('/');
  const faces = f.faces.filter((x) => x.style === 'normal');
  const face = faces.find((x) => x.variable) ?? faces.sort((a, b) => Math.abs(700 - Number(a.weight)) - Math.abs(700 - Number(b.weight)))[0] ?? f.faces[0];
  const file = path.join(checkout, folder, face.from);
  if (!existsSync(file)) {
    console.error(`${key}: ${file} not found`);
    process.exit(1);
  }
  f.width = Math.round(measure(file, face.variable) * 1000) / 1000;
  console.log(key.padEnd(30), f.width);
}
writeFileSync(registryFile, JSON.stringify(registry, null, 2) + '\n');
