'use strict';
/* ===================== Analyse de partie =====================
   Fonctions pures sur l'analyse reçue de api/analysis.php :
   { depth, startEval, plies: [{ uci, san, eval, loss, mark?, best? }], summary: { w, b } }.
   Les notes sont en centipions, vues des Blancs, bornées à ±ANALYSIS_CAP. */

const ANALYSIS_CAP = 1000;
const ANALYSIS_MAX_PLIES = 80;   // au-delà, le serveur refuse l'analyse
const ANALYSIS_MARK_CLASS = { '?!': 'inacc', '?': 'mist', '??': 'blun' };
const ANALYSIS_MARK_NAME = { '?!': tx('imprécision'), '?': tx('erreur'), '??': tx('gaffe') };

/* Annotation de chaque demi-coup ('' si le coup est bon), alignée sur la feuille de partie. */
function analysisMarks(analysis) {
  return analysis ? analysis.plies.map(p => p.mark || '') : [];
}

/* Centipions → pions, avec la décimale de la langue : 320 → « 3,2 ». */
function formatPawns(cp) {
  return (Math.abs(cp) / 100).toFixed(1).replace('.', langInfo().decimal);
}

/* Une note se lit comme une chance de gain : au-delà de quelques pions, l'échelle se resserre. */
const advantage = cp => 1000 * (2 / (1 + Math.exp(-0.004 * cp)) - 1);

/* Courbe des notes : de la position de départ au dernier coup, plus un point par coup annoté. Le haut du cadre est un
   avantage décisif des Blancs, le bas celui des Noirs, mid la ligne d'égalité. */
function analysisChartModel(analysis, width, height) {
  const evals = [analysis.startEval, ...analysis.plies.map(p => p.eval)];
  const curve = curveModel(evals, { width, height, pad: { left: 6, right: 6, top: 8, bottom: 8 }, min: -1000, max: 1000, scale: advantage });
  const mid = curve.y(0);
  const dots = [];
  analysis.plies.forEach((p, i) => {
    if (p.mark) dots.push({ ply: i + 1, x: curve.points[i + 1].x, y: curve.points[i + 1].y, mark: p.mark });
  });
  return { points: curve.points, line: curve.line, white: curveArea(curve.points, mid, true), black: curveArea(curve.points, mid, false), mid, dots };
}

/* current : demi-coup affiché, marqué d'un trait. example : une image d'exemple, dont les points ne mènent nulle part. */
function analysisChartSvg(analysis, width, height, { current = null, example = false } = {}) {
  const m = analysisChartModel(analysis, width, height);
  const dots = m.dots.map(d => {
    const labelY = d.y < 26 ? d.y + 19 : d.y - 10;
    return '<g class="an-dot ' + ANALYSIS_MARK_CLASS[d.mark] + (d.ply === current ? ' on' : '') + '"' +
      (example ? '' : ' data-ply="' + d.ply + '" tabindex="0" role="button" aria-label="' + tx('Coup {0}, {1}', d.ply, ANALYSIS_MARK_NAME[d.mark]) + '"') + '>' +
      '<circle cx="' + d.x + '" cy="' + d.y + '" r="' + (d.ply === current ? 6 : 4.5) + '"/>' +
      '<text x="' + Math.max(12, Math.min(width - 12, d.x)) + '" y="' + labelY + '" text-anchor="middle">' + d.mark + '</text></g>';
  }).join('');
  const here = current && m.points[current];
  return '<svg viewBox="0 0 ' + width + ' ' + height + '" ' + (example ? 'role="img" aria-label="' + tx('Exemple de courbe de l’avantage') : 'role="group" aria-label="' + tx('Courbe de l’avantage au fil de la partie')) + '">' +
    '<path class="an-white" d="' + m.white + '"/><path class="an-black" d="' + m.black + '"/>' +
    '<line class="an-mid" x1="0" x2="' + width + '" y1="' + m.mid + '" y2="' + m.mid + '"/>' +
    (here ? '<line class="an-here" x1="' + here.x + '" x2="' + here.x + '" y1="4" y2="' + (height - 4) + '"/>' : '') +
    '<polyline class="an-line" points="' + m.line + '"/>' + dots + '</svg>';
}

/* Demi-coup visé par un appui à l'abscisse x : le coup annoté le plus proche s'il est à moins de 14 points, sinon le
   coup le plus proche. La courbe reste ainsi utilisable du doigt, même quand 80 coups tiennent sur un téléphone. */
function plyAtX(model, x) {
  const near = (best, p) => (best === null || Math.abs(p.x - x) < Math.abs(best.x - x) ? p : best);
  const dot = model.dots.reduce(near, null);
  if (dot && Math.abs(dot.x - x) <= 14) return dot.ply;
  return model.points.indexOf(model.points.reduce(near, null));
}

/* Coup annoté suivant (step 1) ou précédent (step -1) à partir du demi-coup ply ; null s'il n'y en a plus. */
function markedPly(analysis, ply, step) {
  const marked = analysis.plies.map((p, i) => (p.mark ? i + 1 : 0)).filter(Boolean);
  const found = step > 0 ? marked.find(n => n > ply) : marked.filter(n => n < ply).pop();
  return found || null;
}

/* Ce que l'échiquier montre d'un coup annoté : le signe sur sa case d'arrivée, une flèche pour le meilleur coup. */
function boardHint(analysis, ply) {
  const p = analysis && analysis.plies[ply - 1];
  if (!p || !p.mark) return null;
  return { mark: p.mark, square: p.uci.slice(2, 4), best: p.best ? p.best.uci.slice(0, 4) : null };
}

/* « 6. Cxe5 » pour les Blancs, « 5… Fh5 » pour les Noirs. */
function plyLabel(ply, san) {
  return Math.ceil(ply / 2) + (ply % 2 ? '. ' : '… ') + sanText(san);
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
