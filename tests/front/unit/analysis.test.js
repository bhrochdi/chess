// Analyse de partie : fonctions pures de js/core/analysis.js.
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

test('la courbe part du départ, borne les notes et marque les coups annotés', () => {
  const m = analysisChartModel(sample, 400, 100);
  assertEqual(m.line.split(' ').length, 5);
  assertEqual(m.line.split(' ')[0], '0,49');            // +20 : un peu au-dessus de la ligne médiane (50)
  assertEqual(m.line.split(' ')[4], '400,0');           // 1500 est borné à 1000 : tout en haut
  assertEqual(m.mid, 50);
  assertEqual(m.dots.map(d => [d.ply, d.mark]), [[3, '?'], [4, '??']]);
  assertEqual(m.dots[0].x, 300);
  assertEqual(m.dots[0].y, 65);                         // -300 : sous la ligne médiane
});

test('une partie d’un seul coup se dessine sans diviser par zéro', () => {
  const m = analysisChartModel({ startEval: 0, plies: [{ uci: 'e2e4', san: 'e4', eval: 0, loss: 0 }] }, 100, 40);
  assertEqual(m.line, '0,20 100,20');
});

test('le dessin porte un point cliquable par coup annoté, avec son rang', () => {
  const svg = analysisChartSvg(sample, 300, 90);
  assertEqual((svg.match(/class="an-dot /g) || []).length, 2);
  assertEqual(svg.includes('data-ply="3"') && svg.includes('data-ply="4"'), true);
  assertEqual(svg.includes('an-dot mist') && svg.includes('an-dot blun'), true);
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
