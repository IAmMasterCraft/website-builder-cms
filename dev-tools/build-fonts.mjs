// Addendum E4: self-hosted fonts for the themes (dev only, never deployed).
//
// Reads dev-tools/hallmark-themes/fonts-plan.json (written by
// build-hallmark-themes.php) and a sparse checkout of the official Google
// Fonts repository (https://github.com/google/fonts), then for every family:
//   - picks the variable font (normal, and italic when a theme uses it) or,
//     for families without one, only the static weights the themes use;
//   - subsets it with HarfBuzz's hb-subset (already on the machine) to Basic
//     Latin, Latin-1, Latin Extended A/B, IPA, combining diacritics, Latin
//     Extended Additional (Yoruba ẹ ọ ṣ, Vietnamese), punctuation and currency;
//   - checks with hb-shape that ẹ ọ ṣ and é map to real glyphs;
//   - wraps it as WOFF2 (our own encoder below: null-transformed tables,
//     Brotli from Node's zlib), so no new tool is installed;
//   - copies the family's licence file beside it (LICENSE-<key>.txt).
// A family whose licence declares a Reserved Font Name is NOT subset or
// re-encoded: the OFL counts a subset as a Modified Version, which may not
// keep that name. Its published .ttf files are copied byte for byte (checked
// by SHA-256) and served as TrueType.
// Writes public/assets/fonts/*.woff2 and themes/fonts.json (the registry read
// by design_fonts()). Nothing inside the checkout is executed: the fonts are
// only read as data and passed to hb-subset/hb-shape as file arguments.
//
// Usage:
//   git clone --depth 1 --filter=blob:none --sparse https://github.com/google/fonts <dir>
//   (sparse-checkout the ofl/<family>/ folders listed in fonts-plan.json)
//   node dev-tools/build-fonts.mjs <dir>

import { execFileSync } from 'node:child_process';
import { createHash } from 'node:crypto';
import { brotliCompressSync, constants as Z } from 'node:zlib';
import { existsSync, mkdirSync, mkdtempSync, readFileSync, readdirSync, rmSync, statSync, writeFileSync, copyFileSync } from 'node:fs';
import { join, dirname } from 'node:path';
import { tmpdir } from 'node:os';
import { fileURLToPath } from 'node:url';

const ROOT = join(dirname(fileURLToPath(import.meta.url)), '..');
const OUT = join(ROOT, 'public/assets/fonts');
const PLAN = JSON.parse(readFileSync(join(ROOT, 'dev-tools/hallmark-themes/fonts-plan.json'), 'utf8'));
const SRC = process.argv[2];
if (!SRC || !existsSync(join(SRC, 'ofl'))) {
  console.error('usage: node dev-tools/build-fonts.mjs <google/fonts checkout>');
  process.exit(2);
}

export const UNICODES = 'U+0000-024F,U+0250-02FF,U+0300-036F,U+1D00-1DBF,U+1E00-1EFF,U+2000-206F,U+20A0-20C0,U+2100-2122,U+2190-2193,U+2212,U+2215,U+2C60-2C7F,U+A720-A7FF,U+FB00-FB06,U+FEFF,U+FFFD';
const PROBE = 'U+1EB9,U+1ECD,U+1E63,U+00E9,U+1EB8,U+1ECC,U+1E62,U+0301'; // ẹ ọ ṣ é Ẹ Ọ Ṣ and the combining acute
const WEIGHT_NAMES = { 100: 'Thin', 200: 'ExtraLight', 300: 'Light', 400: 'Regular', 500: 'Medium', 600: 'SemiBold', 700: 'Bold', 800: 'ExtraBold', 900: 'Black' };
const LICENCES = { 'OFL.txt': 'SIL Open Font License 1.1', 'LICENSE.txt': 'Apache License 2.0', 'UFL.txt': 'Ubuntu Font Licence 1.0' };

const commit = (() => { try { return execFileSync('git', ['-C', SRC, 'rev-parse', 'HEAD'], { encoding: 'utf8' }).trim(); } catch { return 'unknown'; } })();
const work = mkdtempSync(join(tmpdir(), 'gather-fonts-'));
mkdirSync(OUT, { recursive: true });

// ---- WOFF2 (https://www.w3.org/TR/WOFF2/) with null transforms ----------------
const KNOWN = ['cmap', 'head', 'hhea', 'hmtx', 'maxp', 'name', 'OS/2', 'post', 'cvt ', 'fpgm', 'glyf', 'loca', 'prep', 'CFF ', 'VORG', 'EBDT', 'EBLC', 'gasp', 'hdmx', 'kern', 'LTSH', 'PCLT', 'VDMX', 'vhea', 'vmtx', 'BASE', 'GDEF', 'GPOS', 'GSUB', 'EBSC', 'JSTF', 'MATH', 'CBDT', 'CBLC', 'COLR', 'CPAL', 'SVG ', 'sbix', 'acnt', 'avar', 'bdat', 'bloc', 'bsln', 'cvar', 'fdsc', 'feat', 'fmtx', 'fvar', 'gvar', 'hsty', 'just', 'lcar', 'mort', 'morx', 'opbd', 'prop', 'trak', 'Zapf', 'Silf', 'Glat', 'Gloc', 'Feat', 'Sill'];

