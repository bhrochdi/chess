// Client d'API (js/core/api.js) : une requête coupée parce que la page s'en va ne signale rien.
const pageEvents = {};
globalThis.window = { addEventListener: (type, fn) => { pageEvents[type] = fn; } };
globalThis.fetch = () => Promise.reject(new TypeError('Failed to fetch'));
loadScript('public/js/core/api.js');

/* État de la promesse après que toutes les tâches en attente ont tourné (pas de minuterie dans le bac à sable). */
async function settled(promise) {
  let state = 'en attente';
  promise.then(() => { state = 'résolue'; }, (e) => { state = 'rejetée : ' + e.message; });
  for (let i = 0; i < 20; i++) await null;
  return state;
}

test('serveur injoignable : erreur signalée', async () => {
  assertEqual(await settled(api('admin', 'dashboard')), 'rejetée : Serveur injoignable.');
});

test('page quittée (rechargement, autre adresse) : aucune erreur', async () => {
  pageEvents.pagehide();
  assertEqual(await settled(api('admin', 'dashboard')), 'en attente');
  pageEvents.pageshow();
});

test('page revenue du cache : les erreurs sont de nouveau signalées', async () => {
  pageEvents.pagehide();
  pageEvents.pageshow();
  assertEqual(await settled(api('admin', 'dashboard')), 'rejetée : Serveur injoignable.');
});

test('page quittée pendant la lecture de la réponse : aucune erreur', async () => {
  const before = globalThis.fetch;
  globalThis.fetch = () => Promise.resolve({ ok: true, status: 200, json: () => Promise.reject(new TypeError('aborted')) });
  pageEvents.pagehide();
  assertEqual(await settled(api('admin', 'dashboard')), 'en attente');
  pageEvents.pageshow();
  assertEqual(await settled(api('admin', 'dashboard')), 'rejetée : Erreur du serveur (200).');
  globalThis.fetch = before;
});
