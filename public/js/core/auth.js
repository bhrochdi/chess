'use strict';
/* ============================================================
   COMPTES — connexion, inscription, invités (api/auth.php)
   Le serveur décide : hachage, sessions, suspension, rôle, statistiques.
============================================================ */
let pseudo = null;
let currentUser = null;     // compte connecté tel que le serveur le décrit (invité compris)
let authMode = 'login';     // 'login' | 'register'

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

function refreshProfileUI() {
  const registered = !!currentUser && currentUser.provider !== 'guest';
  $('profileStats').hidden = !registered;
  if (registered) {
    const s = currentUser.stats || { w: 0, l: 0, d: 0 };
    const role = currentUser.role === 'admin' ? ' <span class="role-badge">ADMIN</span>' : '';
    $('profileLine').innerHTML = 'Connecté : <strong class="pseudo-tag">' + esc(pseudo) + '</strong>' + role + ' ' +
      '<span class="small">(' + esc(currentUser.email || '—') + ')</span>';
    renderProfileStats(s);
    $('btnAuth').style.display = 'none';
    $('btnLogout').style.display = '';
  } else if (currentUser) {
    $('profileLine').innerHTML = 'Invité : <strong class="pseudo-tag">' + esc(pseudo) + '</strong> ' +
      '<span class="small">(crée un compte pour conserver tes statistiques)</span>';
    $('btnAuth').style.display = '';
    $('btnAuth').textContent = 'Créer un compte / Connexion';
    $('btnLogout').style.display = '';
  } else {
    $('profileLine').textContent = 'Connecte-toi pour accéder aux fonctions en ligne.';
    $('btnAuth').style.display = '';
    $('btnAuth').textContent = 'Connexion / Créer un compte';
    $('btnLogout').style.display = 'none';
  }
  $('navAdmin').style.display = (currentUser && currentUser.role === 'admin') ? '' : 'none';
}

/* Vrai si un compte (inscrit ou invité) est connecté ; sinon ouvre la fenêtre de connexion. */
function requirePseudo() {
  if (!currentUser) { openAuth(); return false; }
  if (currentUser.banned) { alert('Ton compte est suspendu par l’administration.'); return false; }
  return true;
}

function openAuth() {
  setAuthMode('login');
  $('authOverlay').classList.add('show');
  /* Focus sur le premier champ, sauf si un champ de la fenêtre l'a déjà : la saisie en cours partirait sinon
     dans le pseudo. */
  setTimeout(() => {
    const active = document.activeElement;
    if (!(active && active.tagName === 'INPUT' && $('authOverlay').contains(active))) $('authPseudo').focus();
  }, 60);
}

function setAuthMode(m) {
  authMode = m;
  $('tabLogin').classList.toggle('active', m === 'login');
  $('tabRegister').classList.toggle('active', m === 'register');
  $('fEmail').style.display = m === 'register' ? '' : 'none';
  $('authPseudoLabel').textContent = m === 'register' ? 'Pseudo (2–16 car. : lettres, chiffres, - _)' : 'Pseudo ou e-mail';
  $('authSubmit').textContent = m === 'register' ? 'Créer mon compte' : 'Se connecter';
  $('authMsg').textContent = '';
}
$('tabLogin').addEventListener('click', () => setAuthMode('login'));
$('tabRegister').addEventListener('click', () => setAuthMode('register'));
$('btnAuth').addEventListener('click', openAuth);
$('authClose').addEventListener('click', () => $('authOverlay').classList.remove('show'));

function finishLogin(user) {
  currentUser = user;
  pseudo = user.pseudo;
  $('authOverlay').classList.remove('show');
  $('authPass').value = '';
  refreshProfileUI();
  heartbeat();
  refreshThreads();
  LG = null;                // partie d'un autre compte (invité qui se connecte)
  route(true);              // la vue affichée se relit pour ce compte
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
  } catch (e) {
    msg.textContent = e.message;
  }
}
$('authSubmit').addEventListener('click', authSubmitAction);
$('authPass').addEventListener('keydown', e => { if (e.key === 'Enter') authSubmitAction(); });

/* -------- Invité : un vrai compte serveur, sans e-mail ni mot de passe -------- */
$('authGuest').addEventListener('click', async () => {
  const chosen = $('authPseudo').value.trim();
  try {
    finishLogin((await api('auth', 'guest', chosen ? { pseudo: chosen } : {})).user);
  } catch (e) {
    $('authMsg').textContent = e.message;
  }
});

/* -------- Déconnexion -------- */
$('btnLogout').addEventListener('click', async () => {
  try { await api('auth', 'logout'); } catch (e) { /* session déjà close */ }
  pseudo = null;
  currentUser = null;
  LG = null;
  renderLocal();
  refreshProfileUI();
  go(DEFAULT_PATH);
});

/* -------- Session (reconnexion automatique) -------- */
async function loadSession() {
  try {
    const r = await api('auth', 'me');
    if (r.user) { currentUser = r.user; pseudo = r.user.pseudo; }
  } catch (e) { /* serveur injoignable : reste déconnecté */ }
  refreshProfileUI();
}
