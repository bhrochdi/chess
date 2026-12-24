'use strict';
/* ============================================================
   PARTIE EN LIGNE — vue, synchro, commentaires (api/games.php, api/game-comments.php)
============================================================ */
let OR = null;              // partie reçue du serveur
let orReceivedAt = 0;
let onlinePage = null;      // nouvelle identité à chaque ouverture ou changement de compte
let onlinePoll = null;
let onlineBusy = false;
let orFlagAsked = false;
let lastChatId = null;      // dernier commentaire affiché : null avant la première réponse, 0 pour un fil vide

const viewerId = () => (currentUser ? currentUser.id : null);

const stillOpen = page => !!page && page === onlinePage && page.viewer === viewerId();
const isMyTurn = () => !!OR && OR.status === 'playing' && OR.legalMoves.length > 0;
/* Contre l'ordinateur, le siège sans compte est l'ordinateur ; en ligne, c'est un siège encore libre. */
const playerNames = () => {
  const empty = OR.mode === 'ai' ? tx('Ordinateur') : tx('— attente —');
  return { w: OR.white ? OR.white.pseudo : empty, b: OR.black ? OR.black.pseudo : empty };
};

/* Relecture d'une partie terminée : positions reçues du serveur (api games/replay) et demi-coup affiché. */
let replayFrames = null;    // { id, frames } de la partie affichée, null tant qu'elles ne sont pas chargées
let replayPly = 0;
let replayLoading = null;   // identifiant de la partie dont les positions sont en cours de chargement

const replaying = () => !!OR && OR.status === 'finished' && !!replayFrames && replayFrames.id === OR.id;
/* La relecture porte aussi l'avis de l'ordinateur : signes de la feuille, signe et flèche de l'échiquier. */
const shownGame = () => {
  if (!replaying()) return OR;
  const analysis = analysisOf(OR.id);
  return Object.assign(replayGame(OR, replayFrames.frames, replayPly), { marks: analysisMarks(analysis), hint: boardHint(analysis, replayPly) });
};

const onlineIsFlipped = () => !!OR && OR.yourColor === 'b';
const onlineBoard = ServerBoard($('onlineBoard'), {
  getGame: shownGame,
  flipped: onlineIsFlipped,
  canMove: () => !onlineBusy && isMyTurn(),
  onMove: uci => onlineRequest('move', { uci, ply: OR.moves.length })
});

/* Garde l'état le plus récent : une réponse en retard ne fait pas reculer l'échiquier. */
function adoptOnline(page, game) {
  if (!stillOpen(page) || game.id !== page.id || !newer(game, OR)) return;
  const before = OR && OR.id === game.id ? OR : null;
  /* Une revanche en attente se suit sur la partie finie, celle que les deux joueurs ont sous les yeux. */
  if (game.status === 'open' && game.rematchOf && game.yourColor && currentView === 'online') {
    go('/partie/' + encodeURIComponent(game.rematchOf), true);
    return;
  }
  OR = game;
  $('onlineLoading').hidden = true;
  $('onlineGameUI').style.display = '';
  orReceivedAt = Date.now();
  orFlagAsked = false;
  onlineBoard.clearSel();
  renderOnline();
  playSounds(gameSoundCues(before, game));
  notifyTurn(before, game);
  if (before?.rematch?.mine && before.rematch.status === 'open' && game.rematch?.status === 'playing') {
    notifyRematch(game);
    if (currentView === 'online') { enterOnlineGame(game.rematch.id); return; }
  }
  if (before && before.status !== 'finished' && game.status === 'finished' && currentView === 'online') revealEnd($('onlinePanel'), $('btnRematch'));
}

async function onlineRequest(action, payload = {}) {
  const page = onlinePage;
  if (!stillOpen(page) || OR?.id !== page.id || onlineBusy || currentView !== 'online') return;
  onlineBusy = true;
  try {
    const res = await api('games', action, { ...payload, id: page.id });
    adoptOnline(page, res.game);
  } catch (e) {
    if (!stillOpen(page)) return;
    if (e.status === 409) {
      try { adoptOnline(page, (await api('games', 'get', { id: page.id })).game); } catch (_) { /* prochain passage */ }
    }
    if (stillOpen(page) && (e.status !== 409 || !/avancé/.test(e.source))) notifyClub(e.message);
  } finally {
    if (stillOpen(page)) {
      onlineBusy = false;
      renderOnline();
    }
  }
}

