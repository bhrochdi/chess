'use strict';
/* ============================================================
   CLUB — salons (#/club/salons), messages privés (#/club/messages/<pseudo>) et joueurs en ligne
   (#/club/joueurs). Salons et messages ont leur fichier (salon.js, messages.js) ; celui-ci tient les
   sous-onglets, la pastille de l'onglet Club et la liste des joueurs en ligne.
============================================================ */
const CLUB_TABS = { salons: 'Salons', messages: 'Messages', joueurs: 'Joueurs en ligne' };
/* clubTab et inClub (sous-onglet affiché) vivent dans core/navigation.js : salon.js et messages.js les lisent
   dans des minuteries, avant même que ce fichier, chargé après eux, soit exécuté. */

/* #/club seul rouvre le dernier sous-onglet. */
defineRoute('club', ([tab, peer]) => {
  if (!CLUB_TABS[tab]) { go('/club/' + clubTab, true); return; }
  clubTab = tab;
  showView('club', CLUB_TABS[tab]);
  document.querySelectorAll('.subnav a').forEach(a => {
    const on = a.dataset.club === tab;
    a.classList.toggle('active', on);
    if (on) a.setAttribute('aria-current', 'page');
    else a.removeAttribute('aria-current');
  });
  for (const t of Object.keys(CLUB_TABS)) $('club-' + t).hidden = t !== tab;
  if (tab === 'salons') { updateSalonBadge(0); refreshSalon(); }
  else if (tab === 'messages') showMessages(peer);
  else refreshPlayers();
  renderClubBadge();
  rememberClubPath();
});

/* L'onglet Club de la barre ramène à la page du club quittée en dernier (sous-onglet, conversation). */
function rememberClubPath() {
  if (currentView === 'club') document.querySelector('.mainnav a[data-nav="club"]').setAttribute('href', location.hash);
}

/* Pastille de l'onglet Club : somme de celles des sous-onglets (salon, messages privés). */
function renderClubBadge() {
  const n = salonUnread + dmUnread;
  const b = $('clubBadge');
  if (n > 0) { b.textContent = n > 9 ? '9+' : n; b.hidden = false; }
  else b.hidden = true;
}

/* -------- Joueurs en ligne (vus dans les 70 dernières secondes, triés par le serveur) -------- */
async function refreshPlayers() {
  const players = await onlinePlayers();
  const box = $('playersList');
  box.innerHTML = '';
  for (const p of players) {
    const item = document.createElement('div');
    item.className = 'item';
    item.innerHTML = '<span><span class="dot"></span>' + esc(p) + (p === pseudo ? ' <span class="small">(moi)</span>' : '') + '</span>';
    if (p !== pseudo && pseudo) {
      const b = document.createElement('button');
      b.innerHTML = '<svg class="ic" viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" ' +
        'stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><rect width="20" height="16" x="2" y="4" rx="2"/>' +
        '<path d="m22 7-8.97 5.7a1.94 1.94 0 0 1-2.06 0L2 7"/></svg> Message';
      b.title = 'Message privé à ' + p;
      b.addEventListener('click', () => go(dmPath(p)));
      item.appendChild(b);
    }
    box.appendChild(item);
  }
  $('playersCount').textContent = players.length ? '(' + players.length + ')' : '';
}
setInterval(() => { if (inClub('joueurs') && !document.hidden) refreshPlayers(); }, 5000);
