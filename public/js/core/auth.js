'use strict';
/* ============================================================
   COMPTES — connexion, inscription, invités (api/auth.php)
   Le serveur décide : hachage, sessions, suspension, rôle, statistiques.
============================================================ */
let pseudo = null;
let currentUser = null;     // compte connecté tel que le serveur le décrit (invité compris)
let authMode = 'login';     // 'login' | 'register'
let pendingIntent = null;   // action à reprendre une fois le compte ouvert (intent.js) ; oubliée si la fenêtre se ferme

/* Bilan des parties en ligne terminées : trois compteurs et une barre empilée proportionnelle
   (victoires, nulles, défaites). Sans partie, la barre reste vide. */
function renderProfileStats(s) {
  $('statW').textContent = s.w;
  $('statD').textContent = s.d;
  $('statL').textContent = s.l;
  $('barW').style.flexGrow = s.w;
  $('barD').style.flexGrow = s.d;
  $('barL').style.flexGrow = s.l;
}

/* Initiales de l'avatar : la première lettre du pseudo, puis sa première majuscule suivante, ou sa deuxième
   lettre (« DuelBlanc » → DB, « Alice » → AL). */
function initialsOf(name) {
  const rest = name.slice(1);
  const second = (rest.match(/[A-Z]/) || [rest.charAt(0)])[0];
  return (name.charAt(0) + second).toUpperCase();
}

/* Compte inscrit : ni visiteur sans session, ni invité. */
const isRegistered = () => !!currentUser && currentUser.provider !== 'guest';

/* Tout ce qui dépend du compte connecté : la barre (avatar et menu, ou bouton de connexion) et la page
   « Mon profil ». */
function refreshProfileUI() {
  const registered = isRegistered();
  const admin = !!currentUser && !currentUser.banned && currentUser.role === 'admin';
  const moderator = !!currentUser && !currentUser.banned && currentUser.role === 'moderator';
  if (!admin) {
    $('menuAdmin').hidden = true;
    $('menuSub').replaceChildren();
    $('menuName').textContent = '';
    $('adminPanels').style.display = 'none';
    for (const id of ['admUsers', 'admLog', 'admStats', 'securityList', 'securityStats', 'audienceBars']) {
      $(id).replaceChildren();
    }
    clearSecurity();
  }
  const role = admin ? ' <span class="role-badge">ADMIN</span>' : moderator ? ' <span class="role-badge">MODÉRATEUR</span>' : '';
  $('btnLogoutAll').hidden = !registered;
  $('topUser').hidden = !currentUser;
  $('btnAuth').hidden = !!currentUser;
  if (!currentUser) $('topOnline').hidden = true;
  renderTurnAlertButton();
  if (currentUser) {
    $('topAvatar').textContent = initialsOf(pseudo);
    $('topPseudo').textContent = pseudo;
    $('menuName').textContent = pseudo;
    $('menuSub').innerHTML = (registered ? esc(currentUser.email || '') : 'Invité') + role;
    $('menuAdmin').hidden = !admin;
    $('menuRegister').hidden = registered;
  } else {
    closeAccountMenu();
  }
  /* Adresse non confirmée : le serveur le dit (emailPending), le bandeau ne fait que l'afficher. */
  $('emailBanner').hidden = !(registered && currentUser.emailPending);
  $('profileStats').hidden = !registered;
  $('profileAuth').hidden = registered;
  $('profileRating').hidden = !registered;
  if (registered) $('profileRatingN').textContent = currentUser.rating;
  /* Présentation et avatar : modifiables par tout compte connecté, invité compris. */
  $('profileEdit').hidden = !currentUser;
  if (currentUser) {
    $('profileBio').value = currentUser.bio || '';
    $('profileAvatarUrl').value = currentUser.avatarUrl || '';
    $('profileAvatarPreview').hidden = !currentUser.avatarUrl;
    if (currentUser.avatarUrl) $('profileAvatarPreview').src = currentUser.avatarUrl;
    $('profileEditMsg').textContent = '';
  }
  if (registered) {
    $('profileLine').innerHTML = 'Connecté : <strong class="pseudo-tag">' + esc(pseudo) + '</strong>' + role + ' ' +
      '<span class="small">(' + esc(currentUser.email || '—') + ')</span>';
    renderProfileStats(currentUser.stats || { w: 0, l: 0, d: 0 });
  } else if (currentUser) {
    $('profileLine').innerHTML = 'Invité : <strong class="pseudo-tag">' + esc(pseudo) + '</strong> ' +
      '<span class="small">(crée un compte pour conserver tes statistiques)</span>';
    $('profileAuth').textContent = 'Créer un compte';
  } else {
    $('profileLine').textContent = 'Connecte-toi pour accéder aux fonctions en ligne.';
    $('profileAuth').textContent = 'Connexion / Créer un compte';
  }
  refreshAcademySummary();
}

