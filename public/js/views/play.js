'use strict';
/* ============================================================
   JOUER — accueil du site (#/jouer) et parties en ligne à créer ou à rejoindre (#/jouer/en-ligne)
   (api/games.php). Les deux autres façons de jouer, contre l'ordinateur et à deux, sont dans local.js.
============================================================ */

defineRoute('jouer', ([mode, rival]) => {
  /* #/jouer/ordinateur/debutant, la fin d'un article du blog : la partie démarre, comme avec « Jouer maintenant ». */
  if (mode === 'ordinateur' && rival === 'debutant') { setRoute('/jouer/ordinateur'); showLocal('ai'); playNow(); }
  else if (mode === 'ordinateur') showLocal('ai');
  else if (mode === 'a-deux') showLocal('local');
  else if (mode === 'en-ligne') { showView('lobby'); nameRival(rival); refreshGames(); onlinePlayers(); }
  else if (mode) go(DEFAULT_PATH, true);
  else { showView('play'); refreshResume(); loadPuzzle(); }
});

/* -------- Accueil : promesse, ou partie à reprendre -------- */
let resumeGame = null;      // partie mise en avant, telle que le serveur la décrit
let resumePath = null;      // sa page

/* Parties non terminées du joueur (le serveur les trie, la plus récente d'abord). Une partie contre
   l'ordinateur ou à deux se reprend par sa page, qui rouvre la plus récente de sa sorte : une ligne suffit.
   Une partie en ligne commencée passe devant : quelqu'un attend. */
async function refreshResume() {
  const user = currentUser;
  if (!user) { resumeGame = null; renderHome(null, []); return; }
  let games;
  try { games = (await api('games', 'mine')).games; } catch (e) { return; }
  const seen = new Set();
  games = games.filter(g => g.mode === 'online' || (!seen.has(g.mode) && seen.add(g.mode)));
  const main = games.find(g => g.mode === 'online' && g.status === 'playing') || games[0];
  if (main) {
    /* « known » : la relecture reste légère tant que la partie n'a pas bougé. */
    const known = resumeGame && resumeGame.id === main.id ? { known: resumeGame.version } : {};
    try {
      const r = await api('games', 'get', Object.assign({ id: main.id }, known));
      if (!r.unchanged) resumeGame = r.game;
    } catch (e) { return; }
  }
  if (user !== currentUser) return;
  renderHome(main && resumeGame.status !== 'finished' ? resumeGame : null, games.filter(g => g !== main));
}
setInterval(() => { if (currentView === 'play' && !document.hidden) refreshResume(); }, 5000);

function renderHome(game, others) {
  $('welcomeCard').hidden = !!game;
  $('resumeHero').hidden = !game;
  $('welcomeKicker').textContent = currentUser ? 'Bon retour, ' + pseudo : 'Club d’échecs en ligne, gratuit';
  $('welcomeKicker').classList.toggle('named', !!currentUser);
  $('welcomeGuestNote').hidden = !!currentUser;
  const box = $('resumeList');
  box.replaceChildren(...others.map(resumeItem));
  $('resumeCard').hidden = !others.length;

  const position = !!game && game.status === 'playing';
  $('heroArt').hidden = position;
  $('resumeBoard').hidden = !position;
  if (!game) return;
  $('resumeKicker').textContent = 'Bon retour, ' + pseudo;
  const words = resumeWords(game);
  $('resumeTitle').textContent = words.title;
  $('resumeText').textContent = words.text;
  $('btnResume').textContent = words.button;
  resumePath = words.path;
  const board = $('resumeBoard');
  if (!position || board.dataset.position === game.id + game.version) return;
  board.dataset.position = game.id + game.version;
  renderMiniBoard(board, game.fen, game.yourColor === 'b', game.lastMove ? game.lastMove.from + game.lastMove.to : null);
  board.setAttribute('aria-label', 'Position de la partie à reprendre');
}

