// Géométrie commune aux courbes, et courbe du classement Elo (public/js/core/curve.js).
const box = { width: 120, height: 60, pad: { left: 10, right: 10, top: 5, bottom: 5 }, min: 0, max: 100 };

test('courbe : pas réguliers, valeurs bornées, le plus haut en haut', () => {
  const m = curveModel([0, 50, 250], box);
  assertEqual(m.line, '10,55 60,30 110,5');
  assertEqual(m.y(100), 5);
});

test('courbe : une valeur seule, ou des bornes égales, ne divisent pas par zéro', () => {
  assertEqual(curveModel([40], box).points, [{ x: 10, y: 35 }]);
  assertEqual(curveModel([7, 7], { ...box, min: 7, max: 7 }).line, '10,30 110,30');
});

test('surface : un seul côté de la ligne, coupée où la courbe la traverse', () => {
  const points = [{ x: 0, y: 0 }, { x: 10, y: 20 }];
  assertEqual(curveArea(points, 10, true), 'M0,10 L0,0 L5,10 L10,10 L10,10 Z');
  assertEqual(curveArea(points, 10, false), 'M0,10 L0,10 L5,10 L10,20 L10,10 Z');
});

const hist = { start: 1200, points: [{ rating: 1216, delta: 16, at: 1 }, { rating: 1203, delta: -13, at: 2 }, { rating: 1230, delta: 27, at: 3 }] };

test('courbe Elo : un point par partie, des graduations rondes', () => {
  const m = ratingChartModel(hist, 420, 180);
  assertEqual(m.points.map(p => p.rating), [1200, 1216, 1203, 1230]);
  assertEqual(m.ticks.map(t => t.value), [1150, 1200, 1250]);
  assertEqual([m.points[0].x, m.points[3].x], [44, 408]);
  assertEqual(m.points[2].delta, -13);
  assertEqual(m.points[0].at, null, 'le départ n’a pas de date');
});

test('courbe Elo : grand écart tous les 100 points, aucune partie, un seul point', () => {
  const wide = ratingChartModel({ start: 1200, points: [{ rating: 1520, delta: 320, at: 1 }] }, 420, 180);
  assertEqual(wide.ticks.map(t => t.value), [1200, 1300, 1400, 1500]);
  assertEqual(ratingChartModel({ start: 1300, points: [] }, 420, 180).points.length, 1);
});
