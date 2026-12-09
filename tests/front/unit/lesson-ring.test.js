// Placement des cartes de l'anneau des leçons : fonctions pures de js/core/lesson-ring.js.
loadScript('public/js/core/lesson-ring.js');

test('ringOffset prend le chemin le plus court', () => {
  assertEqual(ringOffset(9, 0, 10), -1);
  assertEqual(ringOffset(2, 0, 10), 2);
  assertEqual(Math.abs(ringOffset(5, 0, 10)), 5);
  assertEqual(ringOffset(0, 9, 10), 1);
});

test('ringOffset avec une seule carte', () => {
  assertEqual(ringOffset(0, 0, 1), 0);
});

test('la carte de devant arrive sur le plan de l’écran', () => {
  const p = ringPlacement(0, RING_GEOMETRY.desktop);
  assertEqual(p.transform, 'translateZ(840px) rotateY(0deg) translateZ(-840px)');
  assertEqual([p.visible, p.veil, p.shade], [true, 0, 0]);
});

test('une carte de côté tourne, s’assombrit et s’ombre', () => {
  const p = ringPlacement(1, RING_GEOMETRY.desktop);
  assertEqual(p.transform, 'translateZ(840px) rotateY(-24deg) translateZ(-1000px)');
  assertEqual([p.visible, p.veil, p.shade], [true, 0.039, 0.32]);
  assertEqual(ringPlacement(-1, RING_GEOMETRY.desktop).transform, 'translateZ(840px) rotateY(24deg) translateZ(-1000px)');
});

test('les cartes passées derrière sont cachées', () => {
  assertEqual(ringPlacement(4, RING_GEOMETRY.desktop).visible, true);
  assertEqual(ringPlacement(5, RING_GEOMETRY.desktop).visible, false);
  assertEqual(ringPlacement(-5, RING_GEOMETRY.desktop).visible, false);
});

test('ringStart préfère la dernière leçon ouverte', () => {
  const lessons = [{ id: 'a', status: 'termine' }, { id: 'b', status: 'en-cours' }, { id: 'c', status: 'nouveau' }];
  assertEqual(ringStart(lessons, 'c'), 2);
  assertEqual(ringStart(lessons, 'x'), 1, 'absente : la première en cours');
  assertEqual(ringStart(lessons, null), 1);
  assertEqual(ringStart([{ id: 'a', status: 'termine' }, { id: 'c', status: 'nouveau' }], null), 1, 'sinon la première nouvelle');
  assertEqual(ringStart([{ id: 'a', status: 'termine' }], null), 0, 'toutes terminées : la première');
});
