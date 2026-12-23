// Variables de l'identité (css/tokens.css) : mêmes noms dans les deux thèmes, contrastes WCAG AA, aucune variable orpheline.
const tokens = readText('public/css/tokens.css').replace(/\/\*[\s\S]*?\*\//g, '');
const sheets = ['tokens', 'styles', 'club', 'pages']
  .map((name) => readText('public/css/' + name + '.css').replace(/\/\*[\s\S]*?\*\//g, ''));

/* Déclarations de tous les blocs de ce sélecteur exact, hors @media. */
function block(selector) {
  const vars = {};
  for (const rule of tokens.matchAll(/^([^\s@}][^{}]*)\{([^}]*)\}/gm)) {
    if (rule[1].trim() !== selector) continue;
    for (const d of rule[2].matchAll(/(--[a-z0-9-]+):\s*([^;]+);/g)) vars[d[1]] = d[2].trim();
  }
  return vars;
}
const common = block(':root');
const themes = { clair: block(':root, :root[data-theme="clair"]'), nuit: block(':root[data-theme="nuit"]') };

function color(theme, name) {
  const value = themes[theme][name] ?? common[name];
  const alias = /^var\((--[a-z0-9-]+)\)$/.exec(value ?? '');
  if (alias) return color(theme, alias[1]);
  if (!/^#[0-9a-f]{6}$/.test(value ?? '')) throw new Error(name + ' : couleur opaque attendue, obtenu ' + value);
  return value;
}
function luminance(hex) {
  const [r, g, b] = [1, 3, 5].map((i) => parseInt(hex.slice(i, i + 2), 16) / 255)
    .map((c) => (c <= 0.04045 ? c / 12.92 : ((c + 0.055) / 1.055) ** 2.4));
  return 0.2126 * r + 0.7152 * g + 0.0722 * b;
}
function ratio(a, b) {
  const [hi, lo] = [luminance(a), luminance(b)].sort((x, y) => y - x);
  return (hi + 0.05) / (lo + 0.05);
}

test('Les deux thèmes donnent une valeur aux mêmes variables', () => {
  assertEqual(Object.keys(themes.nuit).sort(), Object.keys(themes.clair).sort());
  assertEqual(Object.keys(themes.clair).length > 30, true);
});

test('Contrastes AA dans les deux thèmes', () => {
  const pairs = [
    // Texte : 4,5:1
    ['text-strong', 'page', 4.5], ['text-body', 'page', 4.5], ['text-body', 'card', 4.5], ['text-body', 'creux', 4.5],
    ['text-muted', 'page', 4.5], ['text-muted', 'card', 4.5], ['text-muted', 'creux', 4.5], ['text-muted', 'select-pale', 4.5],
    ['link', 'page', 4.5], ['link', 'card', 4.5], ['link', 'select', 4.5], ['link', 'select-pale', 4.5], ['link', 'page-hero', 4.5],
    ['link-hover', 'page', 4.5], ['link-hover', 'select', 4.5], ['link-hover', 'select-pale', 4.5], ['text-strong', 'select', 4.5],
    ['on-primary', 'primary', 4.5], ['on-primary', 'primary-hover', 4.5], ['page', 'accent', 4.5], ['page', 'danger', 4.5],
    ['succes', 'succes-pale', 4.5], ['succes', 'card', 4.5], ['danger', 'danger-pale', 4.5], ['danger', 'card', 4.5],
    ['imprecision', 'imprecision-pale', 4.5], ['imprecision', 'card', 4.5], ['erreur', 'erreur-pale', 4.5], ['erreur', 'card', 4.5],
    ['bandeau-titre', 'bandeau', 4.5], ['bandeau-texte', 'bandeau', 4.5], ['bandeau-surtitre', 'bandeau', 4.5],
    // Éléments d'interface : 3:1
    ['champ', 'card', 3], ['champ', 'page', 3], ['primary', 'page', 3], ['accent', 'creux', 3],
    ['focus-anneau', 'page', 3], ['focus-anneau', 'card', 3],
    ['case-choisie', 'plateau-clair', 3], ['case-choisie', 'plateau-fonce', 3],
    ['case-choisie', 'coup-clair', 3], ['case-choisie', 'coup-fonce', 3],
  ];
  const failures = [];
  for (const theme of ['clair', 'nuit']) {
    for (const [front, back, min] of pairs) {
      const r = ratio(color(theme, '--lc-' + front), color(theme, '--lc-' + back));
      if (r < min) failures.push(theme + ' ' + front + '/' + back + ' ' + r.toFixed(2));
    }
  }
  assertEqual(failures, []);
});

test('Toute variable --lc- lue par une feuille est définie dans tokens.css', () => {
  const defined = new Set([...tokens.matchAll(/(--[a-z0-9-]+)\s*:/g)].map((m) => m[1]));
  const missing = new Set([...sheets.join('\n').matchAll(/var\((--lc-[a-z0-9-]+)/g)].map((m) => m[1]).filter((n) => !defined.has(n)));
  assertEqual([...missing], []);
});

test('Aucun nom des anciennes palettes ne revient', () => {
  const old = /--(?:(?:club|day|night|pg)-[a-z]|gold|muted|green|check|panel-edge|lc-(?:ink|violet|gris)-|lc-(?:succes|alerte|danger)-\d)[a-z0-9-]*/g;
  assertEqual([...new Set((sheets.join('\n') + readText('public/index.html')).match(old) ?? [])], []);
});

test('Aucune couleur en dur dans club.css et pages.css, hors dessin des pièces', () => {
  const found = [sheets[2], sheets[3]].join('\n').split('\n')
    .filter((line) => /#[0-9a-f]{3,8}\b(?![^{}]*\{)/i.test(line) && !line.includes('piece'));
  assertEqual(found, []);
});

test('L’anneau de focus n’est retiré que d’un titre atteint par programme', () => {
  const rules = [...sheets.join('\n').matchAll(/([^{}]+)\{[^{}]*outline:\s*(?:none|0)\b/g)].map((m) => m[1].trim());
  assertEqual(rules, ['.help-section:focus']);
});
