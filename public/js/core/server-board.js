'use strict';
/* ===================== Échiquier piloté par le serveur =====================
   Le serveur décide (coups légaux, pendule, fin) ; ce fichier dessine l'état reçu. */

const PIECE_VALUE = { P: 1, N: 3, B: 3, R: 5, Q: 9, K: 0 };
const PLY_FLASH_MS = 900;   // durée de ply-flash (styles.css)

/* Même dessin pour le plateau, les prises et le choix de promotion. */
function pieceEl(p) {
  const pc = document.createElement('span');
  pc.className = 'pc';
  pc.append(pieceSymbol(p.col, p.t));
  return pc;
}

/* opts : { getGame, canMove() → bool, onMove(uci), flipped() } */
function ServerBoard(boardEl, opts) {
  const frame = boardEl.closest('.board-frame');
  const ranksEl = frame.querySelector('.ranks');
  const filesEl = frame.querySelector('.files');
  let selected = null;
  let targets = [];       // coups UCI partant de la case choisie
  let tabSquare = 0;
  boardEl.addEventListener('focusin', event => {
    const index = Array.prototype.indexOf.call(boardEl.children, event.target);
    if (index < 0 || index === tabSquare) return;
    boardEl.children[tabSquare].tabIndex = -1;
    tabSquare = index;
    event.target.tabIndex = 0;
  });
  boardEl.addEventListener('keydown', event => {
    if (opts.getGame()?.replayPly !== undefined) return;
    const delta = { ArrowUp: -8, ArrowDown: 8, ArrowLeft: -1, ArrowRight: 1 }[event.key];
    if (!delta) return;
    event.preventDefault();
    const next = tabSquare + delta;
    if (next < 0 || next >= 64 || (Math.abs(delta) === 1 && (next >> 3) !== (tabSquare >> 3))) return;
    boardEl.children[next].focus();
  });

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
    const focused = boardEl.contains(document.activeElement)
      ? Array.prototype.indexOf.call(boardEl.children, document.activeElement) : -1;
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
    // La SAN du serveur désigne aussi une prise en passant, dont la case d'arrivée était vide.
    const captured = advanced && last.length && game.moves[ply(game) - 1]?.includes('x');
    for (let i = 0; i < 64; i++) {
      const vr = Math.floor(i / 8), vc = i % 8;
      const r = opts.flipped() ? 7 - vr : vr;
      const c = opts.flipped() ? 7 - vc : vc;
      const sq = document.createElement('div');
      sq.className = 'sq ' + ((r + c) % 2 === 0 ? 'light' : 'dark');
      sq.tabIndex = i === tabSquare ? 0 : -1;
      sq.setAttribute('role', 'button');
      const p = pos.board[r][c];
      sq.setAttribute('aria-label', nameOf(r, c) + (p ? ', ' + PIECE_NAMES[p.t] + ', ' + (p.col === 'w' ? 'blancs' : 'noirs') : ', case vide'));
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
    if (focused >= 0) boardEl.children[focused].focus({ preventScroll: true });
    if (advanced && last.length) {
      const [from, to] = last;
      slide(from, to, flipped);
      if (game.variant !== 'chess960' && pos.board[to.r][to.c]?.t === 'K' && Math.abs(from.c - to.c) === 2) {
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
   (n = 1 pour le premier coup). Sinon, le dernier coup est surligné et la liste défile jusqu'en bas.
   game.marks (facultatif) : annotation de chaque demi-coup (?!, ?, ??) issue de l'analyse. */
function renderServerMoves(el, game, onPick) {
  const replaying = game.replayPly !== undefined;
  const current = replaying ? game.replayPly - 1 : game.moves.length - 1;
  const marks = game.marks || [];
  const position = [game.id, current, Boolean(onPick), game.moves.join(' '), marks.join(',')].join('|');
  if (el.dataset.position === position) return;
  const follow = !el.children.length || el.scrollHeight - el.scrollTop - el.clientHeight < 28
    || el.dataset.game !== String(game.id);
  const followX = el.dataset.game !== String(game.id) || el.scrollWidth - el.scrollLeft - el.clientWidth < 28;
  const scroll = el.scrollTop, scrollX = el.scrollLeft;
  el.dataset.position = position;
  el.dataset.game = String(game.id);
  el.innerHTML = '';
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
      if (san && marks[i + j]) {
        const mark = document.createElement('span');
        mark.className = 'mk ' + ANALYSIS_MARK_CLASS[marks[i + j]];
        mark.textContent = marks[i + j];
        ply.appendChild(mark);
      }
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
  /* Sur téléphone, la feuille est une bande qui défile en largeur (club.css) : même règle dans l'autre sens. */
  if (replaying && currentEl) {
    el.scrollTop = Math.max(0, currentEl.offsetTop - el.offsetTop - el.clientHeight / 2);
    el.scrollLeft = Math.max(0, currentEl.offsetLeft - el.offsetLeft - el.clientWidth / 2);
  } else if (!replaying) {
    el.scrollTop = follow ? el.scrollHeight : scroll;
    el.scrollLeft = followX ? el.scrollWidth : scrollX;
  }
}

/* receivedAt : Date.now() au moment où l'état a été reçu. Sans cadence, game.clock existe quand même (un
   chrono ascendant, game.clock.countUp) : le temps de réflexion de chaque camp s'affiche et monte, mais
   sans les signaux « pendule basse » (flag, low) qui n'ont pas de sens pour un chrono qui ne s'arrête pas.
   Chaque camp a sa barre de son côté de l'échiquier (club.css) : flipped met celle des Noirs en bas. */
function renderServerClocks(el, game, names, receivedAt, flipped) {
  el.classList.toggle('flipped', Boolean(flipped));
  const turn = game.status === 'playing' ? game.fen.split(' ')[1] : null;
  const countUp = Boolean(game.clock && game.clock.countUp);
  for (const col of ['b', 'w']) {
    let d = el.querySelector('[data-clock="' + col + '"]');
    if (!d) {
      d = document.createElement('div');
      d.className = 'clock';
      d.dataset.clock = col;
      const who = document.createElement('span');
      who.className = 'who';
      d.append(who, document.createElement('span'));
      el.appendChild(d);
    }
    const ms = remainingMs(game.clock, col, receivedAt, Date.now());
    const running = game.status === 'playing' && game.clock?.running === col;
    d.classList.toggle('running', running);
    d.classList.toggle('on-turn', turn === col);
    d.classList.toggle('countup', countUp);
    d.classList.toggle('flag', !countUp && ms !== null && ms <= 0);
    d.classList.toggle('low', !countUp && running && ms !== null && ms > 0 && ms <= LOW_TIME_MS);
    const time = countUp ? fmtElapsed(ms === null ? null : ms / 1000) : fmtClock(ms === null ? null : ms / 1000);
    if (d.firstChild.textContent !== names[col]) d.firstChild.textContent = names[col];
    if (d.lastChild.textContent !== time) d.lastChild.textContent = time;
  }
}

/* Action du bouton « Nouvelle partie » de la fenêtre de fin : fournie par la vue qui sait relancer une
   partie (contre l'ordinateur, à deux), absente pour une partie en ligne. */
let endNewAction = null;

function showServerEnd(game, visible = () => true, options = {}) {
  if (game.status !== 'finished') return;
  const t = endText(game);
  setTimeout(() => {
    if (!visible()) return;
    const winner = { '1-0': 'w', '0-1': 'b' }[game.result];
    const ownSide = game.yourColor === 'w' || game.yourColor === 'b';
    $('endOverlay').dataset.outcome = !winner ? 'draw' : ownSide && game.yourColor !== winner ? 'loss' : 'win';
    $('endTitle').textContent = t.title;
    $('endText').textContent = t.detail + '  (' + game.result + ')';
    // Invitation douce : seul l'invité, qui n'a pas de compte durable, la reçoit, et il peut la fermer d'un clic.
    $('endInvite').hidden = !(currentUser && currentUser.provider === 'guest');
    // Un seul bouton principal : « Nouvelle partie » quand la vue en propose une, sinon « Fermer ».
    endNewAction = options.onNew || null;
    $('endNew').hidden = !endNewAction;
    $('endClose').classList.toggle('primary', !endNewAction);
    $('endOverlay').classList.add('show');
    // Le focus va à « Nouvelle partie » (Entrée relance), même avant l'invitation de l'invité. La micro-tâche
    // passe après celle de modals.js, qui a mémorisé le déclencheur à qui rendre le focus à la fermeture.
    if (endNewAction) queueMicrotask(() => $('endNew').focus());
  }, 400);
}

$('endNew').addEventListener('click', () => {
  $('endOverlay').classList.remove('show');
  if (endNewAction) endNewAction();
});

/* Télécharge le PGN préparé par le serveur. */
async function downloadPgn(gameId) {
  const { filename, pgn } = await api('games', 'pgn', { id: gameId });
  const a = document.createElement('a');
  a.href = URL.createObjectURL(new Blob([pgn], { type: 'application/x-chess-pgn' }));
  a.download = filename;
  document.body.appendChild(a); a.click(); a.remove();
  setTimeout(() => URL.revokeObjectURL(a.href), 4000);
}
