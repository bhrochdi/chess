'use strict';
/* ============================================================
   COMPTES — connexion, inscription, invités (api/auth.php)
   Le serveur décide : hachage, sessions, suspension, rôle, statistiques.
============================================================ */
let pseudo = null;
let currentUser = null;     // compte connecté tel que le serveur le décrit (invité compris)
let authMode = 'login';     // 'login' | 'register' | 'forgot' (demander un lien) | 'reset' (lien reçu)
                            // | 'googleNew' (choisir un pseudo) | 'googleLink' (donner le mot de passe du compte)
let googleReady = false;    // le serveur propose la connexion avec Google (réponse de « me »)
let googleHold = null;      // { token, email } : retour de Google à compléter ; oublié si la fenêtre se ferme
let resetToken = null;      // jeton du lien « mot de passe oublié » ; oublié si la fenêtre se ferme
let pendingIntent = null;   // action à reprendre une fois le compte ouvert (intent.js) ; oubliée si la fenêtre se ferme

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
  const role = admin ? ' <span class="role-badge">ADMIN</span>' : moderator ? ' <span class="role-badge">' + tx('MODÉRATEUR') + '</span>' : '';
  $('btnLogoutAll').hidden = !registered;
  $('topUser').hidden = !currentUser;
  $('btnAuth').hidden = !!currentUser;
  if (!currentUser) $('topOnline').hidden = true;
  renderTurnAlertButton();
  if (currentUser) {
    $('topAvatar').textContent = initialsOf(pseudo);
    $('topPseudo').textContent = pseudo;
    $('menuName').textContent = pseudo;
    $('menuSub').innerHTML = (registered ? esc(currentUser.email || '') : tx('Invité')) + role;
    $('menuAdmin').hidden = !admin;
    $('menuRegister').hidden = registered;
  } else {
    closeAccountMenu();
  }
  /* Adresse non confirmée : le serveur le dit (emailPending), le bandeau ne fait que l'afficher. */
  $('emailBanner').hidden = !(registered && currentUser.emailPending);
  renderAccount();
  refreshOwnProfile();
  refreshAcademySummary();
}

/* Vrai si un compte (inscrit ou invité) est connecté ; sinon ouvre la fenêtre de connexion, qui dit pourquoi et
   reprend l'action ensuite. */
function requirePseudo(intent) {
  if (!currentUser) { openAuth('login', intent); return false; }
  if (currentUser.banned) { notifyClub(tx('Ton compte est suspendu par l’administration.')); return false; }
  return true;
}

/* Même chose pour une action réservée aux comptes inscrits : la fenêtre s'ouvre sur la création de compte. */
function requireAccount(intent) {
  if (!isRegistered()) { openAuth('register', intent); return false; }
  return requirePseudo(intent);
}

/* Fenêtre de connexion, de création de compte ou de mot de passe oublié (authMode). */
function openAuth(mode = 'login', intent = null) {
  pendingIntent = intent;
  setAuthMode(mode);
  $('authOverlay').classList.add('show');
  /* Focus sur le premier champ, sauf si un champ de la fenêtre l'a déjà : la saisie en cours partirait sinon
     dans le pseudo. */
  setTimeout(() => {
    const active = document.activeElement;
    if ($('authOverlay').classList.contains('show') && !(active && active.tagName === 'INPUT' && $('authOverlay').contains(active))) {
      focusAuth();
    }
  }, 60);
}
const focusAuth = () => $(authMode === 'reset' || authMode === 'googleLink' ? 'authPass' : 'authPseudo').focus();

