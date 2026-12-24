// Langues du site (js/core/i18n.js) : textes, pluriels, messages du serveur, phrases d'index.html.
const words = {
  'Contre {0}, en {n} coup.': 'Against {0}, in {n} move.',
  'Contre {0}, en {n} coups.': 'Against {0}, in {n} moves.',
  '{0} contre {1}': '{1} against {0}',
};
const messages = {
  'Coup illégal.': 'Illegal move.',
  'Étape {0} : {1}': 'Step {0}: {1}',
  'Trop long (max. {0}).': 'Too long (max. {0}).',
};
function english(fn) {
  setLang('en');
  defineCatalog('en', words, messages);
  try { fn(); } finally { setLang('fr'); }
}

test('en français, le texte du code s’affiche tel quel, valeurs comprises', () => {
  assertEqual(tx('{0} contre {1}', 'Ana', 'Bo'), 'Ana contre Bo');
  assertEqual(txServer('Coup illégal.'), 'Coup illégal.');
  assertEqual(sanText('Nxe5+'), 'Cxe5+');
});

test('la traduction peut changer l’ordre des valeurs ; un texte absent reste en français', () => {
  english(() => {
    assertEqual(tx('{0} contre {1}', 'Ana', 'Bo'), 'Bo against Ana');
    assertEqual(tx('Texte neuf'), 'Texte neuf');
    assertEqual(tx('toString'), 'toString', 'un nom hérité d’Object n’est pas une traduction');
    assertEqual(sanText('Nxe5+'), 'Nxe5+');
  });
});

test('une valeur insérée n’est jamais relue comme un modèle', () => {
  assertEqual(tx('{0} contre {1}', '{1}', '$&'), '{1} contre $&');
});

test('singulier et pluriel suivent la langue : 0 est singulier en français, pluriel en anglais', () => {
  assertEqual([0, 1, 2].map(n => txn(n, '{n} coup', '{n} coups')), ['0 coup', '1 coup', '2 coups']);
  english(() => assertEqual([0, 1, 2].map(n => txn(n, 'Contre {0}, en {n} coup.', 'Contre {0}, en {n} coups.', 'Ana')),
    ['Against Ana, in 0 moves.', 'Against Ana, in 1 move.', 'Against Ana, in 2 moves.']));
});

test('messages du serveur : exacts, à trous, emboîtés, ou laissés en français', () => {
  english(() => {
    assertEqual(txServer('Coup illégal.'), 'Illegal move.');
    assertEqual(txServer('Trop long (max. 500).'), 'Too long (max. 500).');
    assertEqual(txServer('Étape 3 : Coup illégal.'), 'Step 3: Illegal move.');
    assertEqual(txServer('Message inconnu.'), 'Message inconnu.');
  });
});

test('plusieurs modèles possibles : le plus précis l’emporte ; plusieurs lignes : une à une', () => {
  setLang('en');
  defineCatalog('en', {}, { '{0} : {1}': '{0}: {1}', 'Étape {0}': 'Step {0}', 'Étape {0}, indice : {1}': 'Hint of step {0}: {1}', 'Coup illégal.': 'Illegal move.' });
  try {
    assertEqual(txServer('Étape 2, indice : Coup illégal.'), 'Hint of step 2: Illegal move.');
    assertEqual(txServer('Étape 2 : Coup illégal.\nInconnu.'), 'Step 2: Illegal move.\nInconnu.');
  } finally { setLang('fr'); }
});

test('un catalogue d’une autre langue est ignoré ; une langue inconnue ramène au français', () => {
  setLang('en');
  defineCatalog('fr', { a: 'b' }, {});
  assertEqual(tx('a'), 'a');
  for (const code of ['xx', 'constructor', '__proto__', '', null]) {
    setLang(code);
    assertEqual(lang, 'fr');
  }
});

test('langue proposée : la première que le site parle, si elle diffère et si rien n’est choisi', () => {
  assertEqual(langToOffer(['en-US', 'fr'], null), 'en');
  assertEqual(langToOffer(['de-DE', 'en'], null), 'en');
  assertEqual(langToOffer(['fr-CA', 'en'], null), null);
  assertEqual(langToOffer(['de'], null), null);
  assertEqual(langToOffer(['constructor'], null), null);
  assertEqual(langToOffer(['en-US'], 'fr'), null);
});

/* Une page en trois lignes : [balise, attributs, ...contenu], une chaîne pour un texte. */
const node = n => (typeof n === 'string' ? { nodeType: 3, nodeValue: n }
  : { nodeType: 1, localName: n[0], getAttribute: name => n[1][name] ?? null, childNodes: n.slice(2).map(node) });
function read(tree) {
  const found = [];
  walkPage(node(tree), s => found.push(s.key), (el, name, value) => found.push(name + '=' + value));
  return found;
}

test('une phrase coupée par des balises se lit d’un bloc, icônes du bord exclues', () => {
  assertEqual(read(['p', {}, '\n  Clique sur ', ['strong', {}, 'Rejoindre'], ' :\n  ', ['a', { title: 'Lien' }, 'ici'], '.']),
    ['Clique sur <1>Rejoindre</1> : <2>ici</2>.', 'title=Lien']);
  assertEqual(read(['a', {}, ['svg', {}, 'non'], 'Salons ', ['span', { id: 'badge' }]]), ['Salons']);
  assertEqual(read(['li', {}, 'touche ', ['svg', {}], ' Partager']), ['touche <1/> Partager']);
});

test('un champ dans une phrase garde ses propres textes ; un texte sans lettre est ignoré', () => {
  assertEqual(read(['label', {}, 'Afficher ', ['select', {}, ['option', { 'data-tile': 'Tout' }, 'Toutes les sources']]]),
    ['Afficher', 'data-tile=Tout', 'Toutes les sources']);
  assertEqual(read(['div', {}, ['b', {}, '3+2'], ['script', {}, 'code']]), []);
});

test('balises numérotées : ordre libre dans la traduction, mal fermées refusées', () => {
  assertEqual(parseMarked('<2>b</2> puis <1/>'), [{ n: 2, parts: ['b'] }, ' puis ', { n: 1, parts: null }]);
  assertEqual(parseMarked('<1>a'), null);
  assertEqual(markNumbers('<2>b</2><1/>') === markNumbers('<1/><2>b</2>'), true);
});