/* Ce que l'accueil dit de la partie à reprendre, et où elle se reprend. */
function resumeWords(game) {
  const rhythm = (game.tc ? 'Cadence : ' + tcText(game.tc) : 'Sans pendule') + variantTag(game) + '.';
  if (game.mode === 'ai') {
    return { title: 'Ta partie contre l’ordinateur t’attend.', text: 'Niveau ' + (AI_LEVEL_NAMES[game.level] || '?') + '. ' + rhythm,
      button: 'Reprendre la partie', path: '/jouer/ordinateur' };
  }
  if (game.mode === 'local') {
    return { title: 'Ta partie à deux t’attend.', text: 'Sur cet écran. ' + rhythm, button: 'Reprendre la partie', path: '/jouer/a-deux' };
  }
  const path = '/partie/' + encodeURIComponent(game.id);
  if (game.status === 'open') {
    return { title: 'Ton défi attend un adversaire.', text: rhythm + ' Partage son lien : ton ami joue même sans compte.', button: 'Ouvrir le défi', path };
  }
  const opponent = (game.yourColor === 'b' ? game.white : game.black);
  const name = opponent ? opponent.pseudo : '?';
  return game.turn === game.yourColor
    ? { title: 'C’est à toi de jouer contre ' + name + '.', text: 'Partie en ligne. ' + rhythm + (game.tc && game.clock && game.clock.running ? ' Ta pendule tourne.' : ''), button: 'Reprendre la partie', path }
    : { title: name + ' réfléchit à son coup.', text: 'Partie en ligne. ' + rhythm, button: 'Ouvrir la partie', path };
}

/* Un visiteur qui choisit une partie sur cet écran devient invité au passage : elle est prête en arrivant. */
for (const kind of ['ai', 'local']) {
  const path = LOCAL_PAGES[kind].path;
  document.querySelector('.mode-row[href="#' + path + '"]').addEventListener('click', async e => {
    if (currentUser) return;
    e.preventDefault();
    if (await ensurePlayer()) go(path);
  });
}

$('btnResume').addEventListener('click', () => { if (resumePath) go(resumePath); });
$('btnOtherGame').addEventListener('click', () => {
  $('playNewTitle').scrollIntoView({ block: 'start' });
  $('playNewTitle').focus({ preventScroll: true });
});

function resumeItem(g) {
  const meId = currentUser ? currentUser.id : null;
  let html, path, label = 'Reprendre';
  if (g.mode === 'ai') {
    html = '<strong>Contre l’ordinateur</strong> <span class="small">— niveau ' + esc(AI_LEVEL_NAMES[g.level] || '?') +
      ', ' + tcText(g.tc) + variantTag(g) + '</span>';
    path = '/jouer/ordinateur';
  } else if (g.mode === 'local') {
    html = '<strong>À deux, sur cet écran</strong> <span class="small">— ' + tcText(g.tc) + variantTag(g) + '</span>';
    path = '/jouer/a-deux';
  } else if (g.status === 'open') {
    html = '<strong>Ton défi</strong> <span class="small">— ' + tcText(g.tc) + variantTag(g) + ', en attente d’un adversaire</span>';
    path = '/partie/' + encodeURIComponent(g.id);
    label = 'Ouvrir';
  } else {
    const opponent = g.white && g.white.id === meId ? g.black : g.white;
    html = 'Contre <strong>' + esc(opponent ? opponent.pseudo : '?') + '</strong> <span class="small">— ' + tcText(g.tc) + variantTag(g) + '</span>';
    path = '/partie/' + encodeURIComponent(g.id);
  }
  const item = document.createElement('div');
  item.className = 'item';
  item.innerHTML = '<span>' + html + '</span>';
  const b = document.createElement('button');
  b.textContent = label;
  b.addEventListener('click', () => go(path));
  item.appendChild(b);
  return item;
}

/* -------- Parties en ligne : défis ouverts (#/jouer/en-ligne) et parties en cours (#/regarder) -------- */

