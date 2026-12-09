'use strict';
/* ===================== Client d'API =====================
   Toute requête au serveur passe par api(ressource, action, données). */

class ApiError extends Error {
  constructor(status, message) {
    super(message);
    this.status = status;
  }
}

// Seule une interaction récente prolonge la session, jamais le polling seul.
let lcActivity = false;
for (const event of ['pointerdown', 'keydown', 'wheel']) {
  window.addEventListener(event, () => { lcActivity = true; }, { passive: true, capture: true });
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
    throw new ApiError(0, 'Serveur injoignable.');
  }
  let body = null;
  try { body = await res.json(); } catch (e) { /* corps illisible */ }
  if (!res.ok || !body || body.ok !== true) {
    throw new ApiError(res.status, (body && body.error) || 'Erreur du serveur (' + res.status + ').');
  }
  return body;
}
