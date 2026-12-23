// Semaine et phrases de la série (public/js/core/streak.js). Le 2026-12-23 est un mercredi.
loadScript('public/js/core/streak.js');

const visitor = { day: '2026-12-23', side: 'b', mateIn: 2, solved: false, registered: false, streak: null };
const member = (current, solved) => ({ ...visitor, registered: true, solved, streak: { current, best: 9 } });
const doneDays = state => streakWeek(state).map((d, i) => (d.done ? i : -1)).filter(i => i >= 0);

test('semaine : aujourd’hui marqué, rien de résolu pour un visiteur qui arrive', () => {
  assertEqual(streakWeek(visitor).map(d => d.today), [false, false, true, false, false, false, false]);
  assertEqual(doneDays(visitor), []);
});

test('semaine : résolu sans compte, le jour est montré', () => {
  assertEqual(doneDays({ ...visitor, solved: true }), [2]);
});

test('semaine : la série finit aujourd’hui, ou hier tant que le problème attend', () => {
  assertEqual(doneDays(member(2, true)), [1, 2]);
  assertEqual(doneDays(member(1, false)), [1]);
  assertEqual(doneDays(member(12, false)), [0, 1], 'une longue série ne déborde pas de la semaine');
  assertEqual(doneDays(member(0, false)), []);
});

test('semaine : lundi et dimanche', () => {
  assertEqual(doneDays({ ...member(3, false), day: '2026-12-21' }), [], 'le lundi, la série est dans la semaine passée');
  assertEqual(doneDays({ ...member(7, true), day: '2026-12-27' }), [0, 1, 2, 3, 4, 5, 6]);
});

test('titre : la consigne, la série à garder sur l’accueil, puis le résultat', () => {
  assertEqual(puzzleTitle(visitor, true), 'Les Noirs jouent et font mat en 2.');
  assertEqual(puzzleTitle(member(4, false), true), 'Garde ta série : 4 jours.');
  assertEqual(puzzleTitle(member(4, false), false), 'Les Noirs jouent et font mat en 2.');
  assertEqual(puzzleTitle({ ...visitor, solved: true }, false), 'Résolu\u00a0! Mat en 2.');
  assertEqual(puzzleTitle(member(1, true), false), 'Ta série commence.');
  assertEqual(puzzleTitle(member(5, true), true), '5 jours de suite\u00a0!');
});

test('note : rien n’est promis à qui n’a pas de compte', () => {
  assertEqual(streakNote({ ...visitor, solved: true }), 'Pas encore gardée : avec un compte gratuit, ce jour comptera.');
  assertEqual(streakNote(member(1, true)), 'Reviens demain pour la porter à 2 jours : le prochain problème arrive cette nuit.');
  assertEqual(streakNote(member(0, false)), 'Résous le problème d’aujourd’hui pour commencer une série.');
});
