'use strict';
/* ============================================================
   ESPACE ADMINISTRATION — tout est contrôlé et journalisé par le serveur
   (api/admin.php, api/auth.php, api/games.php, api/rooms.php, api/tournaments.php).
============================================================ */
let adminClaimRefused = false;   // le serveur a répondu qu'un administrateur existe déjà

let adminCounts = {};   // chiffres des tuiles, remplis à mesure que les réponses arrivent

/* #/admin : tableau de bord et tuiles ; #/admin/<sujet> : les cartes d'un sujet (admin-topics.js) ;
   #/admin/lecon/<id> : l'éditeur d'une leçon (admin-lessons.js). */
defineRoute('admin', ([sub, id]) => {
  if (sub === 'lecon' && id) { openLessonEditor(id); return; }
  const topic = sub ? ADMIN_TOPICS.find(t => t.slug === sub) : null;
  if (sub && !topic) { go('/admin', true); return; }
  showView('admin', topic ? topic.title : undefined);
  showAdminTopic(topic ? topic.slug : null);
  refreshAdmin();
});

/* Montre les cartes du sujet, ou celles de l'accueil (tableau de bord et tuiles). */
function showAdminTopic(slug) {
  $('view-admin').querySelectorAll('[data-topic]').forEach(el => { el.hidden = el.dataset.topic !== (slug || 'accueil'); });
  $('admBack').hidden = !slug;
}

function renderAdminTiles() {
  $('admTopics').innerHTML = ADMIN_TOPICS.map(t =>
    '<a class="play-tile" href="#/admin/' + t.slug + '"><span class="play-tile-name">' + esc(t.title) + '</span>' +
    '<span class="play-tile-sub">' + esc(adminTopicLine(t.slug, adminCounts)) + '</span></a>').join('');
}

function isAdmin() { return !!(currentUser && !currentUser.banned && currentUser.role === 'admin'); }

function statCard(n, label) {
  return '<div class="stat-card"><div class="n">' + n + '</div><div class="l">' + label + '</div></div>';
}

function adminBtn(label, fn, cls) {
  const b = document.createElement('button');
  b.textContent = label;
  if (cls) b.className = cls;
  b.addEventListener('click', fn);
  return b;
}

async function refreshAdmin() {
  const registered = isRegistered();
  const canClaim = registered && !isAdmin() && !adminClaimRefused;
  $('admClaimBox').style.display = canClaim ? '' : 'none';
  $('adminPanels').style.display = isAdmin() ? '' : 'none';
  $('adminDenied').style.display = isAdmin() || canClaim ? 'none' : '';
  if (!isAdmin()) return;
  const requester = currentUser;
  refreshSecurity();
  try {
    const [dash, users, games, rooms, journal] = await Promise.all([
      api('admin', 'dashboard'), api('auth', 'list'), api('games', 'adminList'), api('rooms', 'listAll'), api('admin', 'journal')
    ]);
    if (currentUser !== requester || !isAdmin()) return;
    const c = dash.counts;
    Object.assign(adminCounts, { accounts: c.accounts, playing: c.playing, open: c.open, rooms: rooms.rooms.length,
      lastAction: journal.entries.length ? journal.entries[0].at : null });
    renderAdminTiles();
    $('admStats').innerHTML =
      statCard(c.accounts, tx('Comptes')) + statCard(c.online, tx('En ligne')) + statCard(c.open, tx('Défis ouverts')) +
      statCard(c.playing, tx('En cours')) + statCard(c.finished, tx('Terminées')) + statCard(c.roomMessages, tx('Msgs salons'));
    renderAdminUsers(users.users);
    renderAdminGames(games.games);
    renderAdminRooms(rooms.rooms);
    populateModRoomSelector(rooms.rooms);
    renderAdminLog(journal.entries);
  } catch (e) {
    alert(e.message);
    return;
  }
  renderAdminSalon();
  renderAdminTournois();
  refreshAdminLessons();
}

