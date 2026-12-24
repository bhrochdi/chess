'use strict';
/* ============================================================
   JOUEUR — ce que l'écran dit d'un joueur : ancienneté, progression de l'Elo, dernières parties. Le serveur compte et
   classe ; ici, des phrases. Sans DOM, testé en Node.
============================================================ */

/* Adresse du profil public d'un joueur. */
const playerPath = id => '/joueur/' + encodeURIComponent(id);

const sameDay = (a, b) => new Date(a).toDateString() === new Date(b).toDateString();

/* « Membre depuis aujourd'hui », « Membre depuis décembre 2026 ». */
function memberSince(createdAt, now) {
  return sameDay(createdAt, now) ? tx('Membre depuis aujourd’hui')
    : tx('Membre depuis {0}', new Date(createdAt).toLocaleDateString(langInfo().locale, { month: 'long', year: 'numeric' }));
}

/* Écart de la dernière partie classée. history : { start, points } de l'API ratingHistory ; sans partie, null. */
function lastEloChange(history) {
  if (!history.points.length) return null;
  const delta = history.points[history.points.length - 1].delta;
  return { text: delta ? tx('{0} à la dernière partie', delta > 0 ? '+' + delta : '−' + -delta) : tx('Inchangé à la dernière partie'), tone: delta > 0 ? 'win' : delta < 0 ? 'loss' : 'draw' };
}

/* Les deux bouts de la courbe : combien de parties elle couvre, et le jour de la dernière. */
function eloSpan(history, now) {
  const n = history.points.length, last = history.points[n - 1].at;
  return {
    from: n > 1 ? txn(n, 'il y a {n} partie', 'il y a {n} parties') : tx('avant la partie'),
    to: sameDay(last, now) ? tx('aujourd’hui') : new Date(last).toLocaleDateString(langInfo().locale, { day: 'numeric', month: 'short', year: 'numeric' })
  };
}

/* Une partie terminée vue par le joueur id : son résultat et son adversaire. */
function gameSeenBy(game, id) {
  const outcome = historyOutcome(game, id);
  return { label: outcome.label, tone: outcome.tone, opponent: game.white && game.white.id === id ? game.black : game.white };
}
