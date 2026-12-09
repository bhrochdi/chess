// Lignes des tuiles de l'administration : fonctions pures de js/core/admin-topics.js.
loadScript('public/js/core/admin-topics.js');

test('six sujets, dans l’ordre des tuiles', () => {
  assertEqual(ADMIN_TOPICS.map(t => t.slug), ['comptes', 'parties', 'salons', 'tournois', 'lecons', 'journal']);
});

test('pluriel à partir de 2', () => {
  assertEqual(adminTopicLine('comptes', { accounts: 0 }), '0 compte');
  assertEqual(adminTopicLine('comptes', { accounts: 1 }), '1 compte');
  assertEqual(adminTopicLine('comptes', { accounts: 245 }), '245 comptes');
  assertEqual(adminTopicLine('salons', { rooms: 4 }), '4 salons');
  assertEqual(adminTopicLine('tournois', { tournaments: 1 }), '1 tournoi');
});

test('parties : en cours et défis ouverts', () => {
  assertEqual(adminTopicLine('parties', { playing: 1, open: 2 }), '1 partie en cours, 2 défis ouverts');
});

test('leçons : brouillons nommés seulement s’il y en a', () => {
  assertEqual(adminTopicLine('lecons', { lessons: 31, drafts: 0 }), '31 leçons');
  assertEqual(adminTopicLine('lecons', { lessons: 32, drafts: 1 }), '32 leçons, dont 1 brouillon');
});

test('journal : date de la dernière action', () => {
  assertEqual(adminTopicLine('journal', { lastAction: null }), 'Aucune action');
  assertEqual(adminTopicLine('journal', { lastAction: Date.UTC(2026, 11, 7, 12) }), 'Dernière action le 07/12/2026');
});

test('chiffre pas encore reçu : ligne vide', () => {
  assertEqual(adminTopicLine('tournois', {}), '');
});
