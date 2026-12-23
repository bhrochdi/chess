'use strict';
/* ============================================================
   CLASSEMENT (#/classement) — les 50 meilleurs comptes par classement Elo, publics (api/auth.php: leaderboard).
   Chaque nom mène au profil du joueur.
============================================================ */
defineRoute('classement', async () => {
  showView('leaderboard');
  $('leaderboardError').textContent = '';
  let users;
  try { users = (await api('auth', 'leaderboard')).users; } catch (e) { $('leaderboardError').textContent = e.message; return; }
  /* Tout le monde à égalité et sans partie : un classement ne dirait rien, une invitation oui. */
  const started = users.some(u => u.stats.w + u.stats.d + u.stats.l > 0);
  $('leaderboardEmpty').hidden = started;
  $('leaderboardTable').hidden = !started;
  $('leaderboardList').innerHTML = users.map((u, i) =>
    '<tr' + (currentUser && u.id === currentUser.id ? ' class="me"' : '') + '><td>' + (i + 1) + '</td><td><a href="#' + playerPath(u.id) + '">' +
    '<span class="initials" aria-hidden="true">' + esc(initialsOf(u.pseudo)) + '</span><span>' + esc(u.pseudo) + roleBadge(u) + '</span></a></td><td>' + u.rating +
    '</td><td>' + (u.stats.w + u.stats.d + u.stats.l) + '</td></tr>').join('');
});