/* #/partie/<id> : la partie, jouée, regardée ou revue. #/partie seule ramène à la partie ouverte, ou aux
   parties en cours. */
defineRoute('partie', ([id]) => {
  if (!id) { go(onlinePage ? '/partie/' + encodeURIComponent(onlinePage.id) : '/regarder', true); return; }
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
  if (stillOpen(onlinePage) && onlinePage.id === id) { renderOnline(); syncOnline(); return; }
  onlinePage = { id, viewer: viewerId() };
  onlineBusy = false;
  replayLoading = null;
  OR = null;
  replayFrames = null;
  resetAnalysis();
  lastChatId = null;
  $('gameChatLog').innerHTML = '';
  $('onlineLoading').hidden = false;
  $('onlineEmpty').style.display = 'none';
  $('onlineGameUI').style.display = 'none';
  $('gameChatInput').value = '';
  syncOnline();
  if (onlinePoll) clearInterval(onlinePoll);
  onlinePoll = setInterval(() => { if (!document.hidden || turnAlertsOn()) syncOnline(); }, 2500);
}

/* Ferme la partie affichée et arrête sa relecture. missing : le serveur ne la connaît pas (supprimée, défi
   retiré, adresse fausse), la vue l'annonce. */
function closeOnlineGame(missing) {
  if (onlinePoll) clearInterval(onlinePoll);
  onlinePoll = null; OR = null; onlinePage = null; onlineBusy = false;
  $('onlineGameUI').style.display = 'none';
  $('onlineLoading').hidden = true;
  $('onlineEmpty').style.display = missing ? '' : 'none';
  if (missing && currentView === 'online') { setNavSection(null); setTitle(tx('Partie introuvable')); }
}

/* « ← Retour » : la page d'où l'on vient ; la partie continue sur le serveur, la pendule aussi. */
function leaveOnlineGame() {
  closeOnlineGame(false);
  goBack(DEFAULT_PATH);
}

/* Retire un défi que personne n'a rejoint ; s'il vient d'être rejoint, le serveur refuse et la partie s'affiche. */
async function cancelChallenge(id, page = null) {
  if (!await askConfirm(tx('Annuler le défi ?'), tx('Il disparaîtra de la liste des parties ouvertes.'))) return false;
  if (page && (!stillOpen(page) || currentView !== 'online')) return false;
  const watched = onlinePage?.id === id ? onlinePage : null;
  if (watched?.cancelling) return false;
  try {
    if (watched) {
      watched.cancelling = true;
      await watched.refresh;
      if (page && (!stillOpen(page) || currentView !== 'online')) return false;
    }
    await api('games', 'cancel', { id });
    if (!page && watched && stillOpen(watched)) closeOnlineGame(false);
    return true;
  } catch (e) {
    notifyClub(e.message);
    return false;
  } finally {
    if (watched) watched.cancelling = false;
  }
}

$('btnCancelChallenge').addEventListener('click', async () => {
  if (!OR || OR.status !== 'open') return;
  const page = onlinePage;
  const cancelled = await cancelChallenge(OR.id, page);
  if (!stillOpen(page) || currentView !== 'online') return;
  if (cancelled) leaveOnlineGame();
  else syncOnline();
});

$('btnOnlineLeave').addEventListener('click', () => {
  leaveOnlineGame();
});

/* Relecture périodique : la version affichée est renvoyée au serveur, qui répond « unchanged » si rien
   n'a bougé. Elle ne vaut que pour la même partie et le même compte. */
function syncOnline() {
  const page = onlinePage;
  if (!stillOpen(page) || page.cancelling) return;
  if (!page.refresh) page.refresh = readOnline(page).finally(() => { page.refresh = null; });
  return page.refresh;
}

async function readOnline(page) {
  const known = OR?.version;
  try {
    const res = await api('games', 'get', known ? { id: page.id, known } : { id: page.id });
    if (!res.unchanged) adoptOnline(page, res.game);
  } catch (e) {
    if (e.status === 404 && stillOpen(page)) { closeOnlineGame(true); return; }
  }
  if (stillOpen(page) && !page.cancelling) await syncGameChat();
}

/* Partager une partie commencée ou finie : le lien mène à la page publique /partie/<id>, qui porte l'aperçu. Dessiné
   une fois par partie : la relecture périodique ne le refait pas. */
function renderOnlineShare(waiting) {
  const box = $('onlineShare');
  box.hidden = waiting;
  if (waiting || box.dataset.key === OR.id) return;
  box.dataset.key = OR.id;
  box.innerHTML = '<h2>' + tx('Partager la partie') + '</h2><div id="onlineShareRow"></div>';
  renderShare($('onlineShareRow'), { url: sharePageUrl('partie', OR.id), text: tx('Une partie d’échecs sur Le Cercle'), label: tx('Partager la partie') });
}

/* Défi en attente, vu par son auteur : deux façons d'envoyer le lien, et quand la partie commence. */
function renderWaiting(waiting) {
  $('onlineGameUI').classList.toggle('waiting', waiting);
  $('onlineWait').hidden = !waiting;
  if (!waiting) return;
  const url = sharePageUrl('partie', OR.id);
  $('waitKicker').textContent = tx('Défi créé · {0}', tcText(OR.tc) + variantTag(OR));
  $('waitLink').value = url;
  $('waitWhatsapp').href = shareLinkUrls(url, tx('Je te défie aux échecs sur Le Cercle !')).whatsapp;
  /* Défi lancé depuis un profil : son joueur reçoit le lien en message privé, si l'auteur peut en écrire. */
  const rival = challengeRivals.get(OR.id), writes = !!rival && isRegistered() && !currentUser.emailPending;
  $('waitTitle').textContent = rival ? tx('Envoie le lien à {0}.', rival.name) : tx('Envoie le lien à ton ami.');
  $('waitMessage').hidden = !writes;
  $('waitWhatsapp').classList.toggle('primary', !writes);
  if (writes) {
    $('waitMessage').disabled = rival.sent;
    $('waitMessage').textContent = rival.sent ? tx('Envoyé à {0}', rival.name) : tx('L’envoyer à {0} en message privé', rival.name);
  }
  $('waitStart').textContent = OR.tc ? tx('La pendule part dès que ton ami rejoint la partie.') : tx('La partie commence dès que ton ami la rejoint.');
}
$('waitLink').addEventListener('focus', () => $('waitLink').select());
$('waitCopy').addEventListener('click', () => copyLink($('waitCopy'), $('waitLink').value));
$('waitMessage').addEventListener('click', async () => {
  const game = OR, link = $('waitLink').value, rival = challengeRivals.get(game.id);
  $('waitMessage').disabled = true;
  try {
    const { peer } = await api('direct-messages', 'open', { pseudo: rival.name });
    await api('direct-messages', 'send', { peerId: peer.id, text: tx('Je te défie aux échecs, {0} : {1}', tcText(game.tc), link) });
    rival.sent = true;
  } catch (e) { notifyClub(e.message); }
  if (OR && OR.status === 'open') renderWaiting(true);
});

function renderOnline() {
  if (!OR) return;
  if (OR.status === 'finished' && !replaying()) loadReplay(OR.id);
  const shown = shownGame();
  onlineBoard.render();
  renderServerSide($('view-online'), shown);
  renderServerMoves($('onlineMoves'), shown, replaying() ? n => goReplay(n) : null);
  renderServerClocks($('onlineClocks'), shown, playerNames(), orReceivedAt, onlineIsFlipped());
  renderReplayBar();
  renderAnalysis();
  $('gameChat').hidden = OR.mode !== 'online';
  const names = playerNames();
  $('onlineTitle').textContent = names.w + ' vs ' + names.b + ' — ' + tcText(OR.tc);
  let status;
  const isPlayer = OR.yourColor === 'w' || OR.yourColor === 'b';
  /* Une partie qu'on joue est rangée sous Jouer, comme toute partie contre l'ordinateur ; regardée ou terminée, sous Club. */
  if (currentView === 'online') {
    setNavSection(isPlayer && (OR.mode === 'ai' || OR.status !== 'finished') ? 'jouer' : 'club');
    setTitle(OR.status === 'open' ? tx('Défi en attente') : tx('{0} contre {1}', names.w, names.b));
  }
  if (OR.status === 'open') {
    status = isPlayer ? tx('En attente de ton ami…')
      : tx('{0} t’attend. La partie commence dès que tu relèves le défi.', '<strong>' + esc(challengerName()) + '</strong>');
  } else if (OR.status === 'finished') {
    status = endStatusHtml(OR);
  } else {
    const turn = parseFen(OR.fen).turn;
    const colDot = turn === 'w' ? '#faf6ec' : '#1c1611';
    const chk = OR.inCheck ? ' — <strong style="color:var(--lc-danger)">' + tx('Échec !') + '</strong>' : '';
    status = '<span class="turn-dot" style="background:' + colDot + '"></span>' + tx('Au trait : {0}', '<strong>' + esc(names[turn]) + '</strong>') +
      (OR.yourColor === turn ? ' ' + tx('(à toi !)') : '') + chk + (isPlayer ? '' : ' <span class="small">· ' + tx('mode spectateur') + '</span>');
    if (OR.drawOffer && isPlayer && OR.drawOffer !== OR.yourColor) {
      status += '<div style="margin-top:8px"><span class="small">' + tx('{0} propose la nulle :', esc(names[OR.drawOffer])) +
        '</span> <button id="acceptDraw" class="primary">' + tx('Accepter ½-½') + '</button></div>';
    } else if (OR.drawOffer && OR.drawOffer === OR.yourColor) {
      status += '<div class="small" style="margin-top:6px">' + tx('Proposition de nulle envoyée…') + '</div>';
    }
  }
  if (setStatusLine('onlineStatus', status)) $('acceptDraw')?.addEventListener('click', () => onlineRequest('acceptDraw'));
  /* Défi en attente : son auteur peut le retirer ; abandon et nulle n'ont pas de sens avant le premier joueur adverse. */
  const waiting = OR.status === 'open' && isPlayer;
  renderWaiting(waiting);
  renderOnlineShare(waiting);
  $('onlineJoin').hidden = OR.status !== 'open' || isPlayer;
  $('btnOnlineJoinAuth').hidden = !!currentUser;
  $('btnCancelChallenge').hidden = !waiting;
  $('btnResign').hidden = $('btnDraw').hidden = !isPlayer || OR.status !== 'playing';
  renderRematch(isPlayer);
  $('btnDraw').disabled = OR.drawOffer === OR.yourColor;
}

/* Défi ouvert par un lien : un visiteur le relève en un clic, en invité, ou se connecte d'abord. */
const challengerName = () => (OR.white || OR.black).pseudo;
$('btnOnlineJoin').addEventListener('click', async () => {
  if (!OR || OR.status !== 'open') return;
  const id = OR.id, peer = challengerName();
  if (await ensurePlayer()) joinGame(id, peer);
});
$('btnOnlineJoinAuth').addEventListener('click', () => {
  if (!OR || OR.status !== 'open') return;
  const id = OR.id, peer = challengerName();
  requirePseudo({ kind: 'join', name: peer, run: () => joinGame(id, peer) });
});

/* Revanche : trois états sur la même page. Son auteur attend ici l'accord de l'autre, sans quitter la partie finie. */
function renderRematch(isPlayer) {
  const show = isPlayer && OR.mode === 'online' && OR.status === 'finished';
  $('rematchBox').hidden = !show;
  $('btnAnalyse').classList.toggle('primary', !show);   // un seul bouton principal par écran
  if (!show) return;
  const words = rematchWords(OR);
  $('rematchNews').hidden = !words.news;
  setStatusLine('rematchNews', esc(words.news || ''));
  $('btnRematch').hidden = !words.button;
  $('btnRematch').textContent = words.button || '';
  $('rematchNote').textContent = words.note;
  $('btnRematchCancel').hidden = !words.cancel;
}

/* -------- Relecture coup par coup -------- */
async function loadReplay(id) {
  const page = onlinePage;
  if (replayLoading === page) return;
  replayLoading = page;
  try {
    const { replay } = await api('games', 'replay', { id });
    if (!stillOpen(page) || OR?.id !== id) return;
    replayFrames = replay;
    replayPly = replay.frames.length - 1;   // on arrive sur la position finale
    renderOnline();
  } catch (e) { /* la feuille de partie reste lisible ; nouvel essai au prochain affichage */ }
  finally { if (replayLoading === page) replayLoading = null; }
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
  $('replayPos').textContent = replayPly === 0 ? tx('Position de départ')
    : tx('Coup {0} ({1})', Math.ceil(replayPly / 2), replayPly % 2 ? tx('Blancs') : tx('Noirs')) + ' · ' + replayPly + '/' + last;
  $('replayFirst').disabled = $('replayPrev').disabled = replayPly === 0;
  $('replayNext').disabled = $('replayLast').disabled = replayPly === last;
}

/* -------- Analyse (api/analysis.php) : lue dès la fin de partie, calculée à la demande -------- */
const ANALYSIS_LOADING_ERROR = tx('Analyse indisponible pour le moment.');
let analysisState = null;   // { id, data (null tant qu'elle n'est pas faite), loading, error }

let analysisAsked = null;   // partie dont l'analyse, demandée ailleurs (fin de partie, avant la connexion), part à l'ouverture de la page

const analysisOf = id => (analysisState && analysisState.id === id ? analysisState.data : null);
function resetAnalysis() { analysisState = null; }

function renderAnalysis() {
  const box = $('analysisBox');
  const show = OR.status === 'finished' && OR.moves.length > 0;
  box.hidden = !show;
  $('onlineGameUI').classList.toggle('analysed', show && !!analysisOf(OR.id));
  if (!show) return;
  if (!analysisState || analysisState.id !== OR.id) {
    analysisState = { id: OR.id, data: null, loading: false, error: '', fetched: false };
  }
  const st = analysisState;
  const tooLong = OR.moves.length > ANALYSIS_MAX_PLIES;
  if (!st.fetched) {
    st.fetched = true;
    const asked = analysisAsked === OR.id;
    analysisAsked = null;
    if (asked && !tooLong && isRegistered()) { runAnalysis(); return; }
    loadAnalysis(OR.id);
    if (asked) requestAnimationFrame(() => box.scrollIntoView({ block: 'start' }));
  }
  const canRun = !st.data && !tooLong;
  $('btnAnalyse').hidden = !canRun || !isRegistered();
  renderAnalysisInvite(canRun && !isRegistered());
  $('btnAnalyse').hidden ||= st.loading;
  $('analysisProgress').hidden = !st.loading;
  $('analysisHint').hidden = !!st.data || !$('analysisInvite').hidden;
  const hint = st.error || (st.loading ? tx('Analyse en cours : l’ordinateur relit les {0} demi-coups. Quelques secondes.', OR.moves.length)
    : tooLong ? tx('Analyse indisponible : cette partie compte {0} demi-coups, l’analyse en lit {1} au plus. Revois-la coup par coup, ou exporte-la en PGN.', OR.moves.length, ANALYSIS_MAX_PLIES)
    : tx('L’ordinateur note chaque coup, montre le meilleur à la place de chaque erreur et trace la courbe de l’avantage.'));
  setStatusLine('analysisHint', esc(hint));
  $('analysisResult').hidden = $('analysisBrief').hidden = !st.data;
  if (st.data) renderAnalysisResult(st.data);
}

/* Coup, courbe et échiquier montrent toujours le même demi-coup : celui de la relecture. */
function renderAnalysisResult(data) {
  const ply = replaying() ? replayPly : OR.moves.length;
  const chart = $('analysisChart');
  const width = Math.round(chart.clientWidth) || 340;
  const key = [OR.id, width, ply].join('|');
  if (chart.dataset.key !== key) {
    const focused = chart.contains(document.activeElement);
    chart.dataset.key = key;
    chart.innerHTML = analysisChartSvg(data, width, chart.clientHeight || 96, { current: ply });
    if (focused) (chart.querySelector('[data-ply="' + ply + '"]') || chart.querySelector('[data-ply]'))?.focus({ preventScroll: true });
  }
  const note = analysisNote(data, ply);
  const box = $('analysisNote');
  box.className = 'an-note ' + (note && note.mark ? ANALYSIS_MARK_CLASS[note.mark] : '');
  setStatusLine('analysisNote', !note || !note.mark
    ? (note ? tx('{0} : rien à signaler.', '<strong>' + esc(plyLabel(ply, note.san)) + '</strong>') + ' ' : '') + tx('Choisis un coup annoté, dans la courbe ou la feuille, pour lire l’avis de l’ordinateur.')
    : '<span class="an-move">' + esc(plyLabel(ply, note.san)) + ' <span class="mk">' + note.mark + '</span> <span class="an-pill">' + ANALYSIS_MARK_NAME[note.mark] + '</span></span>' +
      (note.loss >= 200 ? tx('Perte de {0} pions selon l’ordinateur.', formatPawns(note.loss)) : tx('Perte de {0} pion selon l’ordinateur.', formatPawns(note.loss))) +
      (note.best ? ' ' + tx('Meilleur coup : {0}, la flèche verte sur l’échiquier.', '<strong>' + esc(plyLabel(ply, note.best)) + '</strong>') : ''));
  $('analysisPrev').disabled = !markedPly(data, ply, -1);
  $('analysisNext').disabled = !markedPly(data, ply, 1);

  const names = playerNames();
  const who = color => (OR.yourColor === color ? tx('Toi') : names[color]);
  const rows = [['w', tx('Blancs')], ['b', tx('Noirs')]].map(([color, side]) => ({ name: who(color), side, ...analysisSummaryRow(who(color), data.summary[color]) }));
  const count = (n, mark) => (n ? ' <span class="mk ' + ANALYSIS_MARK_CLASS[mark] + '">' + mark + '</span>×' + n : '');
  $('analysisBrief').innerHTML = rows.map(r => esc(r.name) +
    (count(r.inaccuracies, '?!') + count(r.mistakes, '?') + count(r.blunders, '??') || tx(' : aucune faute'))).join(' · ');
  $('analysisSummary').innerHTML = '<caption>' + tx('Bilan par camp') + '</caption><thead><tr><td></td><th scope="col">' + tx('Écart moyen') + '</th>' +
    Object.entries(ANALYSIS_MARK_NAME).map(([mark, name]) => '<th scope="col" class="mk ' + ANALYSIS_MARK_CLASS[mark] + '" title="' + name + '">' + mark + '</th>').join('') + '</tr></thead><tbody>' +
    rows.map(r => '<tr><th scope="row">' + esc(r.name) + ' <span class="an-side">(' + r.side + ')</span></th><td>' + tx('{0} pion', esc(r.average)) + '</td><td>' + r.inaccuracies +
      '</td><td>' + r.mistakes + '</td><td>' + r.blunders + '</td></tr>').join('') + '</tbody>';
}

async function loadAnalysis(id) {
  const page = onlinePage;
  try {
    const { analysis } = await api('analysis', 'get', { id });
    if (!stillOpen(page) || !analysisState || analysisState.id !== id) return;
    analysisState.data = analysis;
  } catch (e) { /* la feuille de partie reste lisible ; le bouton propose de réessayer */ }
  if (stillOpen(page) && OR) renderOnline();
}

/* Sans compte : ce que montre une analyse, sur un exemple, avant de demander quoi que ce soit. La partie contre
   l'ordinateur reste au compte invité : la page le dit, et ne promet que les prochaines. */
const ANALYSIS_EXAMPLE = {
  startEval: 20,
  plies: [35, 30, 60, 40, 55, -180, -150, -160, 380, 420, 400].map((v, i) => ({ eval: v, mark: { 5: '?', 8: '??' }[i] }))
};
function renderAnalysisInvite(show) {
  $('analysisInvite').hidden = !show;
  if (!show) return;
  if (!$('analysisExample').firstChild) $('analysisExample').innerHTML = analysisChartSvg(ANALYSIS_EXAMPLE, 320, 72, { example: true });
  $('analysisInviteText').textContent = OR.mode === 'online'
    ? tx('Ton compte créé, l’analyse de cette partie démarre.')
    : tx('Cette partie reste au compte invité : ton compte analysera tes prochaines parties.');
  $('btnAnalysisReplay').hidden = OR.mode !== 'ai';
}

/* Ce qui suit la création du compte : l'analyse de cette partie en ligne ; sinon une partie neuve, qui s'analysera. */
function analysisIntent() {
  const id = OR.id;
  if (OR.mode === 'online') return { kind: 'analysis', run: () => { analysisAsked = id; } };
  return { kind: 'guestAnalysis', run: () => { go(LOCAL_PAGES.ai.path); notifyClub(tx('Tes prochaines parties pourront être analysées.')); } };
}
$('btnAnalysisRegister').addEventListener('click', () => { if (OR) openAuth('register', analysisIntent()); });
$('btnAnalysisLogin').addEventListener('click', () => { if (OR) openAuth('login', analysisIntent()); });
/* La page reprend une partie en cours, sinon en crée une. */
$('btnAnalysisReplay').addEventListener('click', () => { LG = null; go(LOCAL_PAGES.ai.path); });

/* Sur un téléphone, la courbe et l'échiquier sont en haut de la page. */
function showChartAndBoard() {
  if (matchMedia('(max-width: 820px)').matches) scrollTo({ top: 0 });
}

async function runAnalysis() {
  const st = analysisState;
  if (!OR || !st || st.loading) return;
  const page = onlinePage, id = OR.id;
  if (!requireAccount(analysisIntent())) return;
  st.loading = true; st.error = '';
  renderOnline();
  $('analysisBox').scrollIntoView({ block: 'nearest' });
  try {
    const { analysis } = await api('analysis', 'run', { id });
    if (stillOpen(page) && analysisState === st) st.data = analysis;
  } catch (e) {
    if (analysisState === st) st.error = e.message || ANALYSIS_LOADING_ERROR;
  } finally {
    if (analysisState === st) st.loading = false;
    if (stillOpen(page) && OR) renderOnline();
    if (stillOpen(page) && st.data) showChartAndBoard();
  }
}

$('btnAnalyse').addEventListener('click', runAnalysis);
/* D'un coup annoté à l'autre ; sur un téléphone, l'échiquier revient sous les yeux. */
function goMarked(step) {
  const ply = markedPly(analysisState.data, replayPly, step);
  if (ply === null) return;
  goReplay(ply);
  showChartAndBoard();
}
$('analysisPrev').addEventListener('click', () => goMarked(-1));
$('analysisNext').addEventListener('click', () => goMarked(1));
/* Un appui n'importe où sur la courbe mène au coup : un point est trop petit pour un doigt. */
$('analysisChart').addEventListener('click', e => {
  const svg = $('analysisChart').querySelector('svg');
  const data = OR && analysisOf(OR.id);
  if (!svg || !data || !e.clientX) return;
  const r = svg.getBoundingClientRect(), box = svg.viewBox.baseVal;
  goReplay(plyAtX(analysisChartModel(data, box.width, box.height), (e.clientX - r.left) * box.width / r.width));
});
addEventListener('resize', () => { if (currentView === 'online' && OR && analysisOf(OR.id)) renderAnalysisResult(analysisOf(OR.id)); });
$('analysisChart').addEventListener('keydown', e => {
  const dot = e.target.closest && e.target.closest('[data-ply]');
  if (dot && (e.key === 'Enter' || e.key === ' ')) { e.preventDefault(); goReplay(+dot.dataset.ply); }
});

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
  renderServerClocks($('onlineClocks'), OR, playerNames(), orReceivedAt, onlineIsFlipped());
  // Chrono ascendant (sans cadence) : ni signal de pendule basse, ni chute de drapeau à constater.
  if (OR.clock.countUp) return;
  const left = remainingMs(OR.clock, OR.clock.running, orReceivedAt, Date.now());
  if (OR.yourColor === OR.clock.running) warnLowTime(OR.id, OR.clock.running, left);
  if (!orFlagAsked && left <= 0) {
    orFlagAsked = true;
    const page = onlinePage;
    try {
      const { game } = await api('games', 'get', { id: page.id });
      adoptOnline(page, game);
    } catch (e) { /* prochain tic */ }
  }
}, 300);

