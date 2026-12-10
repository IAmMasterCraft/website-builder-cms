// Header: glass state on scroll, full-screen mobile menu, submenu disclosures.
// Without JavaScript the header stays solid and the menu is a plain list.

export function initHeader() {
  const header = document.querySelector('.site-header');
  if (!header) return;

  // Glass bar once the page scrolls (and always solid again at the very top).
  let ticking = false;
  const onScroll = () => {
    ticking = false;
    header.classList.toggle('is-scrolled', window.scrollY > 12);
  };
  window.addEventListener('scroll', () => {
    if (!ticking) { ticking = true; requestAnimationFrame(onScroll); }
  }, { passive: true });
  onScroll();

  // Mobile menu: full-screen overlay with staggered links.
  const toggle = header.querySelector('.nav-toggle');
  const nav = document.getElementById('site-nav');
  // The bar is used on wide screens when the name, the menu and the actions fit
  // on one row; otherwise the Menu button opens the overlay (.is-compact).
  const wide = window.matchMedia('(min-width: 64rem)');
  const mobile = { get matches() { return !wide.matches || header.classList.contains('is-compact'); } };
  // Addendum F1: the side rail never needs the menu button on wide screens (its
  // list runs down the rail); every other style must fit on its own rows.
  const rail = header.classList.contains('hdr-rail');
  const fits = () => {
    if (rail) return true;
    const box = (el) => el?.getBoundingClientRect();
    const items = [...(nav?.querySelectorAll(':scope > ul > li') ?? [])].map(box).filter((b) => b && b.width);
    if (!items.length) return true;
    const brand = box(header.querySelector('.brand'));
    const name = header.querySelector('.brand-name');
    const nameBox = box(name);
    const actions = box(header.querySelector('.header-actions'));
    const row = header.querySelector('.container');
    const gap = 8;
    // Two boxes clash when they share a line and come within the gap of each other.
    const clash = (a, b) => a && b && a.width && b.width && a.top < b.bottom && b.top < a.bottom && a.left < b.right + gap && b.left < a.right + gap;
    const brandExt = brand && nameBox ? new DOMRect(Math.min(brand.left, nameBox.left), Math.min(brand.top, nameBox.top), Math.max(brand.right, nameBox.right) - Math.min(brand.left, nameBox.left), Math.max(brand.bottom, nameBox.bottom) - Math.min(brand.top, nameBox.top)) : brand;
    if (items.some((b) => clash(brandExt, b) || clash(actions, b))) return false;
    if (clash(brandExt, actions)) return false;
    if (items.some((b) => Math.abs(b.top - items[0].top) > 2)) return false;
    if (row && row.scrollWidth > row.clientWidth + 1) return false;
    if (name && nameBox) {
      const lh = parseFloat(getComputedStyle(name).lineHeight) || 20;
      if (nameBox.height > lh * 2.5) return false;
    }
    return true;
  };
  let wasCompact = null;
  const layout = () => {
    document.documentElement.classList.toggle('wide', wide.matches);
    header.classList.remove('is-compact');
    const compact = wide.matches && !fits();
    header.classList.toggle('is-compact', compact);
    const now = mobile.matches;
    if (wasCompact !== null && wasCompact !== now) setOpen(false);
    wasCompact = now;
    // With the menu button (phones, compact bar) a long name in a wide face can
    // still need three lines next to the buttons: step it down (smaller, then
    // without the initial mark, then smaller again) until it fits in two.
    header.classList.remove('brand-tight', 'brand-tighter', 'brand-tightest');
    const name = header.querySelector('.brand-name');
    const lines = () => { const lh = parseFloat(getComputedStyle(name).lineHeight) || 20; return name.getBoundingClientRect().height / lh; };
    if (now && name && lines() > 2.5) {
      for (const step of ['brand-tight', 'brand-tighter', 'brand-tightest']) {
        header.classList.add(step);
        if (lines() <= 2.5) break;
      }
    }
  };
  const label = toggle?.querySelector('.nav-toggle-label');
  const setOpen = (open, focusToggle = false) => {
    if (!toggle || !nav) return;
    toggle.setAttribute('aria-expanded', String(open));
    if (label) label.textContent = open ? 'Close' : 'Menu';
    if (open) nav.style.setProperty('--nav-top', `${Math.max(0, Math.round(header.getBoundingClientRect().bottom))}px`);
    nav.classList.toggle('open', open);
    document.body.classList.toggle('nav-open', open && mobile.matches);
    if (open && mobile.matches) {
      nav.querySelector('a, button')?.focus({ preventScroll: true });
    } else if (focusToggle) {
      toggle.focus();
    }
  };
  if (toggle && nav) {
    toggle.addEventListener('click', () => setOpen(toggle.getAttribute('aria-expanded') !== 'true'));
    nav.addEventListener('click', (e) => {
      if (e.target instanceof Element && e.target.closest('a')) setOpen(false);
    });
    // Keep Tab inside the open overlay (the toggle stays reachable to close it).
    document.addEventListener('keydown', (e) => {
      if (e.key !== 'Tab' || !nav.classList.contains('open') || !mobile.matches) return;
      const items = [toggle, ...nav.querySelectorAll('a[href], button:not([disabled])')].filter((el) => el.offsetParent !== null || el === toggle);
      const first = items[0];
      const last = items[items.length - 1];
      if (e.shiftKey && document.activeElement === first) { e.preventDefault(); last.focus(); }
      else if (!e.shiftKey && document.activeElement === last) { e.preventDefault(); first.focus(); }
    });
  }
  layout();
  let pending = false;
  window.addEventListener('resize', () => {
    if (!pending) { pending = true; requestAnimationFrame(() => { pending = false; layout(); }); }
  });
  wide.addEventListener('change', layout);
  document.fonts?.ready.then(layout);

  // Submenus: disclosure buttons; Escape and outside clicks close them.
  const subs = [...header.querySelectorAll('.site-nav .has-sub')];
  const closeAll = (except) => {
    subs.forEach((li) => {
      if (li !== except) {
        li.classList.remove('open');
        li.querySelector('.sub-toggle')?.setAttribute('aria-expanded', 'false');
      }
    });
  };
  subs.forEach((li) => {
    const btn = li.querySelector('.sub-toggle');
    let hoverAt = 0;
    btn?.addEventListener('click', () => {
      // A click right after hovering opened it keeps it open instead of closing it.
      if (li.classList.contains('open') && Date.now() - hoverAt < 700) return;
      const open = !li.classList.contains('open');
      closeAll(li);
      li.classList.toggle('open', open);
      btn.setAttribute('aria-expanded', String(open));
    });
    // Desktop: open on hover too, with a short grace period when leaving.
    let leave = null;
    li.addEventListener('pointerenter', (e) => {
      if (e.pointerType !== 'mouse' || mobile.matches || rail) return;
      clearTimeout(leave);
      closeAll(li);
      if (!li.classList.contains('open')) hoverAt = Date.now();
      li.classList.add('open');
      btn?.setAttribute('aria-expanded', 'true');
    });
    li.addEventListener('pointerleave', (e) => {
      if (e.pointerType !== 'mouse' || mobile.matches || rail) return;
      leave = setTimeout(() => { li.classList.remove('open'); btn?.setAttribute('aria-expanded', 'false'); }, 180);
    });
  });
  document.addEventListener('click', (e) => {
    if (!(e.target instanceof Element) || !e.target.closest('.has-sub')) closeAll();
  });
  // G6: the country chooser is a <details> (works without JS); Escape and a click elsewhere close it.
  const pick = header.querySelector('[data-country-pick]');
  if (pick) {
    document.addEventListener('click', (e) => {
      if (pick.open && e.target instanceof Node && !pick.contains(e.target)) pick.open = false;
    });
    pick.addEventListener('keydown', (e) => {
      if (e.key !== 'Escape' || !pick.open) return;
      e.stopPropagation();
      pick.open = false;
      pick.querySelector('summary')?.focus();
    });
  }
  document.addEventListener('keydown', (e) => {
    if (e.key !== 'Escape') return;
    const openLi = subs.find((li) => li.classList.contains('open'));
    if (openLi) {
      closeAll();
      openLi.querySelector('.sub-toggle')?.focus();
    } else if (nav?.classList.contains('open')) {
      setOpen(false, true);
    }
  });
}
