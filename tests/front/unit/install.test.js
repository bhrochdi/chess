// Quand proposer l'application (public/js/core/install.js).
const store = {};
Object.assign(globalThis, {
  $: () => ({ addEventListener() {}, classList: { add() {}, remove() {} } }),
  document: { querySelectorAll: () => [] },
  addEventListener() {},
  localStorage: { getItem: k => store[k] ?? null, setItem: (k, v) => { store[k] = String(v); } }
});
loadScript('public/js/core/install.js');

const day = 86400e3;
const now = 1000 * day;
const chrome = { standalone: false, prompt: true, ios: false, later: 0, now };

test('installation : le bouton si le navigateur en a un, la marche à suivre sur iPhone, sinon rien', () => {
  assertEqual(installOffer(chrome), 'button');
  assertEqual(installOffer({ ...chrome, prompt: false, ios: true }), 'steps');
  assertEqual(installOffer({ ...chrome, prompt: false }), null);
});

test('installation : rien dans l’application déjà installée', () => {
  assertEqual(installOffer({ ...chrome, standalone: true }), null);
  assertEqual(installOffer({ ...chrome, prompt: false, ios: true, standalone: true }), null);
});

test('« Plus tard » : trente jours de silence, gardés dans ce navigateur', () => {
  assertEqual(installOffer({ ...chrome, later: now - 29 * day }), null);
  assertEqual(installOffer({ ...chrome, later: now - 30 * day }), 'button');
  const before = Date.now();
  postponeInstall();
  assertEqual(installLater() >= before, true);
});

test('iPhone, iPad récent qui se dit Mac, vrai Mac', () => {
  assertEqual(isIos({ userAgent: 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X)', maxTouchPoints: 5 }), true);
  assertEqual(isIos({ userAgent: 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7)', maxTouchPoints: 5 }), true);
  assertEqual(isIos({ userAgent: 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7)', maxTouchPoints: 0 }), false);
});
