'use strict';
/* ===================== Courbes =====================
   Une seule géométrie pour la courbe de l'avantage (analysis.js) et celle du classement Elo. curveModel, curveArea et
   ratingChartModel sont purs, testés en Node ; les dessins n'ont ni script ni style en ligne : couleurs et traits
   viennent de la feuille de style (.an-*, .elo-*). */

/* Abscisses régulières (un coup, une partie = un pas), ordonnées entre min et max ; scale transforme une valeur avant
   de la placer. Bornes égales : tout est centré. y(v) donne l'ordonnée d'une valeur quelconque (graduation, égalité). */
function curveModel(values, { width, height, pad, min, max, scale = v => v }) {
  const round = n => Math.round(n * 10) / 10;
  const innerW = width - pad.left - pad.right;
  const innerH = height - pad.top - pad.bottom;
  const x = i => round(pad.left + (values.length > 1 ? (i / (values.length - 1)) * innerW : 0));
  const y = v => round(max === min ? pad.top + innerH / 2
    : pad.top + innerH * (1 - (Math.max(min, Math.min(max, scale(v))) - min) / (max - min)));
  const points = values.map((v, i) => ({ x: x(i), y: y(v) }));
  return { points, y, line: points.map(p => p.x + ',' + p.y).join(' ') };
}

/* Surface entre la courbe et l'horizontale base, d'un seul côté : above, ce qui est au-dessus ; sinon, au-dessous. */
function curveArea(points, base, above) {
  const kept = y => (above ? Math.min(y, base) : Math.max(y, base));
  const path = ['M' + points[0].x + ',' + base];
  points.forEach((p, i) => {
    const before = points[i - 1];
    if (before && (before.y - base) * (p.y - base) < 0) {
      const crossing = before.x + ((base - before.y) / (p.y - before.y)) * (p.x - before.x);
      path.push(Math.round(crossing * 10) / 10 + ',' + base);
    }
    path.push(p.x + ',' + kept(p.y));
  });
  return path.join(' L') + ' L' + points[points.length - 1].x + ',' + base + ' Z';
}

/* history : { start, points: [{ rating, delta, at }] } de l'API ratingHistory. Le point 0 est le classement avant la
   première partie ; les suivants, les parties dans l'ordre. Graduations rondes : tous les 50 points, ou 100 si
   l'écart est grand. */
function ratingChartModel(history, width, height) {
  const values = [history.start].concat(history.points.map(p => p.rating));
  const min = Math.floor((Math.min(...values) - 20) / 50) * 50;
  const max = Math.ceil((Math.max(...values) + 20) / 50) * 50;
  const curve = curveModel(values, { width, height, pad: { left: 44, right: 12, top: 12, bottom: 12 }, min, max });
  const step = (max - min) / 50 > 4 ? 100 : 50;
  const ticks = [];
  for (let v = Math.ceil(min / step) * step; v <= max; v += step) ticks.push({ value: v, y: curve.y(v) });
  return {
    ticks,
    line: curve.line,
    area: curveArea(curve.points, height - 12, true),
    points: curve.points.map((p, i) => ({
      x: p.x, y: p.y, rating: values[i],
      delta: i === 0 ? 0 : history.points[i - 1].delta,
      at: i === 0 ? null : history.points[i - 1].at
    }))
  };
}

/* W et H : la taille à l'écran, pour que les textes et les traits gardent la leur. */
function ratingChartSvg(history, W, H) {
  const m = ratingChartModel(history, W, H);
  const last = m.points[m.points.length - 1];
  const dots = m.points.map((p, i) => {
    const sign = p.delta > 0 ? '+' : '';
    const when = p.at ? ' · ' + new Date(p.at).toLocaleDateString(langInfo().locale) : '';
    const text = i === 0 ? tx('Départ : {0}', p.rating) : p.rating + ' (' + sign + p.delta + ')' + when;
    const cls = 'elo-dot' + (p === last ? ' last' : p.delta > 0 ? ' up' : p.delta < 0 ? ' down' : '');
    return '<circle class="' + cls + '" cx="' + p.x + '" cy="' + p.y + '" r="5"><title>' + esc(text) + '</title></circle>';
  }).join('');
  const grid = m.ticks.map(t => '<line class="elo-grid" x1="44" x2="' + (W - 12) + '" y1="' + t.y + '" y2="' + t.y + '"/>' +
    '<text class="elo-axis" x="36" y="' + (t.y + 4) + '" text-anchor="end">' + t.value + '</text>').join('');
  return '<svg class="elo-chart" viewBox="0 0 ' + W + ' ' + H + '" role="img" aria-label="'
    + txn(history.points.length, 'Courbe du classement Elo : de {0} à {1} en {n} partie', 'Courbe du classement Elo : de {0} à {1} en {n} parties', history.start, last.rating) + '">'
    + grid + '<path class="elo-area" d="' + m.area + '"/><polyline class="elo-line" points="' + m.line + '"/>' + dots + '</svg>';
}
