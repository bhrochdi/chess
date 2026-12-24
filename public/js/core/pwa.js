'use strict';
/* ===================== Application installable et notification « à ton tour » =====================
   Le service worker (/sw.js) rend le site installable et affiche les notifications. Il n'y a pas de
   serveur de notifications (Web Push) : l'alerte vient de la relecture de la partie ouverte, qui continue
   à tourner dans un onglet masqué quand les alertes sont activées. Fermer l'onglet ou l'application coupe donc
   l'alerte ; elle ne prévient que pour la partie affichée. Le choix est gardé dans ce navigateur. */

const TURN_ALERT_KEY = 'lecercle.alerte-tour';
let swRegistration = null;

if ('serviceWorker' in navigator && window.isSecureContext) {
  navigator.serviceWorker.register('/sw.js').then(reg => { swRegistration = reg; }).catch(() => { /* sans service worker : pas d'alerte */ });
}

const turnAlertSupported = () => 'Notification' in window && 'serviceWorker' in navigator && window.isSecureContext;

/* Alertes voulues par le joueur et autorisées par le navigateur. */
function turnAlertsOn() {
  if (!turnAlertSupported() || Notification.permission !== 'granted') return false;
  try { return localStorage.getItem(TURN_ALERT_KEY) === 'on'; } catch (e) { return false; }
}

/* Deux interrupteurs pour un seul choix : le menu « Plus » et le défi en attente. */
const turnAlertButtons = document.querySelectorAll('[data-turn-alert]');
function renderTurnAlertButton() {
  /* Rien à attendre sans partie à soi : un visiteur ne la voit pas. */
  const hidden = !currentUser || !turnAlertSupported() || Notification.permission === 'denied';
  for (const b of turnAlertButtons) {
    b.hidden = hidden;
    b.setAttribute('aria-checked', String(turnAlertsOn()));
  }
}

async function toggleTurnAlert() {
  let on = turnAlertsOn();
  if (!on && Notification.permission !== 'granted') {
    if (await Notification.requestPermission() !== 'granted') { renderTurnAlertButton(); return; }
    on = false;
  }
  try { localStorage.setItem(TURN_ALERT_KEY, on ? 'off' : 'on'); } catch (e) { /* choix non gardé */ }
  renderTurnAlertButton();
  if (turnAlertsOn()) notifyClub(tx('Alerte activée : une notification s’affiche quand c’est à toi de jouer, tant que cet onglet reste ouvert.'));
}
turnAlertButtons.forEach(b => b.addEventListener('click', toggleTurnAlert));

/* Appelée à chaque nouvel état de la partie affichée. Sans effet si l'onglet est visible : le son suffit. */
function notifyTurn(before, after) {
  if (!shouldNotifyTurn(before, after)) return;
  notifyPlayer(after.id, tx('À toi de jouer'), before.status === 'open'
    ? tx('{0} a rejoint ta partie. C’est à toi.', opponentName(after)) : tx('{0} a joué. C’est à toi.', opponentName(after)));
}

/* La revanche proposée vient d'être acceptée : sa pendule tourne. */
function notifyRematch(game) {
  notifyPlayer(game.rematch.id, tx('La revanche commence'), tx('{0} a accepté ta revanche.', opponentName(game)));
}

const opponentName = game => ((game.yourColor === 'w' ? game.black : game.white) || { pseudo: tx('Ton adversaire') }).pseudo;

function notifyPlayer(gameId, title, body) {
  if (!document.hidden || !turnAlertsOn()) return;
  const options = {
    body,
    tag: 'tour-' + gameId,
    renotify: true,
    icon: '/img/pwa-192.png',
    data: { url: '/#/partie/' + encodeURIComponent(gameId) }
  };
  (swRegistration ? Promise.resolve(swRegistration) : navigator.serviceWorker.ready)
    .then(reg => reg.showNotification(title, options)).catch(() => { /* alerte perdue */ });
}
