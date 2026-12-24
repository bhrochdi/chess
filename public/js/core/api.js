'use strict';
/* ===================== Client d'API =====================
   Toute requête au serveur passe par api(ressource, action, données). */

/* message : pour le joueur, dans sa langue. source : le texte du serveur, à comparer dans le code. */
class ApiError extends Error {
  constructor(status, message, source = message) {
    super(message);
    this.status = status;
    this.source = source;
  }
}

/* Page quittée (rechargement, autre site) : le navigateur coupe les requêtes en cours. Leur échec ne dit rien
   du serveur ; l'annoncer ferait surgir « Serveur injoignable. » au moment où la page s'en va. */
let pageLeaving = false;
window.addEventListener('pagehide', () => { pageLeaving = true; });
window.addEventListener('pageshow', () => { pageLeaving = false; });   // retour depuis le cache de l'historique

// Seule une interaction récente prolonge la session, jamais le polling seul.
let lcActivity = false;
for (const event of ['pointerdown', 'keydown', 'wheel']) {
  window.addEventListener(event, () => { lcActivity = true; }, { passive: true, capture: true });
}

/* Un compte supprimé garde ses parties et ses messages sous un nom que le serveur donne en français
   (Shared\MemberRef). Aucun joueur ne peut le porter : un pseudo n'a ni espace ni parenthèse. */
const DELETED_PSEUDO = '(compte supprimé)';

/* Traduit ce nom partout dans une réponse : les vues affichent `pseudo` tel quel. */
function translateDeletedPseudo(value) {
  if (value === null || typeof value !== 'object') return;
  if (value.pseudo === DELETED_PSEUDO) value.pseudo = txServer(DELETED_PSEUDO);
  Object.values(value).forEach(translateDeletedPseudo);
}

/* POST api/<resource>.php { action, ... } → corps de la réponse ; ApiError sinon. */
async function api(resource, action, payload = {}) {
  const headers = { 'Content-Type': 'application/json' };
  if (lcActivity && resource !== 'cookies' && !document.hidden) {
    headers['X-LC-Active'] = '1';
    // Un appel en lecture publique peut ignorer la session. Attendre le battement authentifié.
    if (resource === 'auth' && action === 'heartbeat') lcActivity = false;
  }
  let res;
  try {
    res = await fetch('api/' + resource + '.php', {
      method: 'POST',
      headers,
      credentials: 'same-origin',
      body: JSON.stringify(Object.assign({ action }, payload))
    });
  } catch (e) {
    if (pageLeaving) return new Promise(() => {});   // la page s'en va : rien à annoncer, rien à attendre
    throw new ApiError(0, tx('Serveur injoignable.'));
  }
  let body = null;
  try { body = await res.json(); } catch (e) { /* corps illisible */ }
  if (!res.ok || !body || body.ok !== true) {
    if (pageLeaving) return new Promise(() => {});   // réponse coupée pendant sa lecture
    if (body && body.error) throw new ApiError(res.status, txServer(body.error), body.error);
    throw new ApiError(res.status, tx('Erreur du serveur ({0}).', res.status));
  }
  if (lang !== SOURCE_LANG) translateDeletedPseudo(body);
  return body;
}
