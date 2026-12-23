'use strict';
/* ============================================================
   CONTRE L'ORDINATEUR (#/jouer/ordinateur) ET À DEUX SUR UN ÉCRAN (#/jouer/a-deux) — parties tenues par
   le serveur. Une page par sorte de partie ; chacune reprend la dernière partie de sa sorte.
============================================================ */
const START_FEN = 'rnbqkbnr/pppppppp/8/8/8/8/PPPPPPPP/RNBQKBNR w KQkq - 0 1';
let LG = null;              // partie reçue du serveur
/* Position de départ affichée tant qu'aucune partie n'existe. */
const LOCAL_EMPTY = { fen: START_FEN, moves: [], legalMoves: [], captured: { w: [], b: [] }, clock: null, status: 'open', inCheck: false, lastMove: null };
let lgReceivedAt = 0;       // Date.now() à la réception de LG (décompte de la pendule)
let localFlipped = false;
let localBusy = false;      // requête en cours : l'échiquier attend la réponse
let flagAsked = false;      // une seule relecture quand la pendule affiche 0
let localKind = 'ai';       // sorte de partie de la page : 'ai' (ordinateur) ou 'local' (à deux)
let lastAiLevel = 'ai-2';   // dernier niveau de l'ordinateur choisi, repris en revenant contre lui
let localLoading = null;    // sorte de partie en cours de reprise : une seule demande à la fois
let localCreating = 0;      // créations de partie en cours
const LOCAL_PAGES = {
  ai: { path: '/jouer/ordinateur', title: 'Contre l’ordinateur' },
  local: { path: '/jouer/a-deux', title: 'À deux, sur cet écran' }
};

const localBoard = ServerBoard($('localBoard'), {
  getGame: () => LG || LOCAL_EMPTY,
  flipped: () => localFlipped,
  canMove: () => !!LG && !localBusy && LG.yourColor !== null,
  onMove: uci => localRequest('move', { uci, ply: LG.moves.length })
});

function localSettings() {
  const mode = $('localMode').value;
  const tcv = $('localTc').value;
  return {
    mode: mode === 'human' ? 'local' : 'ai',
    level: mode === 'human' ? null : mode,
    color: mode === 'human' ? null : $('localColor').value,
    variant: mode === 'human' ? 'standard' : $('localVariant').value,
    tc: tcv === 'inf' ? null : { base: +tcv.split('|')[0], inc: +tcv.split('|')[1] }
  };
}

function adopt(game) {
  const before = LG && LG.id === game.id ? LG : null;
  // Une nouvelle partie contre l'ordinateur avec les noirs s'affiche du côté du joueur ; ⇅ Retourner reste possible.
  if (!before) localFlipped = game.mode === 'ai' && game.yourColor === 'b';
  LG = game;
  lgReceivedAt = Date.now();
  flagAsked = false;
  localBoard.clearSel();
  renderLocal();
  playSounds(gameSoundCues(before, game));
  if (before && before.status === 'playing' && game.status === 'finished') showServerEnd(game, undefined, { onNew: localNew });
}

/* Action sur la partie courante ; une partie qui a avancé ailleurs est relue. */
async function localRequest(action, payload = {}) {
  if (!LG || localBusy) return;
  localBusy = true;
  renderLocal();
  try {
    adopt((await api('games', action, Object.assign({ id: LG.id }, payload))).game);
  } catch (e) {
    if (e.status === 409) { try { adopt((await api('games', 'get', { id: LG.id })).game); } catch (_) { /* reste affichée */ } }
    if (e.status !== 409 || !/avancé/.test(e.message)) notifyClub(e.message);
  } finally {
    localBusy = false;
    renderLocal();
  }
}

/* Noms des camps pour la pendule : l'ordinateur tient le camp opposé à celui du joueur. */
function localSideNames(game) {
  if (game.mode !== 'ai') return { w: 'Blancs', b: 'Noirs' };
  return game.yourColor === 'b' ? { w: 'Ordinateur', b: 'Noirs' } : { w: 'Blancs', b: 'Ordinateur' };
}

