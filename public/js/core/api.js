'use strict';
/* ===================== Client d'API =====================
   Toute requête au serveur passe par api(ressource, action, données). */

class ApiError extends Error {
  constructor(status, message) {
    super(message);
    this.status = status;
  }
}

/* Page quittée (rechargement, autre site) : le navigateur coupe les requêtes en cours. Leur échec ne dit rien
   du serveur ; l'annoncer ferait surgir « Serveur injoignable. » au moment où la page s'en va. */
let pageLeaving = false;
addEventListener('pagehide', () => { pageLeaving = true; });
addEventListener('pageshow', () => { pageLeaving = false; });   // retour depuis le cache de l'historique

/* POST api/<resource>.php { action, ... } → corps de la réponse ; ApiError sinon. */
async function api(resource, action, payload = {}) {
  let res;
  try {
    res = await fetch('api/' + resource + '.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      credentials: 'same-origin',
      body: JSON.stringify(Object.assign({ action }, payload))
    });
  } catch (e) {
    if (pageLeaving) return new Promise(() => {});   // la page s'en va : rien à annoncer, rien à attendre
    throw new ApiError(0, 'Serveur injoignable.');
  }
  let body = null;
  try { body = await res.json(); } catch (e) { /* corps illisible */ }
  if (!res.ok || !body || body.ok !== true) {
    if (pageLeaving) return new Promise(() => {});   // réponse coupée pendant sa lecture
    throw new ApiError(res.status, (body && body.error) || 'Erreur du serveur (' + res.status + ').');
  }
  return body;
}
