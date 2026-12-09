// Runs before first paint: flags that JavaScript is available so CSS can
// collapse menus that JS will control. Everything else lives in modules.
document.documentElement.classList.replace('no-js', 'js');
// Wide screens start with the navigation bar; header.js then checks that the
// bar fits and switches to the Menu button (.is-compact) when it does not.
if (window.matchMedia('(min-width: 64rem)').matches) document.documentElement.classList.add('wide');
// Addendum F4: the Subtle and Lively presets start with a short load-in (header,
// headline, first action). The hidden starting state is set here, by script,
// so a page without JavaScript (or with reduced motion) is never hidden.
{
  const m = document.documentElement.dataset.motion;
  if ((m === 'subtle' || m === 'lively') && !window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
    document.documentElement.classList.add('motion-load');
  }
}