/* -------- Utilisateurs -------- */
function renderAdminUsers(users) {
  const tb = $('admUsers');
  tb.innerHTML = '';
  for (const u of users) {
    const tr = document.createElement('tr');
    tr.innerHTML = '<td><strong>' + esc(u.pseudo) + '</strong>' +
      (u.role === 'admin' ? ' <span class="role-badge">ADMIN</span>' : '') +
      (u.role === 'moderator' ? ' <span class="role-badge">' + tx('MODÉRATEUR') + '</span>' : '') +
      (u.banned ? ' <span class="ban-badge">' + tx('SUSPENDU') + '</span>' : '') + '</td>' +
      '<td class="small">' + esc(u.email || '—') + '</td>' +
      '<td class="small">' + esc(u.provider) + '</td>' +
      '<td class="small">' + u.stats.w + '/' + u.stats.l + '/' + u.stats.d + '</td>' +
      '<td class="small">' + u.rating + '</td>' +
      '<td class="small">' + new Date(u.createdAt).toLocaleDateString(langInfo().locale) + '</td>';
    const td = document.createElement('td');
    td.className = 'actions';
    if (u.provider !== 'guest' && u.id !== currentUser.id) {
      td.appendChild(adminBtn(tx('Déconnecter'), () => revokeSessions(u)));
    }
    td.appendChild(adminBtn(u.banned ? tx('Réactiver') : tx('Suspendre'), () => adminApply(u.id, u.banned ? 'unban' : 'ban'), u.banned ? '' : 'danger'));
    if (u.role === 'admin') td.appendChild(adminBtn(tx('Rétrograder'), () => adminApply(u.id, 'demote')));
    else if (u.provider !== 'guest') {
      td.appendChild(adminBtn(tx('Promouvoir'), () => adminApply(u.id, 'promote')));
      td.appendChild(u.role === 'moderator'
        ? adminBtn(tx('Retirer modérateur'), () => adminApply(u.id, 'setRole', 'user'))
        : adminBtn(tx('Nommer modérateur'), () => adminApply(u.id, 'setRole', 'moderator')));
    }
    if (u.provider !== 'guest') td.appendChild(adminBtn(tx('Modifier'), () => adminEditProfilePrompt(u)));
    td.appendChild(adminBtn(tx('Supprimer'), () => adminDeleteUser(u), 'danger'));
    tr.appendChild(td);
    tb.appendChild(tr);
  }
}

async function adminApply(targetId, op, role) {
  try { await api('auth', 'adminUpdate', role === undefined ? { targetId, op } : { targetId, op, role }); }
  catch (e) { alert(e.message); return; }
  if (currentUser && targetId === currentUser.id) {     // mon propre rôle a pu changer
    location.reload();
    return;
  }
  refreshAdmin();
}

/* Édition du pseudo, de l'e-mail, de la présentation et de l'avatar d'un compte par un administrateur :
   une chaîne vide efface le champ (bio, avatar), le pseudo et l'e-mail restent inchangés si le champ est
   laissé tel quel. */
async function adminEditProfilePrompt(u) {
  const pseudo = window.prompt(tx('Pseudo de {0} :', u.pseudo), u.pseudo);
  if (pseudo === null) return;
  const email = u.provider === 'local' ? window.prompt(tx('E-mail :'), u.email || '') : u.email;
  if (email === null) return;
  const bio = window.prompt(tx('Présentation (160 caractères maximum, vide pour l’effacer) :'), u.bio || '');
  if (bio === null) return;
  const avatarUrl = window.prompt(tx('Adresse de l’avatar (http:// ou https://, vide pour l’effacer) :'), u.avatarUrl || '');
  if (avatarUrl === null) return;
  try {
    await api('auth', 'adminEditProfile', { targetId: u.id, pseudo, email, bio, avatarUrl });
  } catch (e) {
    alert(e.message);
    return;
  }
  refreshAdmin();
}

