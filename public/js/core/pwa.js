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

function renderTurnAlertButton() {
  const b = $('btnTurnAlert');
  b.hidden = !turnAlertSupported() || Notification.permission === 'denied';
  const on = turnAlertsOn();
  b.setAttribute('aria-pressed', String(on));
  b.title = on ? 'Alerte « à ton tour » activée (cliquer pour la couper)' : 'Être prévenu quand c’est à ton tour de jouer';
}

$('btnTurnAlert').addEventListener('click', async () => {
  let on = turnAlertsOn();
  if (!on && Notification.permission !== 'granted') {
    if (await Notification.requestPermission() !== 'granted') { renderTurnAlertButton(); return; }
    on = false;
  }
  try { localStorage.setItem(TURN_ALERT_KEY, on ? 'off' : 'on'); } catch (e) { /* choix non gardé */ }
  renderTurnAlertButton();
  if (turnAlertsOn()) notifyClub('Alerte activée : tu seras prévenu quand c’est à toi de jouer, tant que cet onglet reste ouvert.');
});

/* Appelée à chaque nouvel état de la partie affichée. Sans effet si l'onglet est visible : le son suffit. */
function notifyTurn(before, after) {
  if (!document.hidden || !turnAlertsOn() || !shouldNotifyTurn(before, after)) return;
  const opponent = after.yourColor === 'w' ? after.black : after.white;
  const options = {
    body: (opponent ? opponent.pseudo : 'Ton adversaire') + ' a joué. C’est à toi.',
    tag: 'tour-' + after.id,
    renotify: true,
    icon: '/img/pwa-192.png',
    data: { url: '/#/partie/' + encodeURIComponent(after.id) }
  };
  (swRegistration ? Promise.resolve(swRegistration) : navigator.serviceWorker.ready)
    .then(reg => reg.showNotification('À toi de jouer', options)).catch(() => { /* alerte perdue */ });
}

renderTurnAlertButton();