/* Vrai si un compte (inscrit ou invité) est connecté ; sinon ouvre la fenêtre de connexion, qui dit pourquoi et
   reprend l'action ensuite. */
function requirePseudo(intent) {
  if (!currentUser) { openAuth('login', intent); return false; }
  if (currentUser.banned) { notifyClub('Ton compte est suspendu par l’administration.'); return false; }
  return true;
}

/* Même chose pour une action réservée aux comptes inscrits : la fenêtre s'ouvre sur la création de compte. */
function requireAccount(intent) {
  if (!isRegistered()) { openAuth('register', intent); return false; }
  return requirePseudo(intent);
}

/* Fenêtre de connexion ou de création de compte : mode vaut 'login' ou 'register'. */
function openAuth(mode = 'login', intent = null) {
  pendingIntent = intent;
  setAuthMode(mode);
  $('authOverlay').classList.add('show');
  /* Focus sur le premier champ, sauf si un champ de la fenêtre l'a déjà : la saisie en cours partirait sinon
     dans le pseudo. */
  setTimeout(() => {
    const active = document.activeElement;
    if ($('authOverlay').classList.contains('show') && !(active && active.tagName === 'INPUT' && $('authOverlay').contains(active))) {
      $('authPseudo').focus();
    }
  }, 60);
}

function setAuthMode(m) {
  authMode = m;
  const register = m === 'register';
  const words = authWords(m, pendingIntent);
  $('authTitle').textContent = words.title;
  $('authReason').hidden = !words.reason;
  $('authReasonText').textContent = words.reason;
  $('authPass').autocomplete = register ? 'new-password' : 'current-password';
  $('fEmail').hidden = $('authPseudoHint').hidden = $('authPassHint').hidden = !register;
  $('authPseudoLabel').textContent = register ? 'Pseudo' : 'Pseudo ou e-mail';
  $('authSubmit').textContent = register ? 'Créer mon compte' : 'Se connecter';
  $('tabLogin').hidden = !register;
  $('tabRegister').hidden = register;
  /* Déjà invité, ou action réservée aux inscrits : entrer en invité ne mènerait à rien. */
  $('authGuest').hidden = !!currentUser || !guestIsEnough(pendingIntent);
  $('authMsg').textContent = '';
}
/* D'un formulaire à l'autre, le bouton cliqué disparaît : le focus va au premier champ. */
$('tabLogin').addEventListener('click', () => { setAuthMode('login'); $('authPseudo').focus(); });
$('tabRegister').addEventListener('click', () => { setAuthMode('register'); $('authPseudo').focus(); });
$('btnAuth').addEventListener('click', () => openAuth());
/* Invité connecté : son bouton ouvre la création de compte ; sinon, la connexion. */
$('profileAuth').addEventListener('click', () => openAuth(currentUser ? 'register' : 'login'));
$('authClose').addEventListener('click', closeAuth);
function closeAuth() {
  $('authOverlay').classList.remove('show');
  pendingIntent = null;
}

function finishLogin(user) {
  const intent = pendingIntent;
  currentUser = user;
  pseudo = user.pseudo;
  closeAuth();
  $('authPass').value = '';
  refreshProfileUI();
  heartbeat();
  onlinePlayers();
  LG = null;                // partie d'un autre compte (invité qui se connecte)
  resetMessages();          // conversations d'un autre compte
  refreshThreads();
  route(true);              // la vue affichée se relit pour ce compte
  if (intentResumes(intent, user)) intent.run();
}

