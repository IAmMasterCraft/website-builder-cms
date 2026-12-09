// Addendum F4: the Lively preset's word reveal on display headings and its
// signature moments (at most two a page). Subtle and Lively share the load-in
// (boot.js), the scroll reveals (motion.js) and pointer feedback (CSS). Still and
// classic sites skip this module's work. Never on prices, bookings or forms.

const root = document.documentElement;
const reduced = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

// Split a heading's words into masked spans; the heading keeps its accessible
// name in aria-label and the spans are hidden from assistive technology.
function splitWords(el) {
  // F6: a fitted heading keeps its text in a sizing span; split inside that.
  const target = el.querySelector(':scope > .fit-t') ?? el;
  if (target.children.length || el.classList.contains('is-split')) return false;
  const text = (target.textContent ?? '').trim();
  if (!text || text.length > 140) return false;
  el.setAttribute('aria-label', text);
  const frag = document.createDocumentFragment();
  text.split(/\s+/).forEach((word, i) => {
    if (i) frag.append(' ');
    const outer = document.createElement('span');
    outer.className = 'split-word';
    outer.setAttribute('aria-hidden', 'true');
    const inner = document.createElement('span');
    inner.textContent = word;
    inner.style.setProperty('--wi', String(Math.min(i, 12)));
    outer.append(inner);
    frag.append(outer);
  });
  target.replaceChildren(frag);
  el.classList.add('is-split');
  return true;
}

export function initMotionPresets() {
  const preset = root.dataset.motion;
  if (reduced || preset !== 'lively') return;
  const hasIO = 'IntersectionObserver' in window;

  // b. Word reveal: the hero headline at load, statement headings as they arrive.
  const hero = document.querySelector('main .hero-title');
  if (hero && splitWords(hero)) requestAnimationFrame(() => hero.classList.add('words-in'));
  const later = [...document.querySelectorAll('main .comp-statement :is(h2, .ftr-statement-line)')].filter(splitWords);
  if (later.length) {
    if (!hasIO) later.forEach((h) => h.classList.add('words-in'));
    else {
      const io = new IntersectionObserver((entries) => entries.forEach((e) => {
        if (e.isIntersecting) { e.target.classList.add('words-in'); io.unobserve(e.target); }
      }), { rootMargin: '0px 0px -15% 0px' });
      later.forEach((h) => io.observe(h));
    }
  }

  // d. Signature moments: the first two pinned, rail or statement sections that
  // are not about money, bookings or forms.
  const banned = '.blk-tiers, .blk-price-list, .blk-services, .blk-subscribe, .blk-contact, .blk-donate, .comp-offer, .comp-form, .comp-table';
  const picks = [...document.querySelectorAll('main .blk:is(.comp-pinned, .comp-rail, .comp-statement)')]
    .filter((s) => !s.matches(banned) && !s.querySelector('form')).slice(0, 2);
  picks.forEach((s) => { s.dataset.signature = s.classList.contains('comp-pinned') ? 'pinned' : (s.classList.contains('comp-rail') ? 'rail' : 'statement'); });
  // Fallback for browsers without scroll-driven animations: one IntersectionObserver.
  if (picks.length && hasIO && !CSS.supports('animation-timeline: view()')) {
    const io = new IntersectionObserver((entries) => entries.forEach((e) => {
      if (e.isIntersecting) { e.target.classList.add('sig-in'); io.unobserve(e.target); }
    }), { rootMargin: '0px 0px -20% 0px' });
    picks.forEach((s) => io.observe(s));
  }
}
