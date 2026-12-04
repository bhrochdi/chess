/* Effets décoratifs uniquement. Les clics et le jeu gardent leurs gestionnaires. */
(() => {
  const hero = document.querySelector('.club-hero');
  if (!hero) return;

  const dust = document.createElement('span');
  dust.className = 'night-dust';
  dust.setAttribute('aria-hidden', 'true');
  hero.prepend(dust);

  const enabled = matchMedia('(hover: hover) and (pointer: fine) and (prefers-reduced-motion: no-preference)');
  for (const panel of document.querySelectorAll('.club-hero, .play-tile')) {
    let frame = 0, x, y;
    function clear() {
      cancelAnimationFrame(frame);
      frame = 0;
      panel.style.removeProperty('--glow-x');
      panel.style.removeProperty('--glow-y');
    }
    function light() {
      frame = 0;
      if (!enabled.matches) return clear();
      const box = panel.getBoundingClientRect();
      panel.style.setProperty('--glow-x', Math.round(x - box.left) + 'px');
      panel.style.setProperty('--glow-y', Math.round(y - box.top) + 'px');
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
