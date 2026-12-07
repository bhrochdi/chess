'use strict';
/* -------- Anneau des leçons : les cartes d'une catégorie debout en cercle, vues de l'intérieur --------
   Le centre du cercle est près de l'œil ; les cartes regardent le centre. La carte choisie sort de
   l'anneau jusqu'au plan de l'écran : son texte reste à l'échelle 1, sans flou ni saut à chaque tour.
   Écart fixe entre cartes, quel que soit leur nombre ; celles qui passent derrière sont cachées. */

const RING_GEOMETRY = {
  desktop: { radius: 1000, near: 160, step: 24 },
  phone: { radius: 560, near: 150, step: 27 }
};
const RING_VISIBLE_DEG = 100;

/* Écart signé le plus court entre la carte index et celle de devant, en faisant le tour. */
function ringOffset(index, current, count) {
  if (count <= 1) return 0;
  let off = ((index - current) % count + count) % count;
  if (off > count / 2) off -= count;
  return off;
}

/* Place d'une carte : transformation 3D, visibilité, voile (assombrissement) et ombre de son bord. */
function ringPlacement(offset, { radius, near, step }) {
  const a = offset * step;
  const pop = offset === 0 ? near : 0;
  const cos = Math.cos(a * Math.PI / 180);
  return {
    transform: 'translateZ(' + (radius - near) + 'px) rotateY(' + (a === 0 ? 0 : -a) + 'deg) translateZ(' + (pop - radius) + 'px)',
    visible: Math.abs(a) <= RING_VISIBLE_DEG,
    veil: Math.round((1 - (0.55 + 0.45 * Math.max(cos, 0))) * 1000) / 1000,
    shade: Math.min(0.75, Math.abs(offset) * 0.32)
  };
}

/* Carte mise devant : la dernière leçon ouverte, sinon la première en cours, la première nouvelle, la première. */
function ringStart(lessons, lastOpenedId) {
  const at = test => lessons.findIndex(test);
  const last = lastOpenedId ? at(l => l.id === lastOpenedId) : -1;
  if (last >= 0) return last;
  const going = at(l => l.status === 'en-cours');
  if (going >= 0) return going;
  return Math.max(at(l => l.status === 'nouveau'), 0);
}

/* Texte d'état et bouton d'une carte, comme l'ancienne liste. */
function ringStatusText(l) {
  return l.status === 'termine' ? 'Terminée'
    : l.status === 'en-cours' ? 'En cours · étape ' + Math.min(l.stepReached + 1, l.steps) + '/' + l.steps
    : 'Nouveau · ' + l.steps + ' étapes';
}

function ringActionText(l) {
  return l.status === 'termine' ? 'Revoir' : l.status === 'en-cours' ? 'Continuer' : 'Commencer';
}

const RING_CHEVRONS = {
  prev: '<svg viewBox="0 0 40 80" aria-hidden="true" focusable="false"><path d="M30 6 L8 40 L30 74"/></svg>',
  next: '<svg viewBox="0 0 40 80" aria-hidden="true" focusable="false"><path d="M10 6 L32 40 L10 74"/></svg>'
};
const RING_DRAG_PX = 40;

/* L'anneau dans rootEl. lessons : entrées du catalogue ; start : carte de devant au départ ;
   label : nom de la région ; onOpen(id) : ouvrir la leçon de devant ; footer : élément posé sous la carte de
   devant, sur son reflet. */
