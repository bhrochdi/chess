'use strict';
/* ============================================================
   PROFIL — le sien (#/profil) et celui d'un autre joueur (#/joueur/<id>, public) : Elo et courbe, bilan, dernières
   parties. Le menu sous l'avatar de la barre s'ouvre dans core/menu.js.
   renderAccount() et refreshOwnProfile() sont appelées par refreshProfileUI() (auth.js) à chaque changement de compte.
============================================================ */
let profileShown = null;    // { id, own } du joueur affiché ; nouvelle identité à chaque ouverture

defineRoute('profil', async () => {
  showView('profile');
  if (!currentUser) { profileShown = null; renderVisitor(); return; }
  const id = currentUser.id;
  const shown = profileShown = { id, own: true };
  renderPlayer(currentUser);
  loadPlayer(shown);
  try {
    const { user } = await api('auth', 'me');
    if (user && currentUser && user.id === id) { currentUser = user; refreshProfileUI(); }
  } catch (e) { /* le bilan déjà reçu reste affiché */ }
});

defineRoute('joueur', async ([id]) => {
  if (!id) { go('/classement', true); return; }
  if (currentUser && currentUser.id === id) { go('/profil', true); return; }
  showView('profile', tx('Joueur'));
  setNavSection('club');
  const shown = profileShown = { id, own: false };
  renderUnknown(tx('Chargement…'));
  try {
    const { user } = await api('auth', 'profile', { id });
    if (shown !== profileShown) return;
    renderPlayer(user);
    if (currentView === 'profile') setTitle(user.pseudo);
    loadPlayer(shown);
  } catch (e) {
    if (shown === profileShown) renderUnknown(e.status === 404 ? tx('Ce joueur n’existe pas.') : e.message);
  }
});

/* -------- L'en-tête : qui, depuis quand -------- */
function profileHead(name, since, letters, avatarUrl) {
  const own = !profileShown || profileShown.own;
  $('profileCard').classList.toggle('other', !own);
  $('profileCard').classList.toggle('member', own && isRegistered());
  $('profileName').innerHTML = name;
  $('profileSince').textContent = since;
  const avatar = $('profileAvatar');
  avatar.hidden = !letters;
  avatar.textContent = letters;
  if (!avatarUrl) return;
  const img = new Image();
  img.alt = '';
  img.referrerPolicy = 'no-referrer';
  img.addEventListener('load', () => { if (avatar.textContent === letters) avatar.replaceChildren(img); });
  img.src = avatarUrl;
}

function renderVisitor() {
  profileHead(tx('Mon profil'), tx('Ton Elo, ta série et tes parties, au même endroit.'), '');
  $('profileActions').hidden = $('profileGrid').hidden = true;
}

/* Rien à montrer d'un autre joueur : pas encore, ou jamais. */
function renderUnknown(text) {
  profileHead(tx('Joueur'), text, '');
  $('profileActions').hidden = $('profileGrid').hidden = true;
}

const roleBadge = user => user.role === 'admin' ? ' <span class="role-badge">ADMIN</span>'
  : user.role === 'moderator' ? ' <span class="role-badge">' + tx('MODÉRATEUR') + '</span>' : '';

/* Ce que porte déjà le compte : nom, Elo, bilan. La courbe et les parties viennent ensuite (loadPlayer). */
function renderPlayer(user) {
  const own = profileShown.own, guest = user.provider === 'guest';
  profileHead(esc(user.pseudo) + roleBadge(user),
    (guest ? tx('Invité') : memberSince(user.createdAt, Date.now())) + (user.bio ? ' · ' + tx('« {0} »', user.bio) : ''),
    initialsOf(user.pseudo), user.avatarUrl);
  $('profileActions').hidden = own;
  $('profileChallenge').href = '#/jouer/en-ligne/' + encodeURIComponent(user.pseudo);
  $('profileMessage').href = '#' + dmPath(user.pseudo);
  $('profileGrid').hidden = false;
  $('profileElo').hidden = $('profileStats').hidden = guest;
  $('profileRatingN').textContent = user.rating;
  const s = user.stats || { w: 0, l: 0, d: 0 };
  for (const [key, one, many] of [['w', tx('victoire'), tx('victoires')], ['d', tx('nulle'), tx('nulles')], ['l', tx('défaite'), tx('défaites')]]) {
    const n = $('stat' + key.toUpperCase());
    n.textContent = s[key];
    n.nextElementSibling.textContent = s[key] > 1 ? many : one;
    $('bar' + key.toUpperCase()).style.flexGrow = s[key];
  }
}

/* Compte relu pendant que son profil est affiché : seules ses valeurs changent. */
function refreshOwnProfile() {
  if (profileShown && profileShown.own && currentUser && currentUser.id === profileShown.id) renderPlayer(currentUser);
}