async function adminDeleteUser(u) {
  const ok = await askConfirm(tx('Supprimer {0} ?', u.pseudo), tx('Le compte sera supprimé définitivement.'));
  if (ok) adminApply(u.id, 'delete');
}

/* -------- Parties -------- */
function renderAdminGames(games) {
  const box = $('admGames');
  box.innerHTML = '';
  const modes = { local: tx('locale'), ai: tx('ordinateur'), online: tx('en ligne') };
  for (const g of games) {
    const item = document.createElement('div');
    item.className = 'item';
    const lbl = { open: tx('ouverte'), playing: tx('en cours'), finished: tx('terminée') }[g.status] || g.status;
    const who = s => s ? esc(s.pseudo) : (g.mode === 'ai' ? modes.ai : '?');
    item.innerHTML = '<span class="small"><strong>' + who(g.white) + '</strong> vs <strong>' + who(g.black) +
      '</strong> — ' + modes[g.mode] + ', ' + lbl + (g.result ? ' · ' + g.result : '') + '</span>';
    const acts = document.createElement('span');
    acts.style.display = 'flex'; acts.style.gap = '5px';
    if (g.mode === 'online') acts.appendChild(adminBtn(tx('Voir'), () => enterOnlineGame(g.id)));
    if (g.status !== 'finished') acts.appendChild(adminBtn(tx('Clore'), () => adminCloseGame(g)));
    acts.appendChild(adminBtn(tx('Suppr.'), () => adminDeleteGame(g), 'danger'));
    item.appendChild(acts);
    box.appendChild(item);
  }
}

async function gameAdmin(action, payload) {
  try { await api('games', action, payload); } catch (e) { alert(e.message); }
  refreshAdmin();
}

async function adminCloseGame(g) {
  const ok = await askConfirm(tx('Clore la partie ?'), tx('Elle sera marquée terminée (décision administrative, nulle par défaut).'));
  if (ok) gameAdmin('adminClose', { id: g.id });
}

async function adminDeleteGame(g) {
  const ok = await askConfirm(tx('Supprimer la partie ?'), tx('Ses coups et ses commentaires seront effacés ; elle ne comptera plus dans les statistiques.'));
  if (ok) gameAdmin('adminDelete', { id: g.id });
}

/* -------- Journal : phrases enregistrées en français, traduites à l'affichage -------- */
function renderAdminLog(entries) {
  const box = $('admLog');
  box.innerHTML = '';
  for (const e of entries) {
    const d = document.createElement('div');
    d.className = 'item';
    d.innerHTML = '<span class="small"><strong>' + esc(txServer(e.actor.pseudo)) + '</strong> · ' +
      new Date(e.at).toLocaleString(langInfo().locale) + ' — ' + esc(txServer(e.action)) + '</span>';
    box.appendChild(d);
  }
}

/* -------- Maintenance -------- */
$('admPurge').addEventListener('click', async () => {
  const ok = await askConfirm(tx('Purger les parties terminées ?'), tx('Leurs coups et leurs commentaires seront supprimés ; les statistiques des joueurs sont conservées.'));
  if (ok) gameAdmin('purge', {});
});

$('admPurgeGuests').addEventListener('click', async () => {
  const ok = await askConfirm(tx('Purger les invités inactifs ?'), tx('Les comptes invités sans activité depuis 30 jours seront supprimés ; leurs parties restent.'));
  if (!ok) return;
  try {
    const { deleted } = await api('auth', 'purgeGuests');
    alert(txn(deleted, '{n} compte invité supprimé.', '{n} comptes invités supprimés.'));
  } catch (e) { alert(e.message); }
  refreshAdmin();
});

/* -------- Revendication du rôle admin tant qu'aucun administrateur n'existe -------- */
$('adminClaim').addEventListener('click', async () => {
  try {
    currentUser = (await api('auth', 'claimAdmin')).user;
  } catch (e) {
    if (e.status === 409) adminClaimRefused = true;
    alert(e.message);
  }
  refreshProfileUI();
  refreshAdmin();
});
