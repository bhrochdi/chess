// Flèche du meilleur coup sur l'échiquier (public/js/core/server-board.js).
loadScript('public/js/core/server-board.js');

const xy = (points, i) => points.split(' ')[i].split(',').map(Number);
const square = name => ({ r: 8 - +name[1], c: name.charCodeAt(0) - 97 });

test('flèche : part du centre de la case de départ, pointe dans la case d’arrivée', () => {
  const points = arrowPoints(square('e2'), square('e4'), false);
  assertEqual(points.split(' ').length, 7);
  assertEqual([xy(points, 0), xy(points, 6)], [[4.6, 6.5], [4.4, 6.5]]);
  assertEqual(xy(points, 3), [4.5, 4.38], 'la pointe dépasse à peine le centre de e4');
});

test('flèche : même coup, échiquier retourné, dessin tourné d’un demi-tour', () => {
  const white = arrowPoints(square('g1'), square('f3'), false);
  const black = arrowPoints(square('g1'), square('f3'), true);
  for (let i = 0; i < 7; i++) {
    const [x, y] = xy(white, i), [u, v] = xy(black, i);
    assertEqual([Math.abs(x + u - 8) < 0.02, Math.abs(y + v - 8) < 0.02], [true, true], 'sommet ' + i);
  }
});