function renderLocal() {
  const beforePlay = !LG || LG.moves.length === 0;
  if ($('view-local').classList.contains('before-play') !== beforePlay) {
    $('localOptions').open = beforePlay;
  }
  $('view-local').classList.toggle('before-play', beforePlay);
  $('view-local').classList.toggle('preparing', !LG && Boolean(localLoading || localCreating));
  if (!LG) {
    localBoard.render();
    renderServerSide($('view-local'), LOCAL_EMPTY);
    renderServerMoves($('localMoves'), LOCAL_EMPTY);
    $('localClocks').innerHTML = '';
    $('localStatus').textContent = localLoading || localCreating ? 'Préparation de la partie…'
      : 'Choisis tes réglages, puis « Nouvelle partie ». Aucun compte à créer.';
    $('btnLocalUndo').disabled = true;
    $('btnLocalResign').hidden = true;
    $('btnLocalAgain').hidden = true;
    $('btnLocalAnalyse').hidden = true;
    return;
  }
  localBoard.render();
  renderServerSide($('view-local'), LG);
  renderServerMoves($('localMoves'), LG);
  renderServerClocks($('localClocks'), LG, localSideNames(LG), lgReceivedAt);
  const st = $('localStatus');
  if (LG.status === 'finished') {
    const t = endText(LG);
    st.innerHTML = '<strong>' + esc(t.title) + '.</strong> ' + esc(t.detail);
  } else {
    const turn = parseFen(LG.fen).turn;
    const colDot = turn === 'w' ? '#faf6ec' : '#1c1611';
    const name = turn === 'w' ? 'Trait aux Blancs' : 'Trait aux Noirs';
    const chk = LG.inCheck ? ' — <strong style="color:var(--check)">Échec !</strong>' : '';
    const think = localBusy && LG.mode === 'ai' ? ' <em class="small">(l’ordinateur réfléchit…)</em>' : '';
    st.innerHTML = '<span class="turn-dot" style="background:' + colDot + '"></span>' + name + chk + think;
  }
  $('btnLocalUndo').disabled = localBusy || LG.moves.length === 0;
  // Abandon : contre l'ordinateur seulement (à deux sur un écran, personne n'abandonne).
  $('btnLocalResign').hidden = LG.mode !== 'ai';
  $('btnLocalResign').disabled = localBusy || LG.status !== 'playing';
  // Partie terminée : le panneau des options est replié depuis le premier coup ; on relance d'ici.
  $('btnLocalAgain').hidden = LG.status !== 'finished';
  // L'analyse se lit sur la page de la partie (relecture coup par coup) : seulement contre l'ordinateur, où la partie est enregistrée.
  $('btnLocalAnalyse').hidden = !(LG.status === 'finished' && LG.mode === 'ai' && LG.moves.length > 0);
}

async function localNew() {
  /* Visiteur : devenir invité réaffiche la page (finishLogin), et enterLocal crée la partie avec ces réglages. */
  if (!currentUser) { await ensurePlayer(); return; }
  if (!requirePseudo()) return;
  const s = localSettings();
  LG = null;
  localCreating++;
  $('endOverlay').classList.remove('show');
  renderLocal();
  let game = null;
  try {
    game = (await api('games', 'create', { mode: s.mode, level: s.level, color: s.color, variant: s.variant, tc: s.tc })).game;
  } catch (e) {
    notifyClub(e.message);
  } finally {
    localCreating--;
  }
  if (game && game.mode === localKind) adopt(game);   // sinon la page a changé de sorte : la partie attend sur la sienne
  else if (!LG) renderLocal();
}

/* Page d'une sorte de partie : 'ai' (#/jouer/ordinateur) ou 'local' (#/jouer/a-deux). */
function showLocal(kind) {
  setLocalKind(kind);
  showView('local', LOCAL_PAGES[kind].title);
  enterLocal();
}

function setLocalKind(kind) {
  localKind = kind;
  $('localTitle').textContent = LOCAL_PAGES[kind].title;
}

/* Sélecteur d'adversaire réglé par programme (qui ne déclenche pas « change »). */
function setLocalMode(value) {
  if (value !== 'human') lastAiLevel = value;
  $('localMode').value = value;
  syncChoiceTiles($('localMode'));
  $('localColorChoice').hidden = value === 'human';
  $('localVariantChoice').hidden = value === 'human';   // deux joueurs sur un écran : pas de couleur à choisir
}

/* Reprend la dernière partie de la sorte de la page, sinon en crée une. Le sélecteur d'adversaire suit :
   « Deux joueurs », ou le dernier niveau de l'ordinateur choisi. */
async function enterLocal() {
  const kind = localKind;
  if (LG && LG.mode === kind) { renderLocal(); return; }
  LG = null;
  setLocalMode(kind === 'local' ? 'human' : lastAiLevel);
  if (!currentUser || localLoading === kind) { renderLocal(); return; }
  localLoading = kind;
  renderLocal();
  try {
    const mine = (await api('games', 'mine')).games.filter(g => g.mode === kind);
    if (localKind !== kind) return;
    if (!mine.length) { await localNew(); return; }
    const game = (await api('games', 'get', { id: mine[0].id })).game;
    if (localKind !== kind) return;
    if (game.mode === 'ai') {
      setLocalMode(game.level);
      $('localColor').value = game.yourColor === 'b' ? 'b' : 'w';
      syncChoiceTiles($('localColor'));
      $('localVariant').value = game.variant === 'chess960' ? 'chess960' : 'standard';
      syncChoiceTiles($('localVariant'));
    }
    /* Une cadence retirée de la liste (une ancienne partie à 5 min) laisse le choix tel quel : la partie
       reprise garde sa pendule, et la prochaine nouvelle partie prendra la cadence affichée. */
    const tcValue = game.tc ? game.tc.base + '|' + game.tc.inc : 'inf';
    if (Array.from($('localTc').options).some(o => o.value === tcValue)) {
      $('localTc').value = tcValue;
      syncChoiceTiles($('localTc'));
    }
    adopt(game);
  } catch (e) {
    /* rien de plus : l'échiquier vide reste affiché */
  } finally {
    if (localLoading === kind) localLoading = null;
    if (!LG) renderLocal();
  }
}