$('btnResign').addEventListener('click', async () => {
  if (!OR || OR.status !== 'playing') return;
  const page = onlinePage;
  if (await askConfirm(tx('Abandonner ?'), tx('La partie sera comptée perdue.')) && stillOpen(page)) onlineRequest('resign');
});
$('btnDraw').addEventListener('click', () => onlineRequest('offerDraw'));
$('btnRematch').addEventListener('click', async () => {
  if (!OR || OR.status !== 'finished') return;
  const page = onlinePage;
  const { action } = rematchWords(OR);
  try {
    if (action === 'propose') { await api('games', 'rematch', { id: OR.id }); syncOnline(); return; }
    const { id } = OR.rematch;
    if (action === 'accept') await api('games', 'join', { id });
    if (stillOpen(page)) enterOnlineGame(id);
  } catch (e) { notifyClub(e.message); syncOnline(); }
});
/* Retirée sans confirmation : la proposer de nouveau ne coûte qu'un clic. Acceptée entre-temps, le serveur refuse. */
$('btnRematchCancel').addEventListener('click', async () => {
  if (!OR || !OR.rematch) return;
  try { await api('games', 'cancel', { id: OR.rematch.id }); } catch (e) { notifyClub(e.message); }
  syncOnline();
});
$('btnOnlinePgn').addEventListener('click', async () => {
  if (!OR || !OR.moves.length) return;
  try { await downloadPgn(OR.id); } catch (e) { notifyClub(e.message); }
});

