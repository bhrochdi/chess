'use strict';
/* ============================================================
   CLASSEMENT (#/classement) — les 50 meilleurs comptes par classement Elo, publics (api/auth.php: leaderboard).
   Chaque ligne mène au profil du joueur.
============================================================ */
defineRoute('classement', async () => {
  showView('leaderboard');
  const box = $('leaderboardList');
  box.innerHTML = '';
  try {
    const { users } = await api('auth', 'leaderboard');
    box.innerHTML = users.map((u, i) =>
      '<a class="item' + (currentUser && u.id === currentUser.id ? ' me' : '') + '" href="#' + playerPath(u.id) + '"><span><span class="rank">' + (i + 1) + '</span> <strong>' + esc(u.pseudo) + '</strong>' +
      roleBadge(u) + '</span><strong class="elo">' + u.rating + '</strong></a>').join('');
  } catch (e) {
    box.textContent = e.message;
  }
});
