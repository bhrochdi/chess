// Thème clair ou sombre (js/theme.js) : clair tant que rien n'est choisi, le bouton bascule et le choix est gardé.
const storage = {};
let storageBroken = false;
const nightCss = { disabled: false };
const dayCss = { disabled: false };
const themeColor = { content: '#101727' };
let button = null;
let ready = null;

const makeButton = () => {
  const el = { attrs: {}, title: '', listeners: {} };
  el.setAttribute = (name, value) => { el.attrs[name] = value; };
  el.addEventListener = (type, fn) => { el.listeners[type] = fn; };
  return el;
};

Object.assign(globalThis, {
  localStorage: {
    getItem: (k) => { if (storageBroken) throw new Error('stockage refusé'); return k in storage ? storage[k] : null; },
    setItem: (k, v) => { if (storageBroken) throw new Error('stockage refusé'); storage[k] = String(v); },
  },
  document: {
    documentElement: { dataset: {} },
    getElementById: (id) => ({ nightCss, dayCss, btnTheme: button })[id] ?? null,
    querySelector: (sel) => (sel === 'meta[name="theme-color"]' ? themeColor : null),
    addEventListener: (type, fn) => { if (type === 'DOMContentLoaded') ready = fn; },
  },
});
loadScript('public/js/theme.js');

const root = () => document.documentElement.dataset.theme;
/* Page « ouverte » avec un bouton neuf : DOMContentLoaded branche le clic et réapplique le thème gardé. */
function openPage() {
  button = makeButton();
  nightCss.disabled = false;
  dayCss.disabled = false;
  ready();
  return button;
}
const reset = () => { for (const k of Object.keys(storage)) delete storage[k]; storageBroken = false; };

test('Aucun choix gardé : thème clair, feuille du salon de jour active', () => {
  reset();
  const b = openPage();
  assertEqual(root(), 'clair');
  assertEqual(nightCss.disabled, true);
  assertEqual(dayCss.disabled, false);
  assertEqual(themeColor.content, '#f8f3ed');
  assertEqual(b.attrs['aria-pressed'], 'false');
  assertEqual(b.title.startsWith('Thème clair'), true);
});

test('Valeur gardée inconnue ou abîmée : clair', () => {
  for (const value of ['', 'sombre', 'dark', 'CLAIR', 'null']) {
    reset();
    storage['lecercle.theme'] = value;
    assertEqual(readThemePref(), 'clair', JSON.stringify(value));
  }
});

test('Un clic passe en clair : salon de jour à la place du salon de nuit, bouton relâché, choix gardé', () => {
  reset();
  storage['lecercle.theme'] = 'nuit';
  const b = openPage();
  b.listeners.click();
  assertEqual(root(), 'clair');
  assertEqual(nightCss.disabled, true);
  assertEqual(dayCss.disabled, false);
  assertEqual(themeColor.content, '#f8f3ed');
  assertEqual(b.attrs['aria-pressed'], 'false');
  assertEqual(b.title.startsWith('Thème clair'), true);
  assertEqual(storage['lecercle.theme'], 'clair');
});

test('Un second clic revient au sombre', () => {
  reset();
  storage['lecercle.theme'] = 'nuit';
  const b = openPage();
  b.listeners.click();
  b.listeners.click();
  assertEqual(root(), 'nuit');
  assertEqual(nightCss.disabled, false);
  assertEqual(dayCss.disabled, true);
  assertEqual(themeColor.content, '#101727');
  assertEqual(b.attrs['aria-pressed'], 'true');
  assertEqual(storage['lecercle.theme'], 'nuit');
});

test('Le choix clair survit à un rechargement ; le sombre aussi', () => {
  reset();
  storage['lecercle.theme'] = 'nuit';
  openPage().listeners.click();
  assertEqual(readThemePref(), 'clair');
  const reloaded = openPage();   // nouvelle page, même stockage
  assertEqual(root(), 'clair');
  assertEqual(nightCss.disabled, true);
  assertEqual(reloaded.attrs['aria-pressed'], 'false');
  reloaded.listeners.click();
  openPage();
  assertEqual(root(), 'nuit');
  assertEqual(nightCss.disabled, false);
});

test('Stockage refusé (navigation privée) : clair, et le clic bascule quand même', () => {
  reset();
  storageBroken = true;
  const b = openPage();
  assertEqual(root(), 'clair');
  b.listeners.click();
  assertEqual(root(), 'nuit');
  assertEqual(nightCss.disabled, false);
  b.listeners.click();
  assertEqual(root(), 'clair');
});

test('Page sans bouton ni feuille (pages publiques) : le thème s\'applique sans erreur', () => {
  reset();
  storage['lecercle.theme'] = 'clair';
  button = null;
  applyTheme(readThemePref());
  assertEqual(root(), 'clair');
  ready();   // pas de bouton : rien à brancher, le thème gardé reste appliqué
  assertEqual(root(), 'clair');
});