/* -------- Commentaires en direct sur la partie -------- */
async function syncGameChat() {
  const page = onlinePage;
  if (!stillOpen(page) || (OR && OR.mode !== 'online')) return;   // une partie contre l'ordinateur n'a pas de fil
  const gameId = page.id;
  let res;
  try { res = await api('game-comments', 'list', lastChatId === null ? { gameId } : { gameId, known: lastChatId }); } catch (e) { return; }
  if (res.unchanged || !stillOpen(page)) return;
  const last = res.comments.length ? res.comments[res.comments.length - 1].id : 0;
  if (last === lastChatId) return;
  lastChatId = last;
  renderChatLog($('gameChatLog'), chatEntries(res.comments));
}
$('gameChatSend').addEventListener('click', sendGameChat);
$('gameChatInput').addEventListener('keydown', e => { if (e.key === 'Enter') sendGameChat(); });
async function sendGameChat() {
  const page = onlinePage;
  const v = $('gameChatInput').value.trim();
  if (!v || !stillOpen(page)) return;
  if (!requirePseudo({ kind: 'comment', run: () => { $('gameChatInput').value = v; sendGameChat(); } })) return;
  $('gameChatInput').value = '';
  /* Commentaire refusé : le texte revient dans le champ. */
  try {
    await api('game-comments', 'send', { gameId: page.id, text: v });
  } catch (e) {
    if (!stillOpen(page)) return;
    if (!$('gameChatInput').value) $('gameChatInput').value = v;
    notifyClub(e.message);
  }
  if (stillOpen(page)) await syncGameChat();
}
