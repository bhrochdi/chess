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

/* Réponse du serveur contenant un compte supprimé à plusieurs profondeurs, et des textes qui ne sont pas des noms. */
async function answerIn(code) {
  const before = globalThis.fetch;
  const gone = '(compte supprimé)';
  globalThis.fetch = () => Promise.resolve({ ok: true, status: 200, json: () => Promise.resolve({
    ok: true, version: 3, white: { id: 'u1', pseudo: 'Alice' }, black: { id: 'u2', pseudo: gone }, pgn: null,
    messages: [{ author: { id: 'u2', pseudo: gone }, text: gone }], rounds: [{ pairings: [{ white: null, black: { id: 'u2', pseudo: gone } }] }]
  }) });
  setLang(code);
  if (code !== 'fr') loadScript('public/js/i18n/' + code + '.js');
  const body = await api('games', 'get');
  setLang('fr');
  globalThis.fetch = before;
  return [body.white.pseudo, body.black.pseudo, body.messages[0].author.pseudo, body.rounds[0].pairings[0].black.pseudo, body.messages[0].text];
}

test('compte supprimé : nommé dans la langue de la page, où qu’il soit dans la réponse', async () => {
  const gone = '(compte supprimé)';
  assertEqual(await answerIn('en'), ['Alice', '(deleted account)', '(deleted account)', '(deleted account)', gone], 'le texte d’un message reste tel quel');
  assertEqual(await answerIn('fr'), ['Alice', gone, gone, gone, gone]);
});
