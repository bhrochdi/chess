// Analyse de partie : fonctions pures de js/core/analysis.js.
loadScript('public/js/core/util.js');
loadScript('public/js/core/analysis.js');

const sample = {
  depth: 3,
  startEval: 20,
  plies: [
    { uci: 'e2e4', san: 'e4', eval: 40, loss: 10 },
    { uci: 'e7e5', san: 'e5', eval: 0, loss: 40 },
    { uci: 'd1h5', san: 'Qh5', eval: -300, loss: 300, mark: '?', best: { uci: 'g1f3', san: 'Nf3' } },
    { uci: 'b8c6', san: 'Nc6', eval: 1500, loss: 1800, mark: '??', best: { uci: 'g8f6', san: 'Nf6' } }
  ],
  summary: { w: { acpl: 155, inaccuracies: 0, mistakes: 1, blunders: 0 }, b: { acpl: null, inaccuracies: 0, mistakes: 0, blunders: 1 } }
};

test('les annotations suivent la feuille de partie, vides pour un bon coup', () => {
  assertEqual(analysisMarks(sample), ['', '', '?', '??']);
  assertEqual(analysisMarks(null), []);
});

test('les centipions se disent en pions, à la française', () => {
  assertEqual(formatPawns(320), '3,2');
  assertEqual(formatPawns(-45), '0,5');
  assertEqual(formatPawns(0), '0,0');
});

test('la courbe part du départ, resserre les grands écarts et marque les coups annotés', () => {
  const m = analysisChartModel(sample, 412, 116);            // marges de 6 et 8 : 400 × 100 utiles
  assertEqual(m.points.length, 5);
  assertEqual(m.mid, 58);
  assertEqual(m.points[0], { x: 6, y: 56 });                 // +20 : un peu au-dessus de l'égalité
  assertEqual(m.points[3].x, 306);
  assertEqual(m.points[3].y > 80 && m.points[3].y < 90, true, '-300 : nettement chez les Noirs');
  assertEqual(m.points[4].y < 9, true, 'un gain décisif touche presque le haut');
  assertEqual(m.dots.map(d => [d.ply, d.mark]), [[3, '?'], [4, '??']]);
});

test('une partie d’un seul coup se dessine sans diviser par zéro', () => {
  const m = analysisChartModel({ startEval: 0, plies: [{ uci: 'e2e4', san: 'e4', eval: 0, loss: 0 }] }, 112, 56);
  assertEqual(m.line, '6,28 106,28');
});

test('le dessin porte un point par coup annoté, son signe, et le coup affiché', () => {
  const svg = analysisChartSvg(sample, 300, 90, { current: 3 });
  assertEqual((svg.match(/class="an-dot /g) || []).length, 2);
  assertEqual(svg.includes('data-ply="3"') && svg.includes('aria-label="Coup 4, gaffe"'), true);
  assertEqual(svg.includes('an-dot mist on') && svg.includes('class="an-here"'), true);
  const example = analysisChartSvg(sample, 300, 90, { example: true });
  assertEqual(/data-ply|tabindex/.test(example), false, 'un exemple n’est pas cliquable');
});

test('un appui sur la courbe vise le coup annoté proche, sinon le coup le plus proche', () => {
  const m = analysisChartModel(sample, 412, 116);
  assertEqual(plyAtX(m, 298), 3);
  assertEqual(plyAtX(m, 120), 1);
  assertEqual(plyAtX(m, 0), 0);
  assertEqual(plyAtX(m, 999), 4);
});

test('d’un coup annoté à l’autre', () => {
  assertEqual(markedPly(sample, 0, 1), 3);
  assertEqual(markedPly(sample, 3, 1), 4);
  assertEqual(markedPly(sample, 4, 1), null);
  assertEqual(markedPly(sample, 4, -1), 3);
  assertEqual(markedPly(sample, 3, -1), null);
});

test('l’échiquier reçoit le signe et le meilleur coup, seulement pour un coup annoté', () => {
  assertEqual(boardHint(sample, 3), { mark: '?', square: 'h5', best: 'g1f3' });
  assertEqual(boardHint(sample, 1), null);
  assertEqual(boardHint(sample, 0), null);
  assertEqual(boardHint(null, 1), null);
});

test('un coup se nomme avec son numéro et son camp', () => {
  assertEqual(plyLabel(11, 'Nxe5'), '6. Cxe5');
  assertEqual(plyLabel(10, 'Bh5'), '5… Fh5');
});

test('la note d’un coup donne la perte et le meilleur coup seulement s’il est annoté', () => {
  assertEqual(analysisNote(sample, 3), { san: 'Qh5', mark: '?', loss: 300, best: 'Nf3' });
  assertEqual(analysisNote(sample, 1), { san: 'e4', mark: '', loss: 10, best: null });
  assertEqual(analysisNote(sample, 0), null);
  assertEqual(analysisNote(sample, 5), null);
  assertEqual(analysisNote(null, 1), null);
});

test('le bilan d’un camp sans coup affiche un tiret', () => {
  assertEqual(analysisSummaryRow('Blancs', sample.summary.w).average, '1,6');
  assertEqual(analysisSummaryRow('Noirs', sample.summary.b).average, '—');
  assertEqual(analysisSummaryRow('Noirs', sample.summary.b).blunders, 1);
});
