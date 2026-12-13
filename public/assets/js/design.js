// Design screen: live preview and contrast checks. Mirrors design_tokens()
// and design_contrast_report() in src/lib/design.php (tests pin the PHP side).
const form = document.querySelector('[data-design]');
const configEl = document.getElementById('design-config');

export const hexOk = (h) => /^#[0-9a-f]{6}$/i.test(h);
const toRgb = (h) => [1, 3, 5].map((i) => parseInt(h.slice(i, i + 2), 16));
const toHex = (rgb) => '#' + rgb.map((c) => Math.max(0, Math.min(255, Math.round(c))).toString(16).padStart(2, '0')).join('');
export const mix = (a, b, t) => { const x = toRgb(a); const y = toRgb(b); return toHex(x.map((c, i) => c + (y[i] - c) * t)); };
export function luminance(h) {
  return toRgb(h).reduce((sum, c, i) => {
    const s = c / 255;
    const lin = s <= 0.04045 ? s / 12.92 : ((s + 0.055) / 1.055) ** 2.4;
    return sum + [0.2126, 0.7152, 0.0722][i] * lin;
  }, 0);
}
export const contrast = (a, b) => { const la = luminance(a); const lb = luminance(b); return (Math.max(la, lb) + 0.05) / (Math.min(la, lb) + 0.05); };
// Light ink is a warm near-white, as in design_tokens() and themes/base.css.
const LIGHT = '#fcfcf8';
export const bestInk = (bg) => (contrast(bg, LIGHT) >= contrast(bg, '#111111') ? LIGHT : '#111111');
export const isDarkGround = (h) => luminance(h) < 0.18;
export function ensureContrast(fg, bg, target = 4.5) {
  const towards = isDarkGround(bg) ? '#ffffff' : '#000000';
  let c = fg;
  for (let i = 0; i < 20 && contrast(c, bg) < target; i++) c = mix(c, towards, 0.1);
  return c;
}
// Focus ring: the accent, or its nearest shade keeping 3:1 on the page and its second tone, else ink (focus_color()).
export function focusColor(accent, bg, bg2 = '') {
  let c = ensureContrast(accent, bg, 3);
  if (bg2 && isDarkGround(bg2) === isDarkGround(bg)) c = ensureContrast(c, bg2, 3);
  const ok = contrast(c, bg) >= 3 && (!bg2 || contrast(c, bg2) >= 3);
  return ok ? c : bestInk(bg);
}

export function tokens(d, fonts, radii, scales = {}) {
  const brandStrong = mix(d.brand, '#000000', 0.28);
  // Soft tints mix toward white, or toward the page on a dark theme (E4).
  const softBase = isDarkGround(d.surface ?? '#ffffff') ? d.surface : '#ffffff';
  const accentSoft = mix(d.accent, softBase, 0.86);
  const darkInk = bestInk(brandStrong);
  const [s, m, l, xl] = radii[d.radius] ?? [6, 10, 16, 24];
  return {
    '--c-brand': d.brand,
    '--c-brand-strong': brandStrong,
    '--c-brand-ink': bestInk(d.brand),
    '--c-brand-soft': mix(d.brand, softBase, 0.9),
    '--c-on-dark-strong': darkInk,
    '--c-on-dark': darkInk === LIGHT ? '#e9eef4' : '#1b1b1b',
    '--c-on-dark-muted': darkInk === LIGHT ? mix('#e9eef4', brandStrong, 0.22) : mix('#1b1b1b', brandStrong, 0.25),
    '--c-accent': d.accent,
    '--c-accent-strong': mix(d.accent, '#000000', 0.18),
    '--c-accent-ink': bestInk(d.accent),
    '--c-accent-soft': accentSoft,
    '--c-accent-text': ensureContrast(d.accent, accentSoft),
    '--c-link': ensureContrast(d.accent, d.surface ?? '#ffffff'),
    '--c-focus': focusColor(d.accent, d.surface ?? '#ffffff', hexOk(d.surface_2 ?? '') ? d.surface_2 : ''),
    '--focus-ring': `color-mix(in srgb, ${d.accent} 30%, transparent)`,
    '--font-heading': fonts[d.heading_font] ?? '',
    '--font-body': fonts[d.body_font] ?? '',
    '--display-scale': String(scales[d.heading_font] ?? 1),
    '--radius-s': `${s}px`, '--radius-m': `${m}px`, '--radius-l': `${l}px`, '--radius-xl': `${xl}px`,
    '--button-radius': d.button === 'square' ? `${s}px` : d.button === 'rounded' ? `${m}px` : '999px',
  };
}

if (form && configEl) {
  let config;
  try { config = JSON.parse(configEl.textContent ?? '{}'); } catch { config = null; }
  if (config) init(config);
}

