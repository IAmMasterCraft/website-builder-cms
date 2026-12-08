// Runs before first paint: flags that JavaScript is available so CSS can
// collapse menus that JS will control. Everything else lives in modules.
document.documentElement.classList.replace('no-js', 'js');
// Wide screens start with the navigation bar; header.js then checks that the
// bar fits and switches to the Menu button (.is-compact) when it does not.
if (window.matchMedia('(min-width: 64rem)').matches) document.documentElement.classList.add('wide');
