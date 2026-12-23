'use strict';
/* ===================== Analyse de partie =====================
   Fonctions pures sur l'analyse reçue de api/analysis.php :
   { depth, startEval, plies: [{ uci, san, eval, loss, mark?, best? }], summary: { w, b } }.
   Les notes sont en centipions, vues des Blancs, bornées à ±ANALYSIS_CAP. */

const ANALYSIS_CAP = 1000;
const ANALYSIS_MAX_PLIES = 80;   // au-delà, le serveur refuse l'analyse
const ANALYSIS_MARK_CLASS = { '?!': 'inacc', '?': 'mist', '??': 'blun' };

/* Annotation de chaque demi-coup ('' si le coup est bon), alignée sur la feuille de partie. */
function analysisMarks(analysis) {
  return analysis ? analysis.plies.map(p => p.mark || '') : [];
}

/* Centipions → pions, à la française : 320 → « 3,2 ». */
function formatPawns(cp) {
  return (Math.abs(cp) / 100).toFixed(1).replace('.', ',');
}

/* Courbe des notes : de la position de départ au dernier coup, plus un point cliquable par coup annoté.
   Le haut du cadre est un avantage maximal des Blancs, le bas celui des Noirs, la ligne médiane l'égalité. */
function analysisChartModel(analysis, width, height) {
  const evals = [analysis.startEval, ...analysis.plies.map(p => p.eval)];
  const x = i => (evals.length === 1 ? 0 : (i / (evals.length - 1)) * width);
  const y = v => height / 2 - (Math.max(-ANALYSIS_CAP, Math.min(ANALYSIS_CAP, v)) / ANALYSIS_CAP) * (height / 2);
  const r = n => Math.round(n * 10) / 10;
  const points = evals.map((v, i) => r(x(i)) + ',' + r(y(v)));
  const dots = [];
  analysis.plies.forEach((p, i) => {
    if (p.mark) dots.push({ ply: i + 1, x: r(x(i + 1)), y: r(y(p.eval)), mark: p.mark });
  });
  return {
    line: points.join(' '),
    area: 'M' + r(x(0)) + ',' + r(height / 2) + ' L' + points.join(' L') + ' L' + r(x(evals.length - 1)) + ',' + r(height / 2) + ' Z',
    mid: r(height / 2),
    dots
  };
}

/* example : une image d'exemple, dont les points ne mènent nulle part. */
function analysisChartSvg(analysis, width, height, example = false) {
  const m = analysisChartModel(analysis, width, height);
  const dots = m.dots.map(d =>
    '<circle class="an-dot ' + ANALYSIS_MARK_CLASS[d.mark] + '" cx="' + d.x + '" cy="' + d.y + '" r="3.2"' + (example ? '/>' :
    ' data-ply="' + d.ply + '" tabindex="0" role="button"' +
    ' aria-label="Coup ' + d.ply + ' annoté ' + d.mark + '"><title>Coup ' + d.ply + ' ' + d.mark + '</title></circle>')).join('');
  return '<svg viewBox="0 0 ' + width + ' ' + height + '" width="100%" preserveAspectRatio="none" role="img" aria-label="' + (example ? 'Exemple de courbe de l’avantage' : 'Courbe de l’avantage au fil de la partie') + '">' +
    '<path class="an-area" d="' + m.area + '"/>' +
    '<line class="an-mid" x1="0" x2="' + width + '" y1="' + m.mid + '" y2="' + m.mid + '"/>' +
    '<polyline class="an-line" points="' + m.line + '"/>' + dots + '</svg>';
}

/* Ce qu'on dit du coup affiché (rang ply, 1 = premier coup) ; null au départ. Un coup sans annotation n'a pas de « meilleur coup ». */
function analysisNote(analysis, ply) {
  const p = analysis && analysis.plies[ply - 1];
  if (!p) return null;
  return { san: p.san, mark: p.mark || '', loss: p.loss, best: p.best ? p.best.san : null };
}

/* Bilan d'un camp : écart moyen au meilleur coup, en pions, et nombre de coups annotés. */
function analysisSummaryRow(label, side) {
  return {
    label,
    average: side.acpl === null ? '—' : formatPawns(side.acpl),
    inaccuracies: side.inaccuracies,
    mistakes: side.mistakes,
    blunders: side.blunders
  };
}
