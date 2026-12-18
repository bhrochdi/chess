'use strict';
/* ============================================================
   CLASSEMENT (#/classement) — les 50 meilleurs comptes par classement Elo, publics (api/auth.php: leaderboard).
============================================================ */
defineRoute('classement', async () => {
  showView('leaderboard');
  const box = $('leaderboardList');
  box.innerHTML = '';
  try {
    const { users } = await api('auth', 'leaderboard');
    box.innerHTML = users.map((u, i) =>
      '<div class="item"><span class="small"><strong>' + (i + 1) + '.</strong> ' + esc(u.pseudo) +
      (u.role === 'admin' ? ' <span class="role-badge">ADMIN</span>' : '') +
      (u.role === 'moderator' ? ' <span class="role-badge">MODÉRATEUR</span>' : '') +
      '</span><strong>' + u.rating + '</strong></div>').join('');
  } catch (e) {
    box.textContent = e.message;
  }
});
