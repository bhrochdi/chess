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
let localBusy = false;      // action en cours ('move', 'undo'…), ou false : l'échiquier attend la réponse
let flagAsked = false;      // une seule relecture quand la pendule affiche 0
let localKind = 'ai';       // sorte de partie de la page : 'ai' (ordinateur) ou 'local' (à deux)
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

/* Réglages choisis : ceux de la prochaine partie. */
function localSettings() {
  const ai = localKind === 'ai';
  const tcv = $('localTc').value;
  return {
    mode: localKind,
    level: ai ? $('localLevel').value : null,
    color: ai ? $('localColor').value : null,
    variant: ai ? $('localVariant').value : 'standard',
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
  localBusy = action;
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
  const computer = 'Ordinateur · niveau ' + (AI_LEVEL_NAMES[game.level] || '?');
  return game.yourColor === 'b' ? { w: computer, b: 'Toi · Noirs' } : { w: 'Toi · Blancs', b: computer };
}

function renderLocal() {
  const preparing = !LG && Boolean(localLoading || localCreating);
  const finished = !!LG && LG.status === 'finished';
  $('view-local').classList.toggle('preparing', preparing);
  localBoard.render();
  renderServerSide($('view-local'), LG || LOCAL_EMPTY);
  renderServerMoves($('localMoves'), LG || LOCAL_EMPTY);
  if (LG) renderServerClocks($('localClocks'), LG, localSideNames(LG), lgReceivedAt, localFlipped);
  else $('localClocks').innerHTML = '';
  setLocalStatus(localStatusHtml(preparing));
  // Pendant la partie, la ligne dit la partie en cours ; sinon, la prochaine.
  $('localSummary').textContent = settingsText(LG && !finished ? { level: LG.level, color: LG.yourColor, variant: LG.variant, tc: LG.tc } : localSettings());
  $('localGuestNote').hidden = !(LG && LG.mode === 'ai' && LG.moves.length < 2 && currentUser && !isRegistered());
  // Rien à jouer : un seul bouton principal, commencer ou relancer.
  $('btnLocalAgain').hidden = preparing || (!!LG && !finished);
  $('btnLocalAgain').textContent = LG ? 'Nouvelle partie' : 'Commencer la partie';
  $('btnLocalUndo').hidden = !LG || LG.moves.length === 0;
  $('btnLocalUndo').disabled = Boolean(localBusy);
  $('localUndoLabel').textContent = LG && LG.mode === 'local' ? 'Annuler le coup' : 'Annuler mon coup';
  // Abandon : contre l'ordinateur seulement (à deux sur un écran, personne n'abandonne).
  $('btnLocalResign').hidden = !LG || LG.mode !== 'ai' || finished || LG.moves.length === 0;
  $('btnLocalResign').disabled = Boolean(localBusy);
  // L'analyse se lit sur la page de la partie (relecture coup par coup) : seulement contre l'ordinateur, où la partie est enregistrée.
  $('btnLocalAnalyse').hidden = !(finished && LG.mode === 'ai' && LG.moves.length > 0);
}

/* Le statut est annoncé aux lecteurs d'écran : il n'est réécrit que s'il change. */
let localStatusShown = null;
function setLocalStatus(html) {
  if (html === localStatusShown) return;
  localStatusShown = html;
  $('localStatus').innerHTML = html;
}

function localStatusHtml(preparing) {
  if (!LG) return preparing ? 'Préparation de la partie…' : currentUser ? 'Prêt à jouer ?' : 'Prêt à jouer ? Aucun compte à créer.';
  if (LG.status === 'finished') {
    const t = endText(LG);
    return '<strong>' + esc(t.title) + '.</strong> ' + esc(t.detail);
  }
  const check = LG.inCheck ? ' <strong class="in-check-text">Échec !</strong>' : '';
  const thinking = localBusy === 'move';
  if (LG.mode === 'ai') return '<strong>' + esc(aiStatusText(LG, thinking)) + '</strong>' + (thinking ? '' : check);
  return '<strong>' + (LG.turn === 'w' ? 'Trait aux Blancs.' : 'Trait aux Noirs.') + '</strong>' + check;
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
  localKind = kind;
  $('localTitle').textContent = LOCAL_PAGES[kind].title;
  for (const id of ['localLevelChoice', 'localColorChoice', 'localVariantChoice']) $(id).hidden = kind === 'local';
  closeLocalSettings();
  showView('local', LOCAL_PAGES[kind].title);
  enterLocal();
}

/* Pose un réglage par programme (sans déclencher « change »). Une valeur retirée de la liste (une ancienne partie
   à 5 min) laisse le choix tel quel : la partie reprise garde sa pendule, la prochaine prendra la cadence affichée. */
function setLocalChoice(id, value) {
  const select = $(id);
  if (!Array.from(select.options).some(o => o.value === value)) return;
  select.value = value;
  syncChoiceTiles(select);
}

/* Reprend la dernière partie de la sorte de la page, sinon en crée une ; les réglages suivent la partie reprise. */
async function enterLocal() {
  const kind = localKind;
  if (LG && LG.mode === kind) { renderLocal(); return; }
  LG = null;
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
      setLocalChoice('localLevel', game.level);
      setLocalChoice('localColor', game.yourColor);
      setLocalChoice('localVariant', game.variant);
    }
    setLocalChoice('localTc', game.tc ? game.tc.base + '|' + game.tc.inc : 'inf');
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
    for (const [id, value] of [['localLevel', 'ai-2'], ['localColor', 'w'], ['localVariant', 'standard'], ['localTc', 'inf']]) {
      setLocalChoice(id, value);
    }
    go(LOCAL_PAGES.ai.path);
  } finally {
    button.disabled = false;
  }
}

