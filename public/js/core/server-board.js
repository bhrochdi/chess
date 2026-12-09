'use strict';
/* ===================== Échiquier piloté par le serveur =====================
   Le serveur décide (coups légaux, pendule, fin) ; ce fichier dessine l'état reçu. */

const PIECE_VALUE = { P: 1, N: 3, B: 3, R: 5, Q: 9, K: 0 };
const PLY_FLASH_MS = 900;   // durée de ply-flash (styles.css)

/* Pièce d'une case. Blancs : glyphe contour (♔…♙), posé sur le glyphe plein que la feuille de style dessine
   depuis data-fill ; le texte de la case reste ainsi le glyphe de la pièce. Noirs : glyphe plein seul.
   \uFE0E impose le rendu texte (♟ s'afficherait sinon en émoji). */
function pieceEl(p) {
  const pc = document.createElement('span');
  pc.className = 'pc';
  if (PIECE_SHAPES[p.t]) {         // fou et roi : dessin SVG (pieceSymbol, util.js)
    pc.append(pieceSymbol(p.col, p.t));
  } else if (p.col === 'w') {
    pc.textContent = GLYPH.w[p.t];
    pc.dataset.fill = GLYPH.b[p.t] + '\uFE0E';
  } else {
    pc.textContent = GLYPH.b[p.t] + '\uFE0E';
  }
  return pc;
}

/* opts : { getGame, canMove() → bool, onMove(uci), flipped() } */
function ServerBoard(boardEl, opts) {
  const frame = boardEl.closest('.board-frame');
  const ranksEl = frame.querySelector('.ranks');
  const filesEl = frame.querySelector('.files');
  let selected = null;
  let targets = [];       // coups UCI partant de la case choisie

  let painted = null;     // état et sélection dont les cases sont à l’écran

  function coords() {
    ranksEl.innerHTML = ''; filesEl.innerHTML = '';
    for (let i = 0; i < 8; i++) {
      const r = document.createElement('span');
      r.textContent = opts.flipped() ? i + 1 : 8 - i;
      ranksEl.appendChild(r);
      const f = document.createElement('span');
      f.textContent = FILES[opts.flipped() ? 7 - i : i];
      filesEl.appendChild(f);
    }
  }

  const nameOf = (r, c) => FILES[c] + (8 - r);

  async function onSquare(r, c) {
    const game = opts.getGame();
    if (!game || game.status !== 'playing' || !opts.canMove()) return;
    const here = nameOf(r, c);
    const hits = targets.filter(u => u.slice(2, 4) === here);
    if (hits.length) {
      selected = null; targets = [];
      let uci = hits[0].slice(0, 4);
      if (hits.some(u => u.length === 5)) {
        uci += (await askPromotion(parseFen(game.fen).turn)).toLowerCase();
        const current = opts.getGame();
        if (!boardEl.closest('.view.active') || current?.id !== game.id || current?.fen !== game.fen || !opts.canMove()) return;
      }
      opts.onMove(uci);
      return;
    }
    const from = game.legalMoves.filter(u => u.slice(0, 2) === here);
    selected = from.length ? { r, c } : null;
    targets = from;
    render();
  }

  function render() {
    const game = opts.getGame();
    const flipped = opts.flipped();
    // Les pendules et la fin d'une requête peuvent redemander le même dessin pendant un déplacement.
    if (painted && painted.game === game && painted.selected === selected && painted.flipped === flipped) return;
    const before = painted;
    painted = { game, selected, flipped };
    coords();
    boardEl.innerHTML = '';
    if (!game) return;
    const previous = before && before.game;
    const ply = g => g.replayPly ?? g.moves.length;
    const advanced = previous && game.id && previous.id === game.id && before.flipped === flipped
      && (ply(game) === ply(previous) + 1 || (game.mode === 'ai' && ply(game) === ply(previous) + 2));
    const pos = parseFen(game.fen);
    let king = null;
    if (game.inCheck) {
      for (let r = 0; r < 8; r++) for (let c = 0; c < 8; c++) {
        const p = pos.board[r][c];
        if (p && p.t === 'K' && p.col === pos.turn) king = { r, c };
      }
    }
    const last = game.lastMove ? [squareOf(game.lastMove.from), squareOf(game.lastMove.to)] : [];
    /* Un coup qui vient d'être joué (et lui seul, pas un simple redessin) anime le plateau : dernier coup qui
       s'allume, éclat sur une prise, pouls sur le roi mis en échec. */
    boardEl.classList.toggle('fresh', Boolean(advanced));
    let captured = false;
    if (advanced && last.length && previous.fen) {
      const to = last[1];
      captured = Boolean(parseFen(previous.fen).board[to.r][to.c]);
    }
    for (let i = 0; i < 64; i++) {
      const vr = Math.floor(i / 8), vc = i % 8;
      const r = opts.flipped() ? 7 - vr : vr;
      const c = opts.flipped() ? 7 - vc : vc;
      const sq = document.createElement('div');
      sq.className = 'sq ' + ((r + c) % 2 === 0 ? 'light' : 'dark');
      sq.tabIndex = 0;
      sq.setAttribute('role', 'gridcell');
      const p = pos.board[r][c];
      if (p) {
        sq.appendChild(pieceEl(p));
        sq.classList.add(p.col === 'w' ? 'piece-w' : 'piece-b');
      }
      if (last.some(s => s.r === r && s.c === c)) sq.classList.add('lastmove');
      if (selected && selected.r === r && selected.c === c) sq.classList.add('selected');
      if (king && king.r === r && king.c === c) sq.classList.add('in-check');
      if (captured && last[1].r === r && last[1].c === c) sq.classList.add('capture-burst');
      if (targets.some(u => u.slice(2, 4) === nameOf(r, c))) sq.classList.add(p ? 'capture-hint' : 'move-hint');
      const act = () => onSquare(r, c);
      sq.addEventListener('click', act);
      sq.addEventListener('keydown', e => { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); act(); } });
      boardEl.appendChild(sq);
    }
    if (advanced && last.length) {
      const [from, to] = last;
      slide(from, to, flipped);
      if (pos.board[to.r][to.c]?.t === 'K' && Math.abs(from.c - to.c) === 2) {
        slide({ r: to.r, c: to.c > from.c ? 7 : 0 }, { r: to.r, c: (from.c + to.c) / 2 }, flipped);
      }
    }
  }

  function slide(from, to, flipped) {
    const index = to.r * 8 + to.c;
    const square = boardEl.children[flipped ? 63 - index : index];
    const direction = flipped ? -1 : 1;
    square.style.setProperty('--from-file', (from.c - to.c) * direction);
    square.style.setProperty('--from-rank', (from.r - to.r) * direction);
    square.classList.add('piece-arrives');
  }

  return { render, clearSel: () => { selected = null; targets = []; } };
}