function setAuthMode(m) {
  authMode = m;
  const register = m === 'register', login = m === 'login', forgot = m === 'forgot', reset = m === 'reset';
  const googleNew = m === 'googleNew', googleLink = m === 'googleLink';
  const words = authWords(m, pendingIntent, googleHold ? googleHold.email : '');
  $('authTitle').textContent = words.title;
  $('authReason').hidden = !words.reason;
  $('authReasonText').textContent = words.reason;
  $('authGoogle').hidden = !googleReady || !(login || register);
  $('authPass').autocomplete = login || googleLink ? 'current-password' : 'new-password';
  $('fPseudo').hidden = reset || googleLink;
  $('fPass').hidden = forgot || googleNew;
  $('fEmail').hidden = !register;
  $('authPseudoHint').hidden = !(register || googleNew);
  $('authPassHint').hidden = login || googleLink;
  $('authPseudoLabel').textContent = register || googleNew ? tx('Pseudo') : tx('Pseudo ou e-mail');
  $('authPassLabel').textContent = reset ? tx('Nouveau mot de passe') : tx('Mot de passe');
  $('authSubmit').textContent = register || googleNew ? tx('Créer mon compte') : googleLink ? tx('Relier et me connecter') : forgot ? tx('Recevoir le lien') : reset ? tx('Enregistrer et me connecter') : tx('Se connecter');
  $('tabLogin').hidden = login || reset || googleNew || googleLink;
  $('tabLogin').textContent = forgot ? tx('Revenir à la connexion') : tx('J’ai déjà un compte');
  $('tabRegister').hidden = !login;
  $('authForgot').hidden = register || forgot || googleNew;
  $('authForgot').textContent = reset ? tx('Demander un autre lien') : tx('Mot de passe oublié ?');
  /* Déjà invité, ou action réservée aux inscrits : entrer en invité ne mènerait à rien. */
  $('authGuest').hidden = !(login || register) || !!currentUser || !guestIsEnough(pendingIntent);
  $('authMsg').textContent = '';
}
/* D'un formulaire à l'autre, le bouton cliqué disparaît : le focus va au premier champ. */
for (const [id, mode] of [['tabLogin', 'login'], ['tabRegister', 'register'], ['authForgot', 'forgot']]) {
  $(id).addEventListener('click', () => { setAuthMode(mode); focusAuth(); });
}
$('btnAuth').addEventListener('click', () => openAuth());
/* Invité connecté : son bouton ouvre la création de compte ; sinon, la connexion. */
$('profileAuth').addEventListener('click', () => openAuth(currentUser ? 'register' : 'login'));
$('authClose').addEventListener('click', closeAuth);
function closeAuth() {
  $('authOverlay').classList.remove('show');
  pendingIntent = resetToken = googleHold = null;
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
    if (authMode === 'forgot') {
      await api('auth', 'requestPasswordReset', { identifiant: $('authPseudo').value.trim(), lang });
      /* Le serveur ne dit pas si le compte existe : la phrase non plus. */
      msg.textContent = tx('Si un compte correspond, un lien part à son adresse e-mail. Il sert une fois, pendant une heure. Rien reçu ? Regarde dans les courriers indésirables.');
      return;
    }
    if (authMode === 'reset') {
      finishLogin((await api('auth', 'resetPassword', { token: resetToken, password: pass })).user);
      notifyClub(tx('Mot de passe changé. Tes autres appareils sont déconnectés.'));
      return;
    }
    if (authMode === 'googleNew' || authMode === 'googleLink') {
      const { token } = googleHold;
      finishLogin((authMode === 'googleNew'
        ? await api('auth', 'googleSignUp', { token, pseudo: $('authPseudo').value.trim() })
        : await api('auth', 'googleLink', { token, password: pass })).user);
      return;
    }
    const r = authMode === 'register'
      ? await api('auth', 'register', { pseudo: $('authPseudo').value.trim(), email: $('authEmail').value.trim(), password: pass, lang })
      : await api('auth', 'login', { identifiant: $('authPseudo').value.trim(), password: pass });
    finishLogin(r.user);
    if (authMode === 'register' && r.user.emailPending) {
      $('emailBannerText').textContent = tx('Un e-mail de confirmation a été envoyé à {0}. Ouvre le lien qu’il contient pour écrire en privé et t’inscrire aux tournois.', r.user.email);
    }
  } catch (e) {
    msg.textContent = e.message;
  }
}
$('authForm').addEventListener('submit', e => { e.preventDefault(); authSubmitAction(); });

