'use strict';
/* ============================================================
   JOUER — accueil du site (#/jouer) et parties en ligne à créer ou à rejoindre (#/jouer/en-ligne)
   (api/games.php). Les deux autres façons de jouer, contre l'ordinateur et à deux, sont dans local.js.
============================================================ */
const AI_LEVEL_NAMES = { 'ai-2': 'débutant', 'ai-3': 'club', 'ai-4': 'maître' };
const tcText = tc => tc ? (tc.base / 60) + ' min' + (tc.inc ? ' + ' + tc.inc + ' s' : '') : 'sans pendule';
/* « , Échecs960 » après la cadence d'une partie d'échecs960 ; rien aux échecs classiques. */
const variantTag = g => g.variant === 'chess960' ? ', Échecs960' : '';

defineRoute('jouer', ([mode]) => {
  if (mode === 'ordinateur') showLocal('ai');
  else if (mode === 'a-deux') showLocal('local');
  else if (mode === 'en-ligne') { showView('lobby'); refreshGames(); }
  else if (mode) go(DEFAULT_PATH, true);
  else { showView('play'); refreshResume(); }
});

/* -------- Accueil : parties à reprendre -------- */

/* Parties non terminées du joueur (le serveur les trie, la plus récente d'abord). Une partie contre
   l'ordinateur ou à deux se reprend par sa page, qui rouvre la plus récente de sa sorte : une ligne suffit. */
async function refreshResume() {
  const card = $('resumeCard');
  if (!currentUser) { card.hidden = true; return; }
  let games;
  try { games = (await api('games', 'mine')).games; } catch (e) { return; }
  const box = $('resumeList');
  box.innerHTML = '';
  const seen = new Set();
  for (const g of games) {
    if (g.mode !== 'online') {
      if (seen.has(g.mode)) continue;
      seen.add(g.mode);
    }
    box.appendChild(resumeItem(g));
  }
  card.hidden = !box.children.length;
}
setInterval(() => { if (currentView === 'play' && !document.hidden) refreshResume(); }, 5000);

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
  b.className = 'primary';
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
    b.addEventListener('click', () => joinGame(g.id));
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
$('btnCreateGame').addEventListener('click', async () => {
  if (!requirePseudo()) return;
  const tcv = $('newTc').value;
  const tc = tcv === 'inf' ? null : { base: +tcv.split('|')[0], inc: +tcv.split('|')[1] };
  try {
    const { game } = await api('games', 'create', { mode: 'online', tc, color: $('newColor').value, variant: $('newVariant').value });
    enterOnlineGame(game.id);
  } catch (e) { notifyClub(e.message); }
});
async function joinGame(id) {
  if (!requirePseudo()) return;
  try {
    await api('games', 'join', { id });
    enterOnlineGame(id);
  } catch (e) { notifyClub(e.message); refreshGames(); }
}
