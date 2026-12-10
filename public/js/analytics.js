// Mesure d'audience Plausible : DÉSACTIVÉE tant que PLAUSIBLE_DOMAIN est vide.
// Plausible ne pose aucun cookie et ne garde aucun identifiant de visiteur ; ce script ne remplace pas
// la mesure interne soumise au choix du visiteur (cookies.js), il la complète une fois activé.
// Pour l'activer : renseigner le domaine ci-dessous ET élargir la CSP (voir docs/plan-actions-seo.md).
// Chargé par index.html et par les pages publiques (api/pages.php).
(function () {
  const PLAUSIBLE_DOMAIN = ''; // par exemple 'le-cercle.space'
  const PLAUSIBLE_SRC = 'https://plausible.io/js/script.js';

  if (!PLAUSIBLE_DOMAIN) return;
  // « Do Not Track » : on ne mesure pas.
  if (navigator.doNotTrack === '1' || window.doNotTrack === '1') return;
  // En local (WampServer, Docker), aucune visite à compter.
  if (['localhost', '127.0.0.1'].includes(location.hostname) || location.hostname.endsWith('.localhost')) return;

  const s = document.createElement('script');
  s.defer = true;
  s.src = PLAUSIBLE_SRC;
  s.setAttribute('data-domain', PLAUSIBLE_DOMAIN);
  document.head.appendChild(s);
})();
