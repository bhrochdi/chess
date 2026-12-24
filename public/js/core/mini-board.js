'use strict';
/* -------- Petit échiquier : la position d'après une étape, dans l'éditeur des leçons et sur la leçon mise en avant par l'Académie -------- */

/* Coup joué sur l'échiquier, écrit dans un champ de l'éditeur : ajouté à la suite, ou à la place de la réponse. */
function appendMove(text, san, mode) {
  if (mode === 'replace') return san;
  return [text.trim(), san].filter(Boolean).join(' ');
}

/* el : conteneur vide ; fen : position à montrer ; flipped : Noirs en bas ; lastMove : coup UCI à surligner.
   opts facultatif { legal, onMove } : legal, coups UCI → SAN donnés par le serveur ; sans coup, lecture seule. */
function renderMiniBoard(el, fen, flipped, lastMove, opts) {
  const { board, turn } = parseFen(fen);
  const legal = Object.keys(opts?.legal || {});
  const playable = legal.length > 0;
  const at = sq => sq ? { r: 8 - +sq[1], c: FILES.indexOf(sq[0]) } : null;
  const nameOf = (r, c) => FILES[c] + (8 - r);
  const last = lastMove ? [at(lastMove.slice(0, 2)), at(lastMove.slice(2, 4))] : [];
  let selected = null;   // case de départ choisie
  let targets = [];      // coups UCI qui en partent

  el.className = 'board mini' + (playable ? ' playable' : '');
  if (playable) el.removeAttribute('role'); else el.setAttribute('role', 'img');
  el.setAttribute('aria-label', tx('Position : {0}', fen));

  async function onSquare(name) {
    const hits = targets.filter(u => u.slice(2, 4) === name);
    if (hits.length) {
      selected = null; targets = [];
      let uci = hits[0].slice(0, 4);
      if (hits.some(u => u.length === 5)) uci += (await askPromotion(turn)).toLowerCase();
      opts.onMove(uci);
      return;
    }
    targets = legal.filter(u => u.slice(0, 2) === name);
    selected = targets.length ? name : null;
    paint();
    el.querySelector('[aria-label="' + name + '"]')?.focus();   // le clavier garde sa case après le redessin
  }

  function paint() {
    el.innerHTML = '';
    for (let i = 0; i < 64; i++) {
      const r = flipped ? 7 - Math.floor(i / 8) : Math.floor(i / 8);
      const c = flipped ? 7 - i % 8 : i % 8;
      const name = nameOf(r, c);
      const sq = document.createElement('div');
      sq.className = 'sq ' + ((r + c) % 2 === 0 ? 'light' : 'dark');
      const p = board[r][c];
      if (p) {
        sq.appendChild(pieceEl(p));
        sq.classList.add(p.col === 'w' ? 'piece-w' : 'piece-b');
      }
      if (last.some(s => s.r === r && s.c === c)) sq.classList.add('lastmove');
      if (playable) {
        if (selected === name) sq.classList.add('selected');
        if (targets.some(u => u.slice(2, 4) === name)) sq.classList.add(p ? 'capture-hint' : 'move-hint');
        sq.tabIndex = 0;
        sq.setAttribute('role', 'button');
        sq.setAttribute('aria-label', name);
        sq.addEventListener('click', () => onSquare(name));
        sq.addEventListener('keydown', e => { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); onSquare(name); } });
      }
      el.appendChild(sq);
    }
  }

  paint();
}
