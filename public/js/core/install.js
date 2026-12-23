'use strict';
/* ============================================================
   INSTALLER L'APPLICATION — proposé après une partie finie ou un problème réussi, jamais à l'arrivée. Un lien discret
   ouvre une fenêtre : le bouton du navigateur quand il existe (Chrome, Edge), sinon la marche à suivre sur iPhone et
   iPad, qui n'en ont pas. « Plus tard » retire la proposition de ce navigateur pour 30 jours.
============================================================ */
const INSTALL_LATER_KEY = 'lecercle.installer-plus-tard';
const INSTALL_LATER_DAYS = 30;
let installPrompt = null;   // événement gardé : le navigateur n'ouvre son installation que sur un clic, et une seule fois

/* Ce qu'on peut proposer ici : 'button', 'steps' (iPhone, iPad) ou null. later : date du dernier « Plus tard ». */
function installOffer({ standalone, prompt, ios, later, now }) {
  if (standalone || (later && now - later < INSTALL_LATER_DAYS * 86400e3)) return null;
  return prompt ? 'button' : ios ? 'steps' : null;
}

/* Un iPad récent se présente comme un Mac ; seul son écran tactile le distingue. */
const isIos = nav => /iPhone|iPad|iPod/.test(nav.userAgent) || (/Macintosh/.test(nav.userAgent) && nav.maxTouchPoints > 1);

function installLater() {
  try { return +localStorage.getItem(INSTALL_LATER_KEY) || 0; } catch (e) { return 0; }
}

const currentInstallOffer = () => installOffer({
  standalone: matchMedia('(display-mode: standalone)').matches || navigator.standalone === true,
  prompt: !!installPrompt, ios: isIos(navigator), later: installLater(), now: Date.now()
});

/* La vue dit si le moment est venu (partie finie, problème résolu) ; le lien ne paraît que si l'installation est possible. */
function offerInstall(link, moment) {
  link.dataset.moment = moment ? 'oui' : '';
  link.hidden = !moment || !currentInstallOffer();
}
const refreshInstallLinks = () => document.querySelectorAll('[data-install]').forEach(link => offerInstall(link, link.dataset.moment === 'oui'));

const closeInstall = () => $('installOverlay').classList.remove('show');

function postponeInstall() {
  try { localStorage.setItem(INSTALL_LATER_KEY, Date.now()); } catch (e) { /* choix non gardé */ }
  closeInstall();
  refreshInstallLinks();
}

addEventListener('beforeinstallprompt', event => {
  event.preventDefault();   // pas de bandeau du navigateur à l'arrivée
  installPrompt = event;
  refreshInstallLinks();
});
addEventListener('appinstalled', () => { installPrompt = null; closeInstall(); refreshInstallLinks(); });

document.querySelectorAll('[data-install]').forEach(link => link.addEventListener('click', () => {
  const offer = currentInstallOffer();
  if (!offer) { refreshInstallLinks(); return; }
  $('btnInstall').hidden = offer !== 'button';
  $('installSteps').hidden = offer !== 'steps';
  $('installOverlay').classList.add('show');
}));
$('btnInstall').addEventListener('click', async () => {
  const prompt = installPrompt;
  if (!prompt) return;
  installPrompt = null;
  prompt.prompt();
  const { outcome } = await prompt.userChoice;
  if (outcome === 'accepted') { closeInstall(); refreshInstallLinks(); } else postponeInstall();
});
$('installLater').addEventListener('click', postponeInstall);
$('installClose').addEventListener('click', closeInstall);