/* Pièces prises : game.captured.w = lettres FEN des pièces prises par les Blancs. */
function renderServerSide(rootEl, game) {
  const pieces = letters => letters.map(l => ({ col: l === l.toUpperCase() ? 'w' : 'b', t: l.toUpperCase() }));
  const byWhite = pieces(game.captured.w), byBlack = pieces(game.captured.b);
  const symbols = arr => arr.map(p => pieceSymbol(p.col, p.t));
  rootEl.querySelector('[data-cap="w"]').replaceChildren(...symbols(byWhite));
  rootEl.querySelector('[data-cap="b"]').replaceChildren(...symbols(byBlack));
  const sum = arr => arr.reduce((a, p) => a + PIECE_VALUE[p.t], 0);
  const dw = sum(byWhite) - sum(byBlack);
  rootEl.querySelector('[data-score="w"]').textContent = dw > 0 ? '+' + dw : '';
  rootEl.querySelector('[data-score="b"]').textContent = dw < 0 ? '+' + (-dw) : '';
}

/* En relecture (game.replayPly défini), le coup affiché est surligné et onPick(n) reçoit le demi-coup cliqué
   (n = 1 pour le premier coup). Sinon, le dernier coup est surligné et la liste défile jusqu'en bas. */
function renderServerMoves(el, game, onPick) {
  el.innerHTML = '';
  const replaying = game.replayPly !== undefined;
  const current = replaying ? game.replayPly - 1 : game.moves.length - 1;
  let currentEl = null;
  for (let i = 0; i < game.moves.length; i += 2) {
    const num = document.createElement('span');
    num.className = 'num';
    num.textContent = (i / 2 + 1) + '.';
    el.appendChild(num);
    for (let j = 0; j < 2; j++) {
      const ply = document.createElement('span');
      ply.className = 'ply';
      const san = game.moves[i + j];
      ply.textContent = san ? sanFr(san) : '';
      if (i + j === current) { ply.classList.add('latest'); currentEl = ply; }
      if (san && onPick) {
        ply.classList.add('pick');
        ply.tabIndex = 0;
        ply.setAttribute('role', 'button');
        const n = i + j + 1;
        ply.addEventListener('click', () => onPick(n));
        ply.addEventListener('keydown', e => { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); onPick(n); } });
      }
      el.appendChild(ply);
    }
  }
  /* Le coup qui vient de s'ajouter à la feuille s'allume. Un redessin sans nouveau coup ne rejoue rien ; s'il
     survient pendant l'éclairage (la fin de la requête redessine aussitôt), l'animation reprend où elle en était. */
  const key = (game.id || '') + ':' + game.moves.length;
  const [shownId, shownN] = (el.dataset.plies || '').split(':');
  if (shownId === String(game.id || '') && game.moves.length > +shownN) el.plyNew = { key, at: Date.now() };
  el.dataset.plies = key;
  const since = el.plyNew && el.plyNew.key === key ? Date.now() - el.plyNew.at : Infinity;
  if (since < PLY_FLASH_MS && !replaying && currentEl) {
    currentEl.classList.add('ply-new');
    currentEl.style.animationDelay = -since + 'ms';
  }
  if (replaying && currentEl) el.scrollTop = Math.max(0, currentEl.offsetTop - el.offsetTop - el.clientHeight / 2);
  else if (!replaying) el.scrollTop = el.scrollHeight;
}

