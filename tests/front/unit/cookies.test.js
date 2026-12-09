const controls = {};
const calls = [];
let consent = null;
Object.assign(globalThis, {
  innerWidth: 420,
  $: id => controls[id] ||= {
    hidden: true, focus() {}, addEventListener(name, fn) { this[name] = fn; },
  },
  api: async (resource, action, payload) => {
    calls.push({resource, action, payload});
    if (action === 'choose') consent = payload.allowed;
    return {allowed: consent};
  },
});
loadScript('public/js/core/cookies.js');
const visits = () => calls.filter(c => c.action === 'visit');

test('Aucune statistique avant consentement ni après refus', async () => {
  await Promise.resolve();
  assertEqual(controls.cookiePanel.hidden, false);
  assertEqual(visits(), []);
  await controls.cookieNo.click();
  assertEqual(consent, false);
  assertEqual(visits(), []);
});

test('Une catégorie de largeur après accord puis retrait', async () => {
  controls.cookieEdit.click();
  await controls.cookieYes.click();
  assertEqual(visits(), [{resource:'cookies', action:'visit', payload:{screen:'mobile'}}]);
  controls.cookieEdit.click();
  await controls.cookieNo.click();
  assertEqual(consent, false);
  assertEqual(visits().length, 1);
});
