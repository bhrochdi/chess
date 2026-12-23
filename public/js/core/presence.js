'use strict';

/* Présence : un battement toutes les 25 s ; le serveur garde l'heure de dernière visite. Le nombre de joueurs
   en ligne, dans la barre, est relu au même rythme, et chaque fois qu'une page lit la liste des joueurs. */
async function heartbeat() {
  if (!currentUser) return;
  const account = currentUser;
  try { await api('auth', 'heartbeat'); } catch (e) {
    // Après expiration ou révocation, ne pas laisser d’écrans privés dans la page.
    if (e.status === 403 && currentUser === account && !account.banned) location.reload();
  }
}
setInterval(() => {
  heartbeat();
  if (!document.hidden) onlinePlayers();
}, 25000);

/* Pseudos vus dans les 70 dernières secondes, triés par le serveur. */
async function onlinePlayers() {
  let players;
  try { players = (await api('auth', 'online')).players.map(p => p.pseudo); } catch (e) { return []; }
  renderOnlineCount(players.length);
  return players;
}

function renderOnlineCount(n) {
  $('topOnline').hidden = !currentUser;      // un visiteur n'a que faire d'un compteur
  $('topOnlineCount').textContent = n;
  $('topOnline').title = n + (n > 1 ? ' joueurs en ligne' : ' joueur en ligne');
}
