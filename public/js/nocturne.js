/* Effets décoratifs uniquement. Les clics et le jeu gardent leurs gestionnaires. */
(() => {
  const hero = document.querySelector('.club-hero');
  if (!hero) return;

  const dust = document.createElement('span');
  dust.className = 'night-dust';
  dust.setAttribute('aria-hidden', 'true');
  hero.prepend(dust);

  const enabled = matchMedia('(hover: hover) and (pointer: fine) and (prefers-reduced-motion: no-preference)');
  for (const panel of document.querySelectorAll('#view-play .club-hero, #view-play .play-tile')) {
    let frame = 0, x, y;
    function clear() {
      cancelAnimationFrame(frame);
      frame = 0;
      panel.style.removeProperty('--depth-x');
      panel.style.removeProperty('--depth-y');
    }
    function light() {
      frame = 0;
      if (!enabled.matches) return clear();
      const box = panel.getBoundingClientRect();
      panel.style.setProperty('--depth-x', ((x - box.left) / box.width * 8 - 4).toFixed(1) + 'px');
      panel.style.setProperty('--depth-y', ((y - box.top) / box.height * 6 - 3).toFixed(1) + 'px');
    }
    panel.addEventListener('pointermove', event => {
      if (!enabled.matches || event.pointerType === 'touch') return;
      x = event.clientX;
      y = event.clientY;
      if (!frame) frame = requestAnimationFrame(light);
    }, { passive: true });
    panel.addEventListener('pointerleave', clear);
    panel.addEventListener('pointercancel', clear);
    enabled.addEventListener?.('change', clear);
  }
})();
