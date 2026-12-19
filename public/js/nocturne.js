/* Échiquier de découverte et effets visuels de l'accueil. */
(() => {
  const hero = document.querySelector('.club-hero');
  if (!hero) return;

  const dust = document.createElement('span');
  dust.className = 'night-dust';
  dust.setAttribute('aria-hidden', 'true');
  hero.prepend(dust);

  const demo = document.getElementById('heroDemo');
  const board = document.getElementById('heroBoard');
  const status = document.getElementById('heroStatus');
  const moves = [[1, 2], [2, 1], [2, -1], [1, -2], [-1, -2], [-2, -1], [-2, 1], [-1, 2]];
  const cells = [];
  let position = [4, 3];

  function paintBoard(focusKnight = false) {
    const targets = moves.map(([r, c]) => [position[0] + r, position[1] + c]);
    cells.forEach((cell, index) => {
      const r = Math.floor(index / 8), c = index % 8;
      const occupied = r === position[0] && c === position[1];
      const target = targets.some(([row, col]) => row === r && col === c);
      const name = 'abcdefgh'[c] + (8 - r);
      cell.classList.toggle('hero-knight', occupied);
      cell.classList.toggle('hero-target', target);
      cell.disabled = !target && !occupied;
      cell.setAttribute('aria-label', occupied ? 'Cavalier en ' + name : target ? 'Déplacer en ' + name : name);
      cell.replaceChildren();
      if (occupied) {
        const knight = pieceSymbol('w', 'N');
        knight.setAttribute('aria-hidden', 'true');
        cell.appendChild(knight);
        if (focusKnight) cell.focus();
      }
    });
  }

  for (let i = 0; i < 64; i++) {
    const r = Math.floor(i / 8), c = i % 8;
    const cell = document.createElement('button');
    cell.type = 'button';
    cell.className = 'hero-square' + ((r + c) % 2 ? ' hero-square-dark' : '');
    cell.addEventListener('click', () => {
      if (!cell.classList.contains('hero-target')) return;
      position = [r, c];
      paintBoard(true);
      status.textContent = 'Cavalier en ' + 'abcdefgh'[c] + (8 - r) + ' ! Essaie un autre saut.';
    });
    cells.push(cell);
    board.appendChild(cell);
  }
  document.getElementById('heroReset').addEventListener('click', () => {
    position = [4, 3];
    paintBoard();
    status.textContent = 'Choisis une case lumineuse pour déplacer le cavalier.';
  });
  paintBoard();
  demo.hidden = false;

  const enabled = matchMedia('(hover: hover) and (pointer: fine) and (prefers-reduced-motion: no-preference)');
  for (const panel of document.querySelectorAll('#view-play .club-hero, #view-play .play-tile')) {
    let frame = 0, x, y;
    function clear() {
      cancelAnimationFrame(frame);
      frame = 0;
      panel.style.removeProperty('--depth-x');
      panel.style.removeProperty('--depth-y');
      panel.style.removeProperty('--glow-x');
      panel.style.removeProperty('--glow-y');
    }
    function light() {
      frame = 0;
      if (!enabled.matches) return clear();
      const box = panel.getBoundingClientRect();
      panel.style.setProperty('--depth-x', ((x - box.left) / box.width * 8 - 4).toFixed(1) + 'px');
      panel.style.setProperty('--depth-y', ((y - box.top) / box.height * 6 - 3).toFixed(1) + 'px');
      panel.style.setProperty('--glow-x', ((x - box.left) / box.width * 100).toFixed(1) + '%');
      panel.style.setProperty('--glow-y', ((y - box.top) / box.height * 100).toFixed(1) + '%');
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