/* Un seul appel remplit les deux listes ; le serveur filtre et trie. */
async function refreshGames() {
  let games;
  try { games = (await api('games', 'list')).games; } catch (e) { return; }
  const open = $('openGames'), live = $('liveGames');
  open.innerHTML = ''; live.innerHTML = '';
  const meId = currentUser ? currentUser.id : null;
  for (const g of games) {
    const mine = meId && ((g.white && g.white.id === meId) || (g.black && g.black.id === meId));
    if (g.status === 'open') open.appendChild(openGameItem(g, mine));
    else if (g.status === 'playing') {
      const item = document.createElement('div');
      item.className = 'item';
      item.innerHTML = '<span><strong>' + esc(g.white.pseudo) + '</strong> vs <strong>' + esc(g.black.pseudo) +
        '</strong> <span class="small">— ' + tcText(g.tc) + variantTag(g) + '</span></span>';
      const b = document.createElement('button');
      b.textContent = mine ? 'Reprendre' : 'Regarder';
      b.addEventListener('click', () => enterOnlineGame(g.id));
      item.appendChild(b);
      live.appendChild(item);
    }
  }
  $('watchEmpty').hidden = live.childElementCount > 0;
}
setInterval(() => { if ((currentView === 'lobby' || currentView === 'watch') && !document.hidden) refreshGames(); }, 5000);

function openGameItem(g, mine) {
  const item = document.createElement('div');
  item.className = 'item';
  const creator = (g.white || g.black).pseudo;
  item.innerHTML = '<span><strong>' + esc(creator) + '</strong> <span class="small">— ' + tcText(g.tc) + variantTag(g) + '</span></span>';
  const b = document.createElement('button');
  if (!mine) {
    b.className = 'primary';
    b.textContent = 'Rejoindre';
    b.addEventListener('click', () => joinGame(g.id, creator));
    item.appendChild(b);
    return item;
  }
  b.textContent = 'Reprendre';
  b.addEventListener('click', () => enterOnlineGame(g.id));
  const cancel = document.createElement('button');
  cancel.className = 'danger';
  cancel.textContent = '✕ Annuler';
  cancel.title = 'Retirer ce défi';
  cancel.addEventListener('click', async () => { await cancelChallenge(g.id); refreshGames(); });
  const actions = document.createElement('span');
  actions.className = 'actions';
  actions.append(b, cancel);
  item.appendChild(actions);
  return item;
}

/* -------- Création / rejoindre -------- */
/* #/jouer/en-ligne/<pseudo> (« Le défier », sur un profil) : la page nomme l'adversaire, et le défi créé propose de
   lui envoyer le lien (renderWaiting, online.js). Le défi reste ouvert : l'API ne le réserve à personne. */
let lobbyRival = null;
const challengeRivals = new Map();   // identifiant du défi → { name, sent }

function nameRival(name) {
  lobbyRival = /^[A-Za-z0-9_-]{2,16}$/.test(name || '') ? name : null;
  $('lobbyTitle').textContent = 'Défie ' + (lobbyRival || 'un ami') + '.';
  $('lobbyNote').textContent = lobbyRival ? 'Tu recevras un lien à envoyer à ' + lobbyRival + '.' : 'Tu recevras un lien à envoyer. Ton ami joue même sans compte.';
}

$('btnCreateGame').addEventListener('click', () => {
  const tcv = $('newTc').value;
  const tc = tcv === 'inf' ? null : { base: +tcv.split('|')[0], inc: +tcv.split('|')[1] };
  createChallenge({ mode: 'online', tc, color: $('newColor').value, variant: $('newVariant').value });
});
async function createChallenge(settings) {
  if (!requirePseudo({ kind: 'create', run: () => createChallenge(settings) })) return;
  try {
    const { game } = await api('games', 'create', settings);
    if (lobbyRival) challengeRivals.set(game.id, { name: lobbyRival, sent: false });
    enterOnlineGame(game.id);
  } catch (e) { notifyClub(e.message); }
}
/* peer : l'auteur du défi, nommé par la fenêtre de connexion si elle s'ouvre. */
async function joinGame(id, peer) {
  if (!requirePseudo({ kind: 'join', name: peer, run: () => joinGame(id, peer) })) return;
  try {
    await api('games', 'join', { id });
    enterOnlineGame(id);
  } catch (e) { notifyClub(e.message); refreshGames(); }
}
