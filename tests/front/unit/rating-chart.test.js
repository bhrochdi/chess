const hist = { start: 1200, points: [{ rating: 1216, delta: 16, at: 1 }, { rating: 1203, delta: -13, at: 2 }, { rating: 1230, delta: 27, at: 3 }] };

test('courbe Elo : un pas par partie, le plus haut en haut', () => {
  const m = ratingChartModel(hist, 320, 130, 18);
  assertEqual(m.points.length, 4, 'départ + 3 parties');
  assertEqual([m.min, m.max].join(), '1200,1230');
  assertEqual(m.points[0].x, 18, 'départ à gauche');
  assertEqual(m.points[3].x, 302, 'dernière partie à droite');
  assertEqual(m.points[3].y, 18, 'le plus haut classement est en haut');
  assertEqual(m.points[0].y, 112, 'le plus bas est en bas');
  assertEqual(m.points[2].delta, -13);
  assertEqual(m.points[0].at, null, 'le départ n’a pas de date');
  assertEqual(m.path.startsWith('M18 112 L'), true);
});

test('courbe Elo : une courbe plate est centrée, une seule partie ne divise pas par zéro', () => {
  const flat = ratingChartModel({ start: 1200, points: [{ rating: 1200, delta: 0, at: 1 }] }, 320, 130, 18);
  assertEqual(flat.points.map(p => p.y).join(), '65,65');
  const none = ratingChartModel({ start: 1300, points: [] }, 320, 130, 18);
  assertEqual(none.points.length, 1);
  assertEqual(none.points[0].x, 18);
});