function base128(n) {
  const bytes = [];
  do { bytes.unshift(n & 0x7f); n >>>= 7; } while (n > 0);
  return bytes.map((b, i) => (i < bytes.length - 1 ? b | 0x80 : b));
}

function sfntTables(buf) {
  const num = buf.readUInt16BE(4);
  const tables = [];
  for (let i = 0; i < num; i++) {
    const o = 12 + i * 16;
    const tag = buf.toString('latin1', o, o + 4);
    const offset = buf.readUInt32BE(o + 8);
    const length = buf.readUInt32BE(o + 12);
    tables.push({ tag, data: buf.subarray(offset, offset + length) });
  }
  return { flavor: buf.readUInt32BE(0), tables: tables.sort((a, b) => (a.tag < b.tag ? -1 : a.tag > b.tag ? 1 : 0)) };
}

export function woff2(ttf) {
  const { flavor, tables } = sfntTables(ttf);
  const dir = [];
  for (const t of tables) {
    const idx = KNOWN.indexOf(t.tag);
    const transform = t.tag === 'glyf' || t.tag === 'loca' ? 3 : 0; // 3 = null transform for glyf/loca
    if (idx >= 0) dir.push((transform << 6) | idx);
    else { dir.push((transform << 6) | 63); dir.push(...Buffer.from(t.tag, 'latin1')); }
    dir.push(...base128(t.data.length));
  }
  const stream = Buffer.concat(tables.map((t) => t.data));
  const compressed = brotliCompressSync(stream, { params: { [Z.BROTLI_PARAM_QUALITY]: 11, [Z.BROTLI_PARAM_MODE]: Z.BROTLI_MODE_FONT, [Z.BROTLI_PARAM_SIZE_HINT]: stream.length } });
  const sfntSize = 12 + 16 * tables.length + tables.reduce((s, t) => s + ((t.data.length + 3) & ~3), 0);
  const headerLen = 48;
  const unpadded = headerLen + dir.length + compressed.length;
  const total = (unpadded + 3) & ~3;
  const out = Buffer.alloc(total);
  out.writeUInt32BE(0x774f4632, 0);
  out.writeUInt32BE(flavor, 4);
  out.writeUInt32BE(total, 8);
  out.writeUInt16BE(tables.length, 12);
  out.writeUInt16BE(0, 14);
  out.writeUInt32BE(sfntSize, 16);
  out.writeUInt32BE(compressed.length, 20);
  out.writeUInt16BE(1, 24);
  out.writeUInt16BE(0, 26);
  // meta and private blocks: none (offsets/lengths stay 0)
  Buffer.from(dir).copy(out, headerLen);
  compressed.copy(out, headerLen + dir.length);
  return out;
}

/** fvar axes of a font: { wght: [min, default, max], ... } */
function axes(buf) {
  const t = sfntTables(buf).tables.find((x) => x.tag === 'fvar');
  if (!t) return {};
  const d = t.data;
  const off = d.readUInt16BE(4), count = d.readUInt16BE(8), size = d.readUInt16BE(10);
  const out = {};
  for (let i = 0; i < count; i++) {
    const o = off + i * size;
    out[d.toString('latin1', o, o + 4)] = [d.readInt32BE(o + 4) / 65536, d.readInt32BE(o + 8) / 65536, d.readInt32BE(o + 12) / 65536];
  }
  return out;
}

function subset(src, dest) {
  execFileSync('hb-subset', [`--font-file=${src}`, `--output-file=${dest}`, `--unicodes=${UNICODES}`, '--layout-features+=tnum,lnum,onum,pnum,case,zero,frac,ss01', '--no-hinting'], { stdio: ['ignore', 'ignore', 'pipe'] });
}

/** Probe characters the font cannot shape (precomposed or as base + combining mark): [] when all render in this face. */
function missing(file) {
  return PROBE.split(',').filter((u) => {
    const out = execFileSync('hb-shape', [`--font-file=${file}`, `--unicodes=${u}`, '--no-glyph-names', '--no-positions', '--no-clusters'], { encoding: 'utf8' });
    return /[[|]0[|\]]/.test(out.trim());
  });
}

