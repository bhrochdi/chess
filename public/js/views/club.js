'use strict';
/* ============================================================
   CLUB — salons (#/club/salons), messages privés (#/club/messages/<pseudo>) et joueurs en ligne
   (#/club/joueurs). Salons et messages ont leur fichier (salon.js, messages.js) ; celui-ci choisit la rubrique,
   tient la pastille de l'onglet Club et la liste des joueurs en ligne. Les trois autres rubriques ont leur vue :
   watch.js, leaderboard.js, tournaments.js.
============================================================ */
const CLUB_TABS = { salons: tx('Salons'), messages: tx('Messages'), joueurs: tx('Joueurs en ligne') };
/* clubTab et inClub (rubrique affichée) vivent dans core/navigation.js : salon.js et messages.js les lisent
   dans des minuteries, avant même que ce fichier, chargé après eux, soit exécuté. */

/* #/club seul rouvre la dernière des trois. */
defineRoute('club', ([tab, peer]) => {
  if (!CLUB_TABS[tab]) { go('/club/' + clubTab, true); return; }
  clubTab = tab;
  showView('club', CLUB_TABS[tab]);
  for (const t of Object.keys(CLUB_TABS)) $('club-' + t).hidden = t !== tab;
  if (tab === 'salons') { updateSalonBadge(0); refreshSalon(); }
  else if (tab === 'messages') showMessages(peer);
  else refreshPlayers();
  renderClubBadge();
});

/* L'onglet Club de la barre ramène à la page du club quittée en dernier (rubrique, conversation, tournoi). */
function rememberClubPath() {
  document.querySelector('.mainnav a[data-nav="club"]').setAttribute('href', location.hash);
}

/* Pastille de l'onglet Club : somme de celles des rubriques (salon, messages privés). */
function renderClubBadge() {
  const n = salonUnread + dmUnread;
  const b = $('clubBadge');
  if (n > 0) { b.textContent = n > 9 ? '9+' : n; b.hidden = false; }
  else b.hidden = true;
}

/* -------- Joueurs en ligne (vus dans les 70 dernières secondes, triés par le serveur) -------- */
async function refreshPlayers() {
  const players = await onlinePlayers();
  const me = currentUser ? currentUser.id : null;
  $('playersList').replaceChildren(...players.map(p => {
    const item = document.createElement('div');
    item.className = 'item';
    item.innerHTML = '<span><span class="dot"></span><a href="#' + playerPath(p.id) + '">' + esc(p.pseudo) + '</a>' +
      (p.id === me ? ' <span class="small">' + tx('(toi)') + '</span>' : '') + '</span>' +
      (p.id === me ? '' : '<span class="actions"><a class="btn" href="#/jouer/en-ligne/' + encodeURIComponent(p.pseudo) + '">' + tx('Défier') + '</a>' +
        '<a class="btn" href="#' + dmPath(p.pseudo) + '">' + tx('Écrire') + '</a></span>');
    return item;
  }));
  $('playersEmpty').hidden = players.some(p => p.id !== me);
}
setInterval(() => { if (inClub('joueurs') && !document.hidden) refreshPlayers(); }, 5000);
