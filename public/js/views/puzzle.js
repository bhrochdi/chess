'use strict';
/* ============================================================
   PROBLÈME DU JOUR — sur l'accueil (#/jouer) et sur sa page (#/probleme). Un mat en 2 (parfois en 1) identique pour
   tous, qui change à minuit UTC. Le serveur juge : il reçoit les coups du joueur depuis la position de départ, répond
   par la défense la plus tenace et ne dit « résolu » que s'il y a mat. Ici : dessin et saisie. Tout le monde peut
   chercher ; seuls les comptes inscrits gardent leur série (textes et semaine : core/streak.js).

   L'accueil et la page montrent le même état : un problème commencé sur l'un se finit sur l'autre. Leurs éléments
   portent data-pz="…" ; seul l'échiquier de la vue affichée est dessiné.
============================================================ */
let PZ = null;            // problème du jour reçu du serveur
let pzShown = null;       // position à l'écran (même forme que les étapes de l'Académie)
let pzMoves = [];         // coups du joueur depuis la position de départ
let pzBusy = false;
let pzMate = false;       // mat trouvé ici, compté ou non pour une série
let pzStatus = null;      // { text, tone } : avis sur le dernier coup ; nul, l'invitation à jouer
let pzLoads = 0;          // seule la dernière lecture demandée est affichée

const pzDone = () => !!PZ && (PZ.solved || pzMate);

const puzzleBoardOn = id => ServerBoard($(id), {
  getGame: () => pzShown && Object.assign({}, pzShown, { status: pzShown.legalMoves.length ? 'playing' : 'open' }),
  flipped: () => !!PZ && PZ.side === 'b',
  canMove: () => !!PZ && !!pzShown && !pzBusy && !pzDone() && pzShown.legalMoves.length > 0,
  onMove: uci => puzzleMove(uci)
});
const puzzleBoards = { play: puzzleBoardOn('homePuzzleBoard'), probleme: puzzleBoardOn('puzzleBoard') };

defineRoute('probleme', () => {
  showView('probleme');
  loadPuzzle();
});

/* Relu à chaque arrivée : le jour a pu changer, le compte aussi. Les coups déjà joués aujourd'hui restent. */
async function loadPuzzle() {
  const load = ++pzLoads;
  renderPuzzle();
  try {
    const { puzzle } = await api('puzzles', 'today');
    if (load !== pzLoads || pzBusy) return;
    if (!PZ || PZ.day !== puzzle.day) {
      pzShown = puzzle.board;
      pzMoves = [];
      pzMate = false;
      pzStatus = null;
    }
    PZ = puzzle;
  } catch (e) {
    if (load !== pzLoads) return;
    if (!PZ) puzzleOffline(true);
    else pzStatus = { text: e.message, tone: 'bad' };
  }
  renderPuzzle();
}

const puzzleParts = name => document.querySelectorAll('[data-pz="' + name + '"]');

/* Aucun problème reçu (un robot n'a pas accès à /api/) : un lien vers la page publique remplace l'échiquier vide. */
function puzzleOffline(off) {
  puzzleParts('offline').forEach(el => {
    el.hidden = !off;
    el.closest('.puzzle-grid').classList.toggle('pz-off', off);
  });
}

function renderPuzzle() {
  if (!PZ) return;
  puzzleOffline(false);
  const done = pzDone();
  const state = Object.assign({}, PZ, { solved: done });
  const each = (name, fn) => puzzleParts(name).forEach(fn);
  each('mate', el => { el.textContent = tx('mat en {0}', PZ.mateIn); });
  each('date', el => { el.textContent = new Date(PZ.day + 'T00:00:00Z').toLocaleDateString(langInfo().locale, { day: 'numeric', month: 'long', timeZone: 'UTC' }); });
  each('title', el => { el.textContent = puzzleTitle(state, !!el.closest('#view-play')); });
  each('intro', el => { el.hidden = done; });
  each('account', el => { el.hidden = PZ.registered; });
  each('solution', el => { el.hidden = done; el.disabled = pzBusy; });
  each('keep', el => { el.hidden = PZ.registered || !pzMate; });
  each('next', el => { el.hidden = !done; el.classList.toggle('main', PZ.registered); });
  offerInstall($('puzzleInstall'), done);
  each('streak', el => { el.innerHTML = streakHtml(state); });
  const { text, tone } = pzStatus || (done ? { text: pzMate ? tx('Résolu : échec et mat.') : tx('Tu l’as déjà résolu aujourd’hui.'), tone: 'ok' }
    : { text: PZ.side === 'w' ? tx('À toi : touche une pièce blanche.') : tx('À toi : touche une pièce noire.'), tone: '' });
  each('status', el => {
    if (el.textContent !== text) el.textContent = text;
    el.classList.toggle('ok', tone === 'ok');
    el.classList.toggle('bad', tone === 'bad');
  });
  const board = puzzleBoards[currentView];
  if (board) { board.clearSel(); board.render(); }
}

