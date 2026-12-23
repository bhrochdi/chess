'use strict';
/* ============================================================
   PROBLÈME DU JOUR — #/probleme. Un mat en 2 (parfois en 1) identique pour tous, qui change à minuit UTC.
   Le serveur juge : il reçoit les coups du joueur depuis la position de départ, répond par la défense la plus tenace
   et ne dit « résolu » que s'il y a mat. Ici : dessin et saisie. Tout le monde peut chercher ; seuls les comptes
   inscrits gardent leur série.
============================================================ */
let PZ = null;            // problème du jour reçu du serveur
let pzShown = null;       // position à l'écran (même forme que les étapes de l'Académie)
let pzMoves = [];         // coups du joueur depuis la position de départ
let pzBusy = false;
let pzDone = false;
let pzStatus = '';

const puzzleBoard = ServerBoard($('puzzleBoard'), {
  getGame: () => pzShown && Object.assign({}, pzShown, { status: pzShown.legalMoves.length ? 'playing' : 'open' }),
  flipped: () => !!PZ && PZ.side === 'b',
  canMove: () => !!PZ && !!pzShown && !pzBusy && !pzDone && pzShown.legalMoves.length > 0,
  onMove: uci => puzzleMove(uci)
});

defineRoute('probleme', () => {
  showView('probleme');
  loadPuzzle();
});

async function loadPuzzle() {
  try {
    const { puzzle } = await api('puzzles', 'today');
    PZ = puzzle;
    pzShown = puzzle.board;
    pzMoves = [];
    pzDone = puzzle.solved;
    pzBusy = false;
    pzStatus = puzzle.solved ? 'Déjà résolu aujourd’hui : bravo ! Reviens demain pour un nouveau problème.' : '';
    renderPuzzle();
  } catch (e) {
    $('puzzleStatus').textContent = e.message;
  }
}

function renderPuzzle() {
  if (!PZ) return;
  const side = PZ.side === 'w' ? 'Les Blancs' : 'Les Noirs';
  $('puzzleGoal').textContent = side + ' jouent et font mat en ' + PZ.mateIn + (PZ.mateIn > 1 ? ' coups.' : ' coup.');
  $('puzzleStatus').textContent = pzStatus;
  $('puzzleRetry').hidden = !(pzMoves.length || (pzShown && pzShown.fen !== PZ.board.fen)) || pzDone;
  $('puzzleSolution').disabled = pzBusy;
  renderPuzzleStreak(PZ.streak, PZ.registered);
  puzzleBoard.clearSel();
  puzzleBoard.render();
}

function renderPuzzleStreak(streak, registered) {
  $('puzzleSignup').hidden = registered;
  $('puzzleKeep').hidden = registered || !pzDone || !pzMoves.length;
  $('puzzleStreak').textContent = registered && streak
    ? 'Série en cours : ' + streak.current + ' jour' + (streak.current > 1 ? 's' : '') + ' · meilleure série : ' + streak.best
    : '';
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
      pzStatus = 'Ce n’est pas ça : le mat n’est pas forcé. Réessaie !';
      pzMoves = [];
      pzShown = PZ.board;
    } else {
      pzMoves = moves;
      pzShown = res.shown[0];
      pzStatus = '';
      renderPuzzle();
      if (res.status === 'continue') {
        await new Promise(resolve => setTimeout(resolve, 650));
        if (!PZ || PZ.day !== day) return;
        pzShown = res.shown[1];
        pzStatus = 'Bien vu. Trouve le mat !';
      } else {
        pzDone = true;
        PZ.solved = true;
        PZ.registered = res.registered;
        PZ.streak = res.streak;
        pzStatus = 'Mat ! Problème résolu.';
      }
    }
  } catch (e) {
    pzStatus = e.message;
    if (e.status === 409) loadPuzzle();
  } finally {
    pzBusy = false;
    renderPuzzle();
  }
}

$('puzzleRetry').addEventListener('click', () => {
  if (!PZ || pzDone) return;
  pzMoves = [];
  pzShown = PZ.board;
  pzStatus = '';
  renderPuzzle();
});

/* Résolu sans compte : les coups repartent au serveur une fois le compte ouvert, et c'est lui qui juge. */
$('puzzleKeep').addEventListener('click', () => {
  const solved = { day: PZ.day, moves: pzMoves };
  requireAccount({ kind: 'puzzle', run: () => keepPuzzle(solved) });
});
async function keepPuzzle(solved) {
  try { await api('puzzles', 'attempt', solved); } catch (e) { notifyClub(e.message); }
  if (currentView === 'probleme') loadPuzzle();
}

$('puzzleSolution').addEventListener('click', async () => {
  if (!PZ) return;
  try {
    const { line } = await api('puzzles', 'solution', { day: PZ.day });
    pzStatus = 'Solution : ' + line.map(sanFr).join(' ');
  } catch (e) {
    pzStatus = e.message;
  }
  renderPuzzle();
});
