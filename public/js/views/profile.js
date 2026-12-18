'use strict';
/* ============================================================
   COMPTE — menu sous l'avatar de la barre (Mon profil, Créer un compte, Administration, Déconnexion) et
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
});

function openAccountMenu() {
  $('accountMenu').hidden = false;
  $('accountBtn').setAttribute('aria-expanded', 'true');
}

/* focusButton : le focus revient au bouton du compte (fermeture au clavier). */
function closeAccountMenu(focusButton) {
  if ($('accountMenu').hidden) return;
  $('accountMenu').hidden = true;
  $('accountBtn').setAttribute('aria-expanded', 'false');
  if (focusButton) $('accountBtn').focus();
}

$('accountBtn').addEventListener('click', () => {
  if ($('accountMenu').hidden) openAccountMenu();
  else closeAccountMenu();
});
/* Le menu se referme sur un choix, un clic ailleurs, Échap, le focus qui en sort au clavier, et à chaque
   changement de page. */
document.addEventListener('click', e => {
  if (!$('accountMenu').hidden && (!$('topUser').contains(e.target) || e.target.closest('.menu-item'))) closeAccountMenu();
});
document.addEventListener('keydown', e => {
  if (e.key === 'Escape' && !$('accountMenu').hidden) closeAccountMenu(true);
});
/* Sans élément d'arrivée (clic de Safari sur un bouton, focus parti hors de la page), focusout ne dit rien :
   la perte de focus de la fenêtre couvre le second cas. */
$('topUser').addEventListener('focusout', e => {
  if (e.relatedTarget && !$('topUser').contains(e.relatedTarget)) closeAccountMenu();
});
window.addEventListener('blur', () => closeAccountMenu());
window.addEventListener('hashchange', () => closeAccountMenu());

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
