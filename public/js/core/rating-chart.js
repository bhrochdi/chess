'use strict';
/* ===================== Courbe Elo =====================
   ratingChartModel() calcule la géométrie (pur, testé en Node) ; ratingChartSvg() en fait un dessin SVG. Le
   dessin n'a ni script ni style en ligne : couleurs et traits viennent de la feuille de style (.elo-*). */

/* history : { start, points: [{ rating, delta, at }] } de l'API ratingHistory. Le point 0 est le classement avant la
   première partie ; les suivants, les parties dans l'ordre. Abscisses régulières (une partie = un pas), ordonnées
   entre le plus bas et le plus haut classement, avec une marge. Une courbe plate est centrée. */
function ratingChartModel(history, width, height, pad) {
  const values = [history.start].concat(history.points.map(p => p.rating));
  const min = Math.min(...values);
  const max = Math.max(...values);
  const innerW = width - 2 * pad;
  const innerH = height - 2 * pad;
  const step = values.length > 1 ? innerW / (values.length - 1) : 0;
  const yOf = v => max === min ? pad + innerH / 2 : pad + innerH * (1 - (v - min) / (max - min));
  const points = values.map((rating, i) => ({
    x: Math.round((pad + i * step) * 10) / 10,
    y: Math.round(yOf(rating) * 10) / 10,
    rating,
    delta: i === 0 ? 0 : history.points[i - 1].delta,
    at: i === 0 ? null : history.points[i - 1].at
  }));
  return { points, min, max, path: points.map((p, i) => (i ? 'L' : 'M') + p.x + ' ' + p.y).join(' ') };
}

function ratingChartSvg(history) {
  const W = 320, H = 130, PAD = 18;
  const m = ratingChartModel(history, W, H, PAD);
  const dots = m.points.map((p, i) => {
    const sign = p.delta > 0 ? '+' : '';
    const when = p.at ? ' · ' + new Date(p.at).toLocaleDateString('fr-FR') : '';
    const text = i === 0 ? 'Départ : ' + p.rating : p.rating + ' (' + sign + p.delta + ')' + when;
    const cls = i === 0 ? 'elo-dot' : p.delta > 0 ? 'elo-dot up' : p.delta < 0 ? 'elo-dot down' : 'elo-dot';
    return '<circle class="' + cls + '" cx="' + p.x + '" cy="' + p.y + '" r="3.5"><title>' + esc(text) + '</title></circle>';
  }).join('');
  const last = m.points[m.points.length - 1];
  return '<svg class="elo-chart" viewBox="0 0 ' + W + ' ' + H + '" role="img" aria-label="Courbe du classement Elo : de '
    + history.start + ' à ' + last.rating + ' en ' + history.points.length + ' parties">'
    + '<text class="elo-axis" x="' + PAD + '" y="11">' + m.max + '</text>'
    + '<text class="elo-axis" x="' + PAD + '" y="' + (H - 3) + '">' + m.min + '</text>'
    + '<path class="elo-line" d="' + m.path + '" fill="none"/>' + dots + '</svg>';
}
