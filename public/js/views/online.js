'use strict';
/* ============================================================
   PARTIE EN LIGNE — vue, synchro, commentaires (api/games.php, api/game-comments.php)
============================================================ */
let OR = null;              // partie reçue du serveur
let orReceivedAt = 0;
let onlineId = null;
let onlinePoll = null;
let onlineBusy = false;
let orFlagAsked = false;
let orViewer = null;        // compte pour lequel OR a été reçu (yourColor et les coups légaux en dépendent)
let lastChatId = null;      // dernier commentaire affiché : null avant la première réponse, 0 pour un fil vide

const viewerId = () => (currentUser ? currentUser.id : null);

const isMyTurn = () => !!OR && OR.status === 'playing' && OR.legalMoves.length > 0;
const playerNames = () => ({ w: OR.white ? OR.white.pseudo : '— attente —', b: OR.black ? OR.black.pseudo : '— attente —' });

/* Relecture d'une partie terminée : positions reçues du serveur (api games/replay) et demi-coup affiché. */
let replayFrames = null;    // { id, frames } de la partie affichée, null tant qu'elles ne sont pas chargées
let replayPly = 0;
let replayLoading = null;   // identifiant de la partie dont les positions sont en cours de chargement

const replaying = () => !!OR && OR.status === 'finished' && !!replayFrames && replayFrames.id === OR.id;
const shownGame = () => (replaying() ? replayGame(OR, replayFrames.frames, replayPly) : OR);

const onlineBoard = ServerBoard($('onlineBoard'), {
  getGame: shownGame,
  flipped: () => !!OR && OR.yourColor === 'b',
  canMove: () => !onlineBusy && isMyTurn(),
  onMove: uci => onlineRequest('move', { uci, ply: OR.moves.length })
});

/* Garde l'état le plus récent : une réponse en retard ne fait pas reculer l'échiquier. */
function adoptOnline(game, force) {
  if (!force && OR && OR.id === game.id && !newer(game, OR) && game.drawOffer === OR.drawOffer && orViewer === viewerId()) return;
  const before = OR && OR.id === game.id ? OR : null;
  OR = game;
  orViewer = viewerId();
  orReceivedAt = Date.now();
  orFlagAsked = false;
  onlineBoard.clearSel();
  renderOnline();
  playSounds(gameSoundCues(before, game));
  if (before && before.status !== 'finished' && game.status === 'finished') showServerEnd(game);
}

async function onlineRequest(action, payload = {}) {
  if (!OR || onlineBusy) return;
  onlineBusy = true;
  try {
    adoptOnline((await api('games', action, Object.assign({ id: OR.id }, payload))).game, true);
  } catch (e) {
    if (e.status === 409) { try { adoptOnline((await api('games', 'get', { id: OR.id })).game, true); } catch (_) { /* reste affichée */ } }
    if (e.status !== 409 || !/avancé/.test(e.message)) alert(e.message);
  } finally {
    onlineBusy = false;
    renderOnline();
  }
}

/* #/partie/<id> : la partie, jouée, regardée ou revue. #/partie seule ramène à la partie ouverte, ou aux
   parties en cours. */
defineRoute('partie', ([id]) => {
  if (!id) { go(onlineId ? '/partie/' + encodeURIComponent(onlineId) : '/regarder', true); return; }
  showView('online');
  openOnlineGame(id);
});

/* Mène à la page d'une partie en ligne. */
function enterOnlineGame(id) {
  go('/partie/' + encodeURIComponent(id));
}

/* Affiche la partie id et la relit toutes les 2,5 s ; déjà ouverte, elle est redessinée (onglet, titre) et
   relue. */
function openOnlineGame(id) {
  if (id === onlineId) { renderOnline(); syncOnline(); return; }
  onlineId = id;
  OR = null;
  replayFrames = null;
  lastChatId = null;
  $('gameChatLog').innerHTML = '';
  $('onlineEmpty').style.display = 'none';
  $('onlineGameUI').style.display = '';
  syncOnline();
  if (onlinePoll) clearInterval(onlinePoll);
  onlinePoll = setInterval(() => { if (!document.hidden) syncOnline(); }, 2500);
}

/* Ferme la partie affichée et arrête sa relecture. missing : le serveur ne la connaît pas (supprimée, défi
   retiré, adresse fausse), la vue l'annonce. */
function closeOnlineGame(missing) {
  if (onlinePoll) clearInterval(onlinePoll);
  onlinePoll = null; OR = null; onlineId = null;
  $('onlineGameUI').style.display = 'none';
  $('onlineEmpty').style.display = missing ? '' : 'none';
  if (missing && currentView === 'online') { setNavSection(null); setTitle('Partie introuvable'); }
}

/* « ← Retour » : la page d'où l'on vient ; la partie continue sur le serveur, la pendule aussi. */
function leaveOnlineGame() {
  closeOnlineGame(false);
  goBack(DEFAULT_PATH);
}

