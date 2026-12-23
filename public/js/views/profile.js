'use strict';
/* ============================================================
   COMPTE — menu sous l'avatar de la barre (Mon profil, Créer un compte, Administration, Déconnexion ; son
   ouverture est dans core/menu.js) et
   page « Mon profil » (#/profil). Leur contenu vient de refreshProfileUI() (auth.js) ; le bilan des
   parties est relu à l'ouverture de la page.
============================================================ */
defineRoute('profil', async () => {
  showView('profile');
  if (!currentUser) return;
  const id = currentUser.id;
  try {
    const { user } = await api('auth', 'me');
    if (user && currentUser && user.id === id) { currentUser = user; refreshProfileUI(); }
  } catch (e) { /* le bilan déjà reçu reste affiché */ }
  showRatingCurve(id);
});

/* Courbe Elo : n'apparaît que pour un compte inscrit ayant joué au moins une partie classée. */
async function showRatingCurve(id) {
  $('profileElo').hidden = true;
  if (!isRegistered()) return;
  try {
    const { history } = await api('auth', 'ratingHistory', { id });
    if (!currentUser || currentUser.id !== id) return;
    if (!history.points.length) {
      $('profileEloNote').textContent = 'Ta courbe Elo apparaîtra après ta première partie en ligne classée.';
      $('profileEloChart').replaceChildren();
    } else {
      const last = history.points[history.points.length - 1];
      $('profileEloNote').textContent = 'Évolution du classement sur tes ' + history.points.length + ' dernières parties classées : '
        + history.start + ' → ' + last.rating + '.';
      $('profileEloChart').innerHTML = ratingChartSvg(history);
    }
    $('profileElo').hidden = false;
  } catch (e) { /* pas de courbe : le reste du profil s'affiche */ }
}

$('menuRegister').addEventListener('click', () => openAuth('register'));

/* -------- Présentation et avatar : modifiables par tout compte connecté -------- */
$('profileEditSave').addEventListener('click', async () => {
  const msg = $('profileEditMsg');
  msg.textContent = '';
  try {
    const { user } = await api('auth', 'updateProfile', {
      bio: $('profileBio').value.trim(),
      avatarUrl: $('profileAvatarUrl').value.trim(),
    });
    if (currentUser) { currentUser = user; refreshProfileUI(); }
    msg.textContent = 'Profil mis à jour.';
  } catch (e) {
    msg.textContent = e.message;
  }
});