/* -------- Réglages : repliés, ils valent pour la prochaine partie --------
   Un <dialog> : ouvert dans le panneau sur grand écran (l'échiquier reste jouable), en feuille modale sur
   téléphone, où le navigateur garde le focus dedans et Échap la ferme. */
const settingsBox = $('localSettings');

function openLocalSettings() {
  const playing = !!LG && LG.status === 'playing';
  $('localSettingsNote').textContent = playing
    ? 'Ils valent pour la prochaine partie. Celle-ci continue tant que tu ne relances pas.'
    : 'Choisis, puis lance la partie.';
  $('btnLocalKeep').hidden = !playing;
  $('btnLocalFlip').disabled = !LG;
  $('btnLocalPgn').disabled = !LG || !LG.moves.length;
  if (matchMedia('(max-width: 820px)').matches) settingsBox.showModal();
  else settingsBox.show();
}

function closeLocalSettings() {
  if (settingsBox.open) settingsBox.close();
}

$('btnLocalSettings').addEventListener('click', openLocalSettings);
$('localSettingsClose').addEventListener('click', closeLocalSettings);
$('btnLocalKeep').addEventListener('click', closeLocalSettings);
settingsBox.addEventListener('close', renderLocal);
settingsBox.addEventListener('keydown', e => { if (e.key === 'Escape') { e.preventDefault(); closeLocalSettings(); } });
/* Toucher le voile ferme la feuille : il appartient au <dialog>, mais hors de son cadre. */
settingsBox.addEventListener('click', e => {
  if (e.target !== settingsBox) return;
  const r = settingsBox.getBoundingClientRect();
  if (e.clientY < r.top || e.clientY > r.bottom || e.clientX < r.left || e.clientX > r.right) closeLocalSettings();
});
/* Retour du navigateur : une feuille modale restée ouverte sous une autre page bloquerait celle-ci. */
window.addEventListener('popstate', closeLocalSettings);

$('btnPlayNow').addEventListener('click', playNow);
$('btnLocalNew').addEventListener('click', () => { closeLocalSettings(); localNew(); });
$('btnLocalAgain').addEventListener('click', localNew);
$('btnLocalAnalyse').addEventListener('click', () => { if (LG) go('/partie/' + encodeURIComponent(LG.id)); });
$('btnLocalFlip').addEventListener('click', () => { localFlipped = !localFlipped; closeLocalSettings(); renderLocal(); });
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
  renderServerClocks($('localClocks'), LG, localSideNames(LG), lgReceivedAt, localFlipped);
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

localBoard.render();   // position de départ, avant que la session soit connue