/* -------- Courbe, dernières parties, série : une lecture chacune, à l'ouverture -------- */
function loadPlayer(shown) {
  $('profileEloChange').textContent = $('profileEloNote').textContent = $('profileGamesNote').textContent = '';
  $('profileEloChart').replaceChildren();
  $('profileGames').replaceChildren();
  $('profileEloSpan').hidden = $('profileFirstGame').hidden = $('profileAllGames').hidden = $('profileStreak').hidden = true;
  const read = (name, action, payload, show) => api(name, action, payload)
    .then(res => { if (shown === profileShown) show(res); }, () => { /* cette partie manque, le reste s'affiche */ });
  if (!$('profileElo').hidden) read('auth', 'ratingHistory', { id: shown.id }, res => renderElo(res.history, shown.own));
  read('games', 'playerHistory', { id: shown.id }, res => renderLastGames(res.games, shown));
  if (shown.own && isRegistered()) read('puzzles', 'today', undefined, res => renderOwnStreak(res.puzzle));
}

function renderElo(history, own) {
  const change = lastEloChange(history), box = $('profileEloChart');
  $('profileEloChange').textContent = change ? change.text : tx('Elo de départ');
  $('profileEloChange').className = change ? 'outcome ' + change.tone : '';
  if (!change) {
    box.innerHTML = '<p class="pf-empty"><span>' + (own ? tx('Ta courbe commence avec ta première partie en ligne contre un inscrit.')
      : tx('Pas encore de partie classée.')) + '</span></p>';
    $('profileFirstGame').hidden = !own;
    return;
  }
  const width = Math.max(300, box.clientWidth);
  box.innerHTML = ratingChartSvg(history, width, width < 500 ? 170 : 240);
  const span = eloSpan(history, Date.now());
  $('profileEloSpan').hidden = false;
  $('profileEloSpan').firstElementChild.textContent = span.from;
  $('profileEloSpan').lastElementChild.textContent = span.to;
  $('profileEloNote').textContent = tx('Parties en ligne entre inscrits, les 100 dernières au plus.');
}

function renderLastGames(games, { id, own }) {
  $('profileGames').replaceChildren(...games.map(g => {
    const seen = gameSeenBy(g, id), li = document.createElement('li');
    const name = seen.opponent ? seen.opponent.pseudo : tx('un compte supprimé');
    li.innerHTML = '<span class="outcome ' + seen.tone + '">' + seen.label + '</span><span>' +
      tx('contre {0}', seen.opponent ? '<a href="#' + playerPath(seen.opponent.id) + '">' + esc(name) + '</a>' : name) +
      ' <span class="small">· ' + tcText(g.tc) + variantTag(g) + '</span></span>' +
      '<a class="pf-open" href="#/partie/' + encodeURIComponent(g.id) + '">' + (own ? tx('Analyser') : tx('Revoir')) +
      '<span class="visually-hidden"> ' + tx('la partie contre {0}', esc(name)) + '</span></a>';
    return li;
  }));
  $('profileGamesNote').textContent = games.length ? '' : tx('Aucune partie en ligne terminée pour l’instant.');
  $('profileAllGames').hidden = !(own && games.length);
}

function renderOwnStreak({ streak, solved }) {
  if (!streak) return;
  $('profileStreak').hidden = false;
  $('profileStreakText').innerHTML = (streak.current ? streakCountHtml(streak) : tx('Pas de série en cours') + (streak.best ? ' · ' + tx('meilleure : {0}', streak.best) : '')) +
    (solved ? '' : '. <a href="#/probleme">' + tx('Résoudre celui d’aujourd’hui') + '</a>');
}

/* -------- Mon compte : qui est connecté, présentation et avatar (tout compte, invité compris) -------- */
$('menuRegister').addEventListener('click', () => openAuth('register'));

function renderAccount() {
  const registered = isRegistered();
  $('profileAuth').hidden = registered;
  $('profileAuth').textContent = currentUser ? tx('Créer un compte') : tx('Connexion / Créer un compte');
  $('profileEdit').hidden = !currentUser;
  if (!currentUser) {
    $('profileLine').textContent = tx('Connecte-toi pour accéder aux fonctions en ligne.');
    return;
  }
  $('profileLine').innerHTML = (registered ? tx('Connecté : {0}', '<strong>' + esc(pseudo) + '</strong>') : tx('Invité : {0}', '<strong>' + esc(pseudo) + '</strong>')) + roleBadge(currentUser) +
    ' <span class="small">(' + (registered ? esc(currentUser.email || '—') : tx('crée un compte pour garder tes parties et gagner un Elo')) + ')</span>';
  $('profileBio').value = currentUser.bio || '';
  $('profileAvatarUrl').value = currentUser.avatarUrl || '';
  $('profileEditMsg').textContent = '';
}

$('profileEditSave').addEventListener('click', async () => {
  const msg = $('profileEditMsg');
  msg.textContent = '';
  try {
    const { user } = await api('auth', 'updateProfile', {
      bio: $('profileBio').value.trim(),
      avatarUrl: $('profileAvatarUrl').value.trim(),
    });
    if (currentUser) { currentUser = user; refreshProfileUI(); }
    msg.textContent = tx('Profil mis à jour.');
  } catch (e) {
    msg.textContent = e.message;
  }
});