function LessonRing(rootEl, lessons, { start, label, onOpen, footer }) {
  const g = window.matchMedia('(max-width: 480px)').matches ? RING_GEOMETRY.phone : RING_GEOMETRY.desktop;
  const n = lessons.length;
  let cur = Math.min(Math.max(start, 0), n - 1);

  const region = document.createElement('div');
  region.className = 'lesson-ring';
  region.tabIndex = 0;
  region.setAttribute('role', 'region');
  region.setAttribute('aria-roledescription', 'carrousel');
  region.setAttribute('aria-label', label);
  const ring = document.createElement('div');
  ring.className = 'ring';
  const live = document.createElement('p');
  live.className = 'visually-hidden';
  live.setAttribute('aria-live', 'polite');

  const cards = lessons.map((l, i) => {
    const card = document.createElement('div');
    card.className = 'ring-card';
    const board = document.createElement('div');
    renderMiniBoard(board, l.fen, l.orientation === 'black', null);
    board.setAttribute('aria-hidden', 'true');
    const text = document.createElement('div');
    text.className = 'ring-text';
    text.innerHTML = '<h3>' + esc(l.title) + '</h3>' +
      '<p class="ring-status ' + esc(l.status) + '">' + esc(ringStatusText(l)) + '</p>' +
      '<p class="ring-summary">' + esc(l.summary) + '</p>';
    const button = document.createElement('button');
    button.textContent = ringActionText(l);
    button.addEventListener('click', e => {
      if (ringOffset(i, cur, n) !== 0) return;   // carte de côté : le clic tourne l'anneau (plus bas)
      e.stopPropagation();
      onOpen(l.id);
    });
    const veil = document.createElement('div');
    veil.className = 'veil';
    card.append(board, text, button, veil);
    card.addEventListener('click', () => { const off = ringOffset(i, cur, n); if (off !== 0) turn(off); });
    ring.appendChild(card);
    return card;
  });

  const arrows = ['prev', 'next'].map(side => {
    const b = document.createElement('button');
    b.className = 'ring-arrow ' + side;
    b.innerHTML = RING_CHEVRONS[side];
    b.setAttribute('aria-label', side === 'prev' ? 'Leçon précédente' : 'Leçon suivante');
    b.hidden = n < 2;
    b.addEventListener('click', () => turn(side === 'prev' ? -1 : 1));
    return b;
  });

  function paint() {
    cards.forEach((card, i) => {
      const off = ringOffset(i, cur, n);
      const p = ringPlacement(off, g);
      card.style.transform = p.transform;
      card.style.opacity = p.visible ? 1 : 0;
      card.style.visibility = p.visible ? '' : 'hidden';
      card.style.setProperty('--shade', p.shade);
      card.style.setProperty('--light-dir', off < 0 ? '90deg' : '270deg');
      card.querySelector('.veil').style.opacity = p.veil;
      card.classList.toggle('front', off === 0);
      card.setAttribute('aria-hidden', off === 0 ? 'false' : 'true');
      const button = card.querySelector('button');
      button.tabIndex = off === 0 ? 0 : -1;
      button.classList.toggle('primary', off === 0);   // un seul bouton principal : celui de devant
    });
    live.textContent = lessons[cur].title + ' — ' + ringStatusText(lessons[cur]);
    fit();
  }

  /* Fenêtre basse : tout l'anneau rétrécit pour que la carte de devant et le pied tiennent dans la région.
     Le pied suit le bas de la carte de devant, dont la hauteur dépend de son texte. */
  function fit() {
    const h = cards[cur].offsetHeight;
    if (!h) return;
    const top = parseFloat(getComputedStyle(region).getPropertyValue('--ring-top')) || 0;
    const room = region.clientHeight - top - (footer ? 76 : 24);
    region.style.setProperty('--ring-scale', Math.min(1, room / h).toFixed(3));
    region.style.setProperty('--front-h', h + 'px');
  }

  function turn(d) {
    if (n < 2 || !d) return;
    cur = ((cur + d) % n + n) % n;
    paint();
  }

  region.addEventListener('keydown', e => {
    if (e.key === 'ArrowLeft') { turn(-1); e.preventDefault(); }
    if (e.key === 'ArrowRight') { turn(1); e.preventDefault(); }
  });

  /* Glisser (souris ou doigt) : au-delà de 40 px on tourne d'une carte, et le clic de fin est annulé. */
  let x0 = null;
  let dragged = false;
  region.addEventListener('pointerdown', e => {
    if (e.target.closest('.ring-arrow, .ring-footer')) return;
    x0 = e.clientX;
    dragged = false;
  });
  region.addEventListener('pointerup', e => {
    if (x0 === null) return;
    const dx = e.clientX - x0;
    x0 = null;
    if (Math.abs(dx) > RING_DRAG_PX) { dragged = true; turn(dx < 0 ? 1 : -1); }
  });
  region.addEventListener('pointercancel', () => { x0 = null; });
  region.addEventListener('click', e => {
    if (dragged) { dragged = false; e.stopPropagation(); e.preventDefault(); }
  }, true);

  region.append(ring, ...arrows, live);
  if (footer) {
    footer.classList.add('ring-footer');
    region.appendChild(footer);
  }
  const watch = new ResizeObserver(fit);   // la page n'est pas encore affichée au départ ; la fenêtre peut changer
  watch.observe(region);
  watch.observe(ring.firstChild);
  rootEl.appendChild(region);
  paint();
}