/* #/mot-de-passe/<jeton>, le lien reçu par e-mail ; sans jeton, la demande de lien. L'adresse est nettoyée aussitôt :
   ni Retour ni un rechargement ne doivent ramener le jeton. */
defineRoute('mot-de-passe', ([token]) => {
  go(DEFAULT_PATH, true);
  openAuth(token ? 'reset' : 'forgot');
  resetToken = token || null;
});

/* -------- Compte Google : api/google.php mène chez Google, qui ramène à #/google/<issue> -------- */
const GOOGLE_RETURN_KEY = 'lecercle.retour';   // page quittée, le temps de l'aller-retour (sessionStorage)

$('btnGoogle').href = '/api/google.php?debut=1&lang=' + lang;
$('btnGoogle').addEventListener('click', () => {
  try { sessionStorage.setItem(GOOGLE_RETURN_KEY, location.hash.slice(1)); } catch (e) { /* retour à l'accueil */ }
});

function pageBeforeGoogle() {
  let path = null;
  try {
    path = sessionStorage.getItem(GOOGLE_RETURN_KEY);
    sessionStorage.removeItem(GOOGLE_RETURN_KEY);
  } catch (e) { /* retour à l'accueil */ }
  return path && routes.has(path.split('/')[1]) && !/^\/(google|mot-de-passe)/.test(path) ? path : DEFAULT_PATH;
}

const GOOGLE_NOTES = {
  annule: tx('Connexion avec Google annulée.'),
  suspendu: tx('Ton compte est suspendu par l’administration.'),
  autre: tx('Ce compte est déjà relié à un autre compte Google.')
};

/* « ok » : connecté. Un jeton : il manque un pseudo ou un mot de passe. Sinon, ce qui a empêché la connexion. */
defineRoute('google', async ([outcome]) => {
  go(pageBeforeGoogle(), true);
  if (outcome === 'ok') return;
  if (!/^[0-9a-f]{48}$/.test(outcome || '')) {
    notifyClub(GOOGLE_NOTES[outcome] || tx('La connexion avec Google n’a pas abouti. Réessaie, ou utilise ton mot de passe.'));
    return;
  }
  try {
    const { pending } = await api('auth', 'googlePending', { token: outcome });
    googleHold = { token: outcome, email: pending.email };
    openAuth(pending.exists ? 'googleLink' : 'googleNew');
  } catch (e) {
    notifyClub(e.message);
  }
});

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
    const r = await api('auth', 'resendConfirmation', { lang });
    text.textContent = r.sent
      ? tx('E-mail envoyé à {0}. Pense à regarder dans les courriers indésirables.', currentUser.email)
      : tx('L’e-mail n’a pas pu être envoyé pour le moment. Réessaie dans quelques minutes.');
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
    notifyClub(tx('Adresse e-mail confirmée. Merci !'));
  } catch (e) {
    notifyClub(e.message);
  }
}

/* -------- Déconnexion -------- */
$('btnLogout').addEventListener('click', async () => {
  try { await api('auth', 'logout'); } catch (e) { notifyClub(tx('Déconnexion non confirmée. Réessaie.')); return; }
  finishLogout();
});

$('btnLogoutAll').addEventListener('click', async () => {
  closeAccountMenu();
  if (!await askConfirm(tx('Déconnecter tous mes appareils ?'), tx('Tu devras te reconnecter sur chaque appareil, celui-ci compris.'))) return;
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
    googleReady = !!r.google;
    if (r.user) { currentUser = r.user; pseudo = r.user.pseudo; }
  } catch (e) { /* serveur injoignable : reste déconnecté */ }
  refreshProfileUI();
}