/* « 3 jours de série · meilleure : 5 », aussi sur le profil. */
const streakCountHtml = ({ current, best }) => tx('{0} de série', '<strong>' + daysText(current) + '</strong>') + ' · ' + tx('meilleure : {0}', best);

function streakHtml(state) {
  const days = streakWeek(state).map(d =>
    '<li class="' + (d.done ? 'done' : '') + (d.today ? ' today' : '') + '"><span aria-hidden="true">' + d.name[0].toUpperCase() + '</span>' +
    '<span class="visually-hidden">' + d.name + (d.done ? ', ' + tx('résolu') : d.today ? ', ' + tx('aujourd’hui, à résoudre') : '') + '</span></li>').join('');
  const count = state.registered && state.streak && state.streak.current
    ? '<p class="pz-count">' + streakCountHtml(state.streak) + '</p>'
    : '<h3>' + tx('Ta série') + '</h3>';
  return count + '<ol class="pz-week" aria-label="' + tx('Cette semaine') + '">' + days + '</ol><p class="small">' + esc(streakNote(state)) + '</p>';
}

/* Un coup du joueur : le serveur répond « wrong » (retour à la position de départ), « continue » (le coup, puis la
   réponse de l'adversaire) ou « solved ». */
async function puzzleMove(uci) {
  const day = PZ.day;
  const moves = pzMoves.concat(uci);
  pzBusy = true;
  try {
    const res = await api('puzzles', 'attempt', { day, moves });
    if (!PZ || PZ.day !== day) return;
    if (res.status === 'wrong') {
      pzStatus = { text: tx('Pas tout à fait : l’adversaire s’en sort. La position est revenue, cherche encore.'), tone: 'bad' };
      pzMoves = [];
      pzShown = Object.assign({}, PZ.board, { hint: { square: uci.slice(2, 4), mark: '✕' } });
    } else {
      pzMoves = moves;
      pzShown = res.shown[0];
      pzStatus = null;
      if (res.status === 'continue') {
        pzStatus = { text: tx('Bien vu !'), tone: 'ok' };
        renderPuzzle();
        await new Promise(resolve => setTimeout(resolve, 650));
        if (!PZ || PZ.day !== day) return;
        pzShown = res.shown[1];
        pzStatus = { text: tx('Bien vu ! {0} ont répondu : mate en un coup.', PZ.side === 'w' ? tx('Les Noirs') : tx('Les Blancs')), tone: 'ok' };
      } else {
        pzMate = true;
        PZ.solved = PZ.registered = res.registered;
        PZ.streak = res.streak;
      }
    }
  } catch (e) {
    pzStatus = { text: e.message, tone: 'bad' };
    if (e.status === 409) setTimeout(loadPuzzle);
  } finally {
    pzBusy = false;
    renderPuzzle();
  }
}

/* Résolu sans compte : les coups repartent au serveur une fois le compte ouvert, et c'est lui qui juge. */
puzzleParts('keep').forEach(button => button.addEventListener('click', () => {
  const solved = { day: PZ.day, moves: pzMoves };
  requireAccount({ kind: 'puzzle', run: () => keepPuzzle(solved) });
}));
async function keepPuzzle(solved) {
  try {
    await api('puzzles', 'attempt', solved);
    notifyClub(tx('Compte ouvert : le problème d’aujourd’hui compte.'));
  } catch (e) { notifyClub(e.message); }
  if (puzzleBoards[currentView]) loadPuzzle();
}

puzzleParts('solution').forEach(button => button.addEventListener('click', async () => {
  if (!PZ) return;
  try {
    const { line } = await api('puzzles', 'solution', { day: PZ.day });
    pzStatus = { text: tx('Solution : {0}', line.map(sanText).join(' ')), tone: '' };
  } catch (e) {
    pzStatus = { text: e.message, tone: 'bad' };
  }
  renderPuzzle();
}));