async function authSubmitAction() {
  const msg = $('authMsg');
  msg.textContent = '';
  const pass = $('authPass').value;
  try {
    const r = authMode === 'register'
      ? await api('auth', 'register', { pseudo: $('authPseudo').value.trim(), email: $('authEmail').value.trim(), password: pass })
      : await api('auth', 'login', { identifiant: $('authPseudo').value.trim(), password: pass });
    finishLogin(r.user);
    if (authMode === 'register' && r.user.emailPending) {
      $('emailBannerText').textContent = 'Un e-mail de confirmation a été envoyé à ' + r.user.email + '. Ouvre le lien qu’il contient pour écrire en privé et t’inscrire aux tournois.';
    }
  } catch (e) {
    msg.textContent = e.message;
  }
}
$('authForm').addEventListener('submit', e => { e.preventDefault(); authSubmitAction(); });

/* -------- Invité : un vrai compte serveur, sans e-mail ni mot de passe -------- */
$('authGuest').addEventListener('click', async () => {
  const chosen = $('authPseudo').value.trim();
  try {
    finishLogin((await api('auth', 'guest', chosen ? { pseudo: chosen } : {})).user);
  } catch (e) {
    $('authMsg').textContent = e.message;
  }
});
/* Jouer sans rien demander : un visiteur devient invité, le serveur choisit le pseudo (Invite_…). Vrai si un
   compte peut jouer ; sinon le motif est affiché. */
async function ensurePlayer() {
  if (currentUser) return requirePseudo();
  try {
    finishLogin((await api('auth', 'guest', {})).user);
    return true;
  } catch (e) {
    notifyClub(e.message);
    return false;
  }
}

/* -------- Confirmation de l'adresse e-mail -------- */
$('emailResend').addEventListener('click', async () => {
  const text = $('emailBannerText');
  $('emailResend').disabled = true;
  try {
    const r = await api('auth', 'resendConfirmation');
    text.textContent = r.sent
      ? 'E-mail envoyé à ' + currentUser.email + '. Pense à regarder dans les courriers indésirables.'
      : 'L’e-mail n’a pas pu être envoyé pour le moment. Réessaie dans quelques minutes.';
  } catch (e) {
    text.textContent = e.message;
    /* Déjà confirmée (dans un autre onglet) : le serveur est la référence, on relit le compte. */
    if (e.status === 409) { await loadSession(); }
  } finally {
    $('emailResend').disabled = false;
  }
});

/* Le lien de l'e-mail rouvre le site avec « ?confirmer=<jeton> » : le jeton part au serveur, qui décide, puis
   l'adresse est nettoyée pour qu'un rechargement ne rejoue pas le lien. Appelé au démarrage (main.js). */
async function confirmEmailFromLink() {
  const params = new URLSearchParams(location.search);
  const token = params.get('confirmer');
  if (token === null) return;
  params.delete('confirmer');
  const rest = params.toString();
  history.replaceState(null, '', location.pathname + (rest ? '?' + rest : '') + location.hash);
  try {
    await api('auth', 'confirmEmail', { token });
    await loadSession();   /* ce navigateur est peut-être connecté au même compte : le bandeau disparaît */
    notifyClub('Adresse e-mail confirmée. Merci !');
  } catch (e) {
    notifyClub(e.message);
  }
}

/* -------- Déconnexion -------- */
$('btnLogout').addEventListener('click', async () => {
  try { await api('auth', 'logout'); } catch (e) { notifyClub('Déconnexion non confirmée. Réessaie.'); return; }
  finishLogout();
});

$('btnLogoutAll').addEventListener('click', async () => {
  closeAccountMenu();
  if (!await askConfirm('Déconnecter tous mes appareils ?', 'Tu devras te reconnecter sur chaque appareil, celui-ci compris.')) return;
  try { await api('security', 'logoutAll'); } catch (e) { notifyClub(e.message); return; }
  finishLogout();
});

function finishLogout() {
  pseudo = null;
  currentUser = null;
  LG = null;
  renderLocal();
  resetMessages();
  refreshProfileUI();
  go(DEFAULT_PATH);
}

/* -------- Session (reconnexion automatique) -------- */
async function loadSession() {
  try {
    const r = await api('auth', 'me');
    if (r.user) { currentUser = r.user; pseudo = r.user.pseudo; }
  } catch (e) { /* serveur injoignable : reste déconnecté */ }
  refreshProfileUI();
}