// ---- Families ------------------------------------------------------------------
const registry = {};
let totalBytes = 0;
const problems = [];
for (const fam of PLAN.families) {
  const folder = fam.family.toLowerCase().replace(/[^a-z0-9]/g, '');
  const dir = ['ofl', 'apache', 'ufl'].map((l) => join(SRC, l, folder)).find((d) => existsSync(d));
  if (!dir) { problems.push(`${fam.family}: not in the repository`); continue; }
  const files = readdirSync(dir);
  const meta = readFileSync(join(dir, 'METADATA.pb'), 'utf8');
  const category = (meta.match(/category: "([A-Z_]+)"/) || [])[1] || 'SANS_SERIF';
  const licenceFile = Object.keys(LICENCES).find((f) => files.includes(f));
  // The names reserved in the copyright header (before the licence text itself).
  const header = licenceFile ? readFileSync(join(dir, licenceFile), 'utf8').split(/This Font Software is licensed/)[0] : '';
  const rfn = /reserved\s+font\s+names?/i.test(header) ? header.replace(/\s+/g, ' ').replace(/^.*?reserved font names?\s*/i, '').replace(/[.\s]+$/, '') : null;
  const stem = files.find((f) => f.endsWith('.ttf'))?.replace(/(-[A-Za-z]+)?(\[.*\])?\.ttf$/, '') ?? '';
  const vfNormal = files.find((f) => f.includes('[') && !/-Italic\[/.test(f));
  const vfItalic = files.find((f) => /-Italic\[/.test(f));
  const jobs = [];
  if (vfNormal) {
    jobs.push({ src: vfNormal, style: 'normal', variable: true });
    if (fam.italic.length && vfItalic) jobs.push({ src: vfItalic, style: 'italic', variable: true });
  } else {
    const statics = files.filter((f) => f.endsWith('.ttf') && !f.includes('['));
    const pick = (w, italic) => {
      const want = italic ? (w === 400 ? 'Italic' : `${WEIGHT_NAMES[w]}Italic`) : WEIGHT_NAMES[w];
      const exact = statics.find((f) => f === `${stem}-${want}.ttf`);
      if (exact) return { file: exact, weight: w };
      if (!italic && statics.length === 1) return { file: statics[0], weight: 400 };
      // nearest available weight
      const avail = Object.entries(WEIGHT_NAMES).map(([n, name]) => ({ n: Number(n), f: `${stem}-${italic ? (Number(n) === 400 ? 'Italic' : `${name}Italic`) : name}.ttf` })).filter((x) => statics.includes(x.f));
      avail.sort((a, b) => Math.abs(a.n - w) - Math.abs(b.n - w));
      return avail[0] ? { file: avail[0].f, weight: avail[0].n } : null;
    };
    const seen = new Set();
    for (const [list, italic] of [[fam.normal, false], [fam.italic, true]]) {
      for (const w of list) {
        const p = pick(w, italic);
        if (!p || seen.has(p.file)) continue;
        seen.add(p.file);
        jobs.push({ src: p.file, style: italic ? 'italic' : 'normal', variable: false, weight: p.weight });
      }
    }
  }
  const faces = [];
  for (const job of jobs) {
    const tmp = join(work, `${fam.key}-${job.style}-${job.weight ?? 'v'}.ttf`);
    if (rfn) copyFileSync(join(dir, job.src), tmp); else subset(join(dir, job.src), tmp);
    const gaps = missing(tmp);
    if (gaps.includes('U+00E9')) problems.push(`${fam.family} ${job.src}: no é`);
    const ttf = readFileSync(tmp);
    const ax = axes(ttf);
    const weight = job.variable ? (ax.wght ? `${ax.wght[0]} ${ax.wght[2]}` : '400') : String(job.weight);
    const ext = rfn ? 'ttf' : 'woff2';
    const name = job.variable ? `${fam.key}-wght-${job.style}.${ext}` : `${fam.key}-${job.weight}-${job.style}.${ext}`;
    const data = rfn ? ttf : woff2(ttf);
    const sha = (b) => createHash('sha256').update(b).digest('hex');
    if (rfn && sha(data) !== sha(readFileSync(join(dir, job.src)))) problems.push(`${fam.family} ${job.src}: copy differs from the published file`);
    writeFileSync(join(OUT, name), data);
    totalBytes += data.length;
    faces.push({ marks_fall_back: gaps, file: name, format: rfn ? 'truetype' : 'woff2', style: job.style, weight, variable: job.variable, axes: Object.keys(ax), bytes: data.length, from: job.src, ...(rfn ? { unmodified: true, sha256: sha(data) } : {}) });
  }
  if (licenceFile) copyFileSync(join(dir, licenceFile), join(OUT, `LICENSE-${fam.key}.txt`));
  registry[fam.key] = {
    family: fam.family,
    category,
    licence: LICENCES[licenceFile] ?? 'unknown',
    licence_file: `LICENSE-${fam.key}.txt`,
    reserved_font_name: rfn,
    source: `https://github.com/google/fonts/tree/${commit}/${dir.slice(SRC.length + 1)}`,
    roles: fam.roles,
    themes: fam.themes,
    faces,
  };
  process.stdout.write(`${fam.family}: ${faces.map((f) => `${f.file} ${(f.bytes / 1024).toFixed(1)} KB`).join(', ')}\n`);
}
rmSync(work, { recursive: true, force: true });
writeFileSync(join(ROOT, 'themes/fonts.json'), JSON.stringify({ source: 'https://github.com/google/fonts', commit, unicodes: UNICODES, families: registry }, null, 1) + '\n');
console.log(`${Object.keys(registry).length} families, ${(totalBytes / 1024 / 1024).toFixed(2)} MB (woff2 subsets, plus unmodified TrueType for reserved font names)`);
if (problems.length) { console.error(problems.join('\n')); process.exit(1); }