/* « Jouer maintenant » (accueil) : une partie contre l'ordinateur en un clic, avec un compte d'invité si le
   visiteur n'en a pas. Débutant, Blancs, sans pendule, échecs classiques. Une partie contre l'ordinateur déjà
   en cours est reprise (enterLocal) plutôt que cachée derrière une nouvelle. */
async function playNow() {
  const button = $('btnPlayNow');
  button.disabled = true;
  try {
    if (!await ensurePlayer()) return;
    if (LG && LG.status !== 'playing') LG = null;
    lastAiLevel = 'ai-2';
    for (const [id, value] of [['localColor', 'w'], ['localVariant', 'standard'], ['localTc', 'inf']]) {
      $(id).value = value;
      syncChoiceTiles($(id));
    }
    go(LOCAL_PAGES.ai.path);
  } finally {
    button.disabled = false;
  }
}

$('btnPlayNow').addEventListener('click', playNow);
$('btnLocalNew').addEventListener('click', localNew);
$('btnLocalAgain').addEventListener('click', localNew);
$('btnLocalAnalyse').addEventListener('click', () => { if (LG) go('/partie/' + encodeURIComponent(LG.id)); });
/* Changer d'adversaire ou de cadence lance une nouvelle partie (connecté), même si la précédente est encore
   en préparation. Changer d'adversaire peut changer la sorte de partie : la page suit
   (#/jouer/a-deux ↔ #/jouer/ordinateur), sans nouvelle entrée d'historique. */
$('localMode').addEventListener('change', () => {
  const value = $('localMode').value;
  if (value !== 'human') lastAiLevel = value;
  const kind = value === 'human' ? 'local' : 'ai';
  $('localColorChoice').hidden = kind === 'local';
  $('localVariantChoice').hidden = kind === 'local';
  if (kind !== localKind) {
    setLocalKind(kind);
    setRoute(LOCAL_PAGES[kind].path);
    setTitle(LOCAL_PAGES[kind].title);
  }
  if (currentUser) localNew();
});
$('localTc').addEventListener('change', () => { if (currentUser) localNew(); });
$('localColor').addEventListener('change', () => { if (currentUser) localNew(); });
$('localVariant').addEventListener('change', () => { if (currentUser) localNew(); });
$('btnLocalFlip').addEventListener('click', () => { localFlipped = !localFlipped; renderLocal(); });
$('btnLocalUndo').addEventListener('click', () => {
  $('endOverlay').classList.remove('show');
  localRequest('undo');
});
$('btnLocalResign').addEventListener('click', async () => {
  if (!LG || LG.mode !== 'ai' || LG.status !== 'playing') return;
  const id = LG.id;
  if (!await askConfirm('Abandonner ?', 'La partie sera perdue contre l’ordinateur.')) return;
  if (LG && LG.id === id) localRequest('resign');   // sinon la partie a changé pendant la question
});
$('btnLocalPgn').addEventListener('click', async () => {
  if (!LG || !LG.moves.length) return;
  try { await downloadPgn(LG.id); } catch (e) { notifyClub(e.message); }
});

/* Pendule : affichage au dixième, signal sonore sous 10 s (pas pour l'ordinateur) ; à zéro, une relecture
   fait constater la chute par le serveur. */
setInterval(async () => {
  if (currentView !== 'local' || !LG || LG.status !== 'playing' || !LG.clock || !LG.clock.running) return;
  renderServerClocks($('localClocks'), LG, localSideNames(LG), lgReceivedAt);
  const running = LG.clock.running;
  const left = remainingMs(LG.clock, running, lgReceivedAt, Date.now());
  // Chrono ascendant (sans cadence) : ni signal de pendule basse, ni chute de drapeau à constater.
  if (LG.clock.countUp) return;
  if (LG.yourColor === 'both' || LG.yourColor === running) warnLowTime(LG.id, running, left);
  if (!flagAsked && left <= 0) {
    flagAsked = true;
    try { adopt((await api('games', 'get', { id: LG.id })).game); } catch (e) { /* prochain tic */ }
  }
}, 100);

renderLocal();