function init(config) {
  const frame = document.querySelector('[data-preview-frame]');
  const field = (name) => form.elements.namedItem(name);
  const radioValue = (name) => form.querySelector(`input[name="${name}"]:checked`)?.value ?? '';
  const theme = config.theme;

  // Colour pickers sync with the hex text fields (the text field is what is submitted).
  form.querySelectorAll('input[type="color"][data-color-for]').forEach((picker) => {
    const text = document.getElementById(picker.dataset.colorFor);
    if (!text) return;
    picker.hidden = false;
    picker.addEventListener('input', () => { text.value = picker.value; update(); });
    text.addEventListener('input', () => { if (hexOk(text.value.trim())) { picker.value = text.value.trim().toLowerCase(); update(); } });
  });

  const current = () => ({
    theme,
    brand: field('brand').value.trim().toLowerCase(),
    accent: field('accent').value.trim().toLowerCase(),
    heading_font: field('heading_font').value,
    body_font: field('body_font').value,
    radius: radioValue('radius'),
    button: radioValue('button'),
    surface: config.defaults[theme]?.surface ?? '#ffffff',
    surface_2: config.defaults[theme]?.surface_2 ?? '',
  });

  function applyToFrame() {
    const d = current();
    if (!hexOk(d.brand) || !hexOk(d.accent)) return;
    const doc = frame?.contentDocument;
    if (!doc?.documentElement) return;
    const t = tokens(d, config.fonts, config.radii, config.scales);
    Object.entries(t).forEach(([prop, value]) => doc.documentElement.style.setProperty(prop, value));
  }

  function updateContrast() {
    const d = current();
    if (!hexOk(d.brand) || !hexOk(d.accent)) return;
    const t = tokens(d, config.fonts, config.radii, config.scales);
    const pairs = [
      [t['--c-brand-ink'], d.brand], [t['--c-accent-ink'], d.accent], [d.accent, d.surface],
      [t['--c-on-dark'], t['--c-brand-strong']], [t['--c-on-dark-muted'], t['--c-brand-strong']],
      [t['--c-focus'], d.surface, 3],
    ];
    pairs.forEach(([fg, bg, min = 4.5], i) => {
      const li = form.querySelector(`[data-check="${i}"]`);
      if (!li) return;
      const ratio = contrast(fg, bg);
      const ok = Math.round(ratio * 100) / 100 >= min;
      li.className = ok ? 'pass' : 'fail';
      li.querySelector('.contrast-ratio').textContent = `${ratio.toFixed(2)}:1`;
      const badge = li.querySelector('.badge');
      badge.textContent = ok ? 'Pass' : 'Too low';
      badge.className = `badge ${ok ? 'ok' : 'bad'}`;
      const svg = li.querySelector('svg');
      svg?.querySelector('rect')?.setAttribute('fill', bg);
      svg?.querySelector('text')?.setAttribute('fill', fg);
    });
  }

  function update() { applyToFrame(); updateContrast(); }

  form.addEventListener('input', update);
  form.addEventListener('change', update);
  frame?.addEventListener('load', () => {
    applyToFrame();
    // Keep visitors' links from navigating the preview away.
    frame.contentDocument?.addEventListener('click', (e) => {
      if (e.target instanceof Element && e.target.closest('a, button, form')) e.preventDefault();
    }, true);
  });

  // Preview page: switch the frame straight away (the Show button is the no-JS path).
  const pageForm = document.querySelector('[data-preview-page]');
  const pageSelect = pageForm?.querySelector('select[name="page"]');
  pageForm?.querySelectorAll('[data-no-js-only]').forEach((el) => { el.hidden = true; });
  pageSelect?.addEventListener('change', () => {
    if (!frame) return;
    frame.src = `${pageSelect.value}?theme_preview=${encodeURIComponent(theme)}${frame.dataset.frameExtra ?? ''}`;
    frame.title = `Preview of ${pageSelect.selectedOptions[0]?.textContent ?? 'the site'} in this theme`;
  });

  document.querySelectorAll('[data-width]').forEach((btn) => {
    btn.hidden = false;
    btn.addEventListener('click', () => {
      document.querySelectorAll('[data-width]').forEach((b) => b.setAttribute('aria-pressed', String(b === btn)));
      frame?.parentElement?.style.setProperty('--frame-width', btn.dataset.width);
    });
  });
  form.querySelectorAll('[data-confirm-click]').forEach((btn) => {
    btn.addEventListener('click', (e) => { if (!window.confirm(btn.dataset.confirmClick)) e.preventDefault(); });
  });
  update();
}

// F1/F4: the Layout form previews in the frame as the owner changes it (Save makes it live).
const layoutForm = document.querySelector('[data-layout-form]');
const layoutFrame = document.querySelector('[data-preview-frame]');
if (layoutForm && layoutFrame) {
  const show = () => {
    const parts = ['header', 'footer', 'hero', 'motion', 'density', 'sections'].map((k) => `${k}:${layoutForm.elements.namedItem(k)?.value ?? ''}`);
    const extra = `&layout_try=${encodeURIComponent(parts.join(','))}`;
    layoutFrame.dataset.frameExtra = extra;
    const page = document.querySelector('[data-preview-page] select[name="page"]')?.value ?? '/';
    layoutFrame.src = `${page}?theme_preview=${encodeURIComponent(layoutFrame.dataset.theme ?? '')}${extra}`;
  };
  layoutForm.querySelectorAll('select').forEach((sel) => sel.addEventListener('change', show));
}

// Gallery: filter the cards as the owner types or picks a genre (the form still works without JS).
const filter = document.querySelector('[data-gallery-filter]');
const gallery = document.querySelector('[data-gallery]');
if (filter && gallery) {
  const count = document.querySelector('[data-gallery-count]');
  const cards = [...gallery.querySelectorAll('[data-theme-card]')];
  const total = count?.textContent?.match(/of (\d+)/)?.[1] ?? String(cards.length);
  const run = () => {
    const words = (filter.querySelector('input[name="q"]')?.value ?? '').toLowerCase().split(/\s+/).filter(Boolean);
    let shown = 0;
    cards.forEach((card) => {
      const ok = words.every((w) => (card.dataset.search ?? '').includes(w));
      card.hidden = !ok;
      if (ok) shown++;
    });
    if (count) count.textContent = shown ? `Showing ${shown} of ${total} themes.` : `No theme matches. Try another word or choose All.`;
  };
  // Typing narrows the cards on the page; a genre reloads the gallery for that genre (as without JS).
  filter.querySelector('input[name="q"]')?.addEventListener('input', run);
  filter.querySelectorAll('input[name="genre"]').forEach((r) => r.addEventListener('change', () => filter.requestSubmit()));
}
