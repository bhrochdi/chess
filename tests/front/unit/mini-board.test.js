// Écriture d'un coup joué sur l'échiquier dans un champ de l'éditeur : fonction pure de js/core/mini-board.js.
loadScript('public/js/core/mini-board.js');

test('appendMove ajoute le coup après les coups déjà saisis', () => {
  assertEqual(appendMove('1.e4 e5', 'Nf3', 'append'), '1.e4 e5 Nf3');
  assertEqual(appendMove('  e4  ', 'e5', 'append'), 'e4 e5');
});

test('appendMove dans un champ vide', () => {
  assertEqual(appendMove('', 'e4', 'append'), 'e4');
});

test('appendMove remplace la réponse', () => {
  assertEqual(appendMove('Nc6', 'Nf6', 'replace'), 'Nf6');
});