/* Retire un défi que personne n'a rejoint ; s'il vient d'être rejoint, le serveur refuse et la partie s'affiche. */
async function cancelChallenge(id) {
  if (!await askConfirm('Annuler le défi ?', 'Il disparaîtra de la liste des parties ouvertes.')) return false;
  try {
    await api('games', 'cancel', { id });
    return true;
  } catch (e) {
    alert(e.message);
    return false;
  }
}

$('btnCancelChallenge').addEventListener('click', async () => {
  if (!OR || OR.status !== 'open') return;
  if (await cancelChallenge(OR.id)) leaveOnlineGame();
  else syncOnline();
});

$('btnOnlineLeave').addEventListener('click', () => {
  leaveOnlineGame();
});

/* Relecture périodique : la version affichée est renvoyée au serveur, qui répond « unchanged » si rien
   n'a bougé. Elle ne vaut que pour la même partie et le même compte. */
async function syncOnline() {
  if (!onlineId) return;
  const gameId = onlineId;
  const known = OR && OR.id === gameId && orViewer === viewerId() ? OR.version : null;
  try {
    const res = await api('games', 'get', known ? { id: gameId, known } : { id: gameId });
    if (gameId !== onlineId) return;      // une autre partie a été ouverte entre-temps
    if (!res.unchanged) adoptOnline(res.game);
  } catch (e) {
    if (e.status === 404 && gameId === onlineId) { closeOnlineGame(true); return; }
    /* sinon : prochain passage */
  }
  await syncGameChat();
}

function renderOnline() {
  if (!OR) return;
  if (OR.status === 'finished' && !replaying()) loadReplay(OR.id);
  const shown = shownGame();
  onlineBoard.render();
  renderServerSide($('view-online'), shown);
  renderServerMoves($('onlineMoves'), shown, replaying() ? n => goReplay(n) : null);
  renderServerClocks($('onlineClocks'), shown, playerNames(), orReceivedAt);
  renderReplayBar();
  const names = playerNames();
  $('onlineTitle').textContent = names.w + ' vs ' + names.b + ' — ' + tcText(OR.tc);
  const st = $('onlineStatus');
  const isPlayer = OR.yourColor === 'w' || OR.yourColor === 'b';
  /* Une partie qu'on joue est rangée sous Jouer ; regardée ou terminée, sous Regarder. */
  if (currentView === 'online') {
    setNavSection(isPlayer && OR.status !== 'finished' ? 'jouer' : 'regarder');
    setTitle(OR.status === 'open' ? 'Défi en attente' : names.w + ' contre ' + names.b);
  }
  if (OR.status === 'open') {
    st.innerHTML = 'En attente d’un adversaire… <span class="small">Partage le défi via le salon !</span>';
  } else if (OR.status === 'finished') {
    const t = endText(OR);
    st.innerHTML = '<strong>' + esc(t.title) + '.</strong> ' + esc(t.detail) + ' (' + esc(OR.result || '') + ')';
  } else {
    const turn = parseFen(OR.fen).turn;
    const colDot = turn === 'w' ? '#faf6ec' : '#1c1611';
    const chk = OR.inCheck ? ' — <strong style="color:var(--check)">Échec !</strong>' : '';
    st.innerHTML = '<span class="turn-dot" style="background:' + colDot + '"></span>Au trait : <strong>' + esc(names[turn]) + '</strong>' +
      (OR.yourColor === turn ? ' (à toi !)' : '') + chk + (isPlayer ? '' : ' <span class="small">· mode spectateur</span>');
    if (OR.drawOffer && isPlayer && OR.drawOffer !== OR.yourColor) {
      st.innerHTML += '<div style="margin-top:8px"><span class="small">' + esc(names[OR.drawOffer]) +
        ' propose la nulle :</span> <button id="acceptDraw" class="primary" style="padding:4px 10px; font-size:13px">Accepter ½-½</button></div>';
      $('acceptDraw').addEventListener('click', () => onlineRequest('acceptDraw'));
    } else if (OR.drawOffer && OR.drawOffer === OR.yourColor) {
      st.innerHTML += '<div class="small" style="margin-top:6px">Proposition de nulle envoyée…</div>';
    }
  }
  /* Défi en attente : son auteur peut le retirer ; abandon et nulle n'ont pas de sens avant le premier joueur adverse. */
  const waiting = OR.status === 'open' && isPlayer;
  $('btnCancelChallenge').hidden = !waiting;
  $('btnResign').hidden = waiting;
  $('btnDraw').hidden = waiting;
  $('btnResign').disabled = !isPlayer || OR.status !== 'playing';
  $('btnDraw').disabled = !isPlayer || OR.status !== 'playing' || OR.drawOffer === OR.yourColor;
}