/* receivedAt : Date.now() au moment où l'état a été reçu. */
function renderServerClocks(el, game, names, receivedAt) {
  el.innerHTML = '';
  for (const col of ['b', 'w']) {
    const d = document.createElement('div');
    d.className = 'clock';
    const ms = remainingMs(game.clock, col, receivedAt, Date.now());
    if (game.clock && game.status === 'playing' && game.clock.running === col) d.classList.add('running');
    if (ms !== null && ms <= 0) d.classList.add('flag');
    /* Moins de 10 s : la pendule bat. La pendule est redessinée sans cesse : le battement est calé sur l'heure,
       pour reprendre où il en était au lieu de repartir de zéro à chaque dessin. */
    else if (d.classList.contains('running') && ms !== null && ms <= LOW_TIME_MS) {
      d.classList.add('low');
      d.style.animationDelay = -(Date.now() % 1000) + 'ms';
    }
    d.innerHTML = '<span class="who">' + esc(names[col]) + '</span>' + fmtClock(ms === null ? null : ms / 1000);
    el.appendChild(d);
  }
}

function showServerEnd(game, visible = () => true) {
  if (game.status !== 'finished') return;
  const t = endText(game);
  setTimeout(() => {
    if (!visible()) return;
    $('endTitle').textContent = t.title;
    $('endText').textContent = t.detail + '  (' + game.result + ')';
    // Invitation douce : seul l'invité, qui n'a pas de compte durable, la reçoit, et il peut la fermer d'un clic.
    $('endInvite').hidden = !(currentUser && currentUser.provider === 'guest');
    $('endOverlay').classList.add('show');
  }, 400);
}

/* Télécharge le PGN préparé par le serveur. */
async function downloadPgn(gameId) {
  const { filename, pgn } = await api('games', 'pgn', { id: gameId });
  const a = document.createElement('a');
  a.href = URL.createObjectURL(new Blob([pgn], { type: 'application/x-chess-pgn' }));
  a.download = filename;
  document.body.appendChild(a); a.click(); a.remove();
  setTimeout(() => URL.revokeObjectURL(a.href), 4000);
}
