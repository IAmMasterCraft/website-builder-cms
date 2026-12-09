// Addendum F2: sections set as a rail scroll sideways. The track takes focus so
// the arrow keys scroll it, and it is named for screen readers by its heading.
const TRACKS = '.sc-cards, .people, .celebrants, .grid.cols-3, .rail-track';

export function initRails(root = document) {
  root.querySelectorAll('.comp-rail').forEach((section) => {
    const track = section.querySelector(TRACKS);
    if (!track || track.hasAttribute('tabindex')) return;
    const heading = section.querySelector('h1, h2, h3')?.textContent?.trim();
    track.setAttribute('tabindex', '0');
    track.setAttribute('aria-label', heading ? `${heading}: scroll sideways for more` : 'Scroll sideways for more');
  });
}