/* -------- Relecture coup par coup -------- */
async function loadReplay(id) {
  if (replayLoading === id) return;
  replayLoading = id;
  try {
    const { replay } = await api('games', 'replay', { id });
    if (!OR || OR.id !== id) return;
    replayFrames = replay;
    replayPly = replay.frames.length - 1;   // on arrive sur la position finale
    renderOnline();
  } catch (e) { /* la feuille de partie reste lisible ; nouvel essai au prochain affichage */ }
  finally { if (replayLoading === id) replayLoading = null; }
}

function goReplay(ply) {
  if (!replaying()) return;
  const before = replayPly;
  replayPly = Math.max(0, Math.min(ply, replayFrames.frames.length - 1));
  onlineBoard.clearSel();
  renderOnline();
  if (replayPly !== before) playSound(replayPly ? moveSoundOf(OR.moves[replayPly - 1]) : 'move');
}

function renderReplayBar() {
  const on = replaying();
  $('replayBar').hidden = !on;
  if (!on) return;
  const last = replayFrames.frames.length - 1;
  $('replayPos').textContent = replayPly === 0 ? 'Position de départ' : 'Coup ' + Math.ceil(replayPly / 2) + (replayPly % 2 ? ' (Blancs)' : ' (Noirs)') + ' · ' + replayPly + '/' + last;
  $('replayFirst').disabled = $('replayPrev').disabled = replayPly === 0;
  $('replayNext').disabled = $('replayLast').disabled = replayPly === last;
}

$('replayFirst').addEventListener('click', () => goReplay(0));
$('replayPrev').addEventListener('click', () => goReplay(replayPly - 1));
$('replayNext').addEventListener('click', () => goReplay(replayPly + 1));
$('replayLast').addEventListener('click', () => replaying() && goReplay(replayFrames.frames.length - 1));
/* Flèches du clavier, hors saisie de texte. */
document.addEventListener('keydown', e => {
  if (currentView !== 'online' || !replaying() || e.altKey || e.ctrlKey || e.metaKey) return;
  if (/^(INPUT|TEXTAREA|SELECT)$/.test(document.activeElement && document.activeElement.tagName)) return;
  const step = { ArrowLeft: -1, ArrowRight: 1, Home: -Infinity, End: Infinity }[e.key];
  if (step === undefined) return;
  e.preventDefault();
  goReplay(step === -Infinity ? 0 : step === Infinity ? replayFrames.frames.length - 1 : replayPly + step);
});

/* Pendule : affichage, signal sonore sous 10 s pour le joueur ; à zéro, une relecture fait constater la chute
   par le serveur. */
setInterval(async () => {
  if (currentView !== 'online' || !OR || OR.status !== 'playing' || !OR.clock || !OR.clock.running) return;
  renderServerClocks($('onlineClocks'), OR, playerNames(), orReceivedAt);
  const left = remainingMs(OR.clock, OR.clock.running, orReceivedAt, Date.now());
  if (OR.yourColor === OR.clock.running) warnLowTime(OR.id, OR.clock.running, left);
  if (!orFlagAsked && left <= 0) {
    orFlagAsked = true;
    const id = OR.id;
    try {
      const { game } = await api('games', 'get', { id });
      if (id === onlineId) adoptOnline(game);
    } catch (e) { /* prochain tic */ }
  }
}, 300);

$('btnResign').addEventListener('click', async () => {
  if (!OR || OR.status !== 'playing') return;
  if (await askConfirm('Abandonner ?', 'La partie sera comptée perdue.')) onlineRequest('resign');
});
$('btnDraw').addEventListener('click', () => onlineRequest('offerDraw'));
$('btnOnlinePgn').addEventListener('click', async () => {
  if (!OR || !OR.moves.length) return;
  try { await downloadPgn(OR.id); } catch (e) { alert(e.message); }
});

/* -------- Commentaires en direct sur la partie -------- */
async function syncGameChat() {
  if (!onlineId) return;
  const gameId = onlineId;
  let res;
  try { res = await api('game-comments', 'list', lastChatId === null ? { gameId } : { gameId, known: lastChatId }); } catch (e) { return; }
  if (res.unchanged || gameId !== onlineId) return;
  const last = res.comments.length ? res.comments[res.comments.length - 1].id : 0;
  if (last === lastChatId) return;
  lastChatId = last;
  renderChatLog($('gameChatLog'), chatEntries(res.comments));
}
$('gameChatSend').addEventListener('click', sendGameChat);
$('gameChatInput').addEventListener('keydown', e => { if (e.key === 'Enter') sendGameChat(); });
async function sendGameChat() {
  if (!requirePseudo() || !onlineId) return;
  const v = $('gameChatInput').value.trim();
  if (!v) return;
  $('gameChatInput').value = '';
  /* Commentaire refusé : le texte revient dans le champ. */
  try { await api('game-comments', 'send', { gameId: onlineId, text: v }); } catch (e) { if (!$('gameChatInput').value) $('gameChatInput').value = v; alert(e.message); }
  await syncGameChat();
}
