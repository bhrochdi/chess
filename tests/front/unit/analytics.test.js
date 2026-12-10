// Chargeur Plausible (js/analytics.js) : inactif tant que son domaine est vide, actif seulement hors local.
function stubPage(hostname, doNotTrack) {
  const added = [];
  globalThis.document = {
    head: { appendChild: (el) => added.push(el) },
    createElement: () => ({ attrs: {}, setAttribute(k, v) { this.attrs[k] = v; } }),
  };
  globalThis.navigator = { doNotTrack };
  globalThis.window = {};
  globalThis.location = { hostname };
  return added;
}

test('livré désactivé : aucun script ajouté', () => {
  const added = stubPage('le-cercle.space', null);
  loadScript('public/js/analytics.js');
  assertEqual(added.length, 0);
});
