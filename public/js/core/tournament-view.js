'use strict';
/* ===================== Affichage d'un tournoi reçu du serveur =====================
   Partagé par la vue Tournois et l'administration. */
function statutLabelTourn(s) {
  return s === 'inscriptions' ? 'Inscriptions ouvertes' : s === 'en-cours' ? 'En cours' : 'Terminé';
}
function tcLabelTourn(tc) {
  if (!tc) return 'sans pendule';
  return Math.round(tc.base / 60) + ' min' + (tc.inc ? ' + ' + tc.inc + ' s' : '');
}
function formatLabelTourn(f) {
  return f === 'elimination' ? 'Élimination directe' : f === 'suisse' ? 'Système suisse' : 'Toutes rondes';
}
/* Le déroulement, en une phrase. Les appariements sont calculés par le serveur (src/Tournament/). */
function formatWords(f) {
  return f === 'elimination' ? 'À chaque ronde, le vainqueur continue et le perdant quitte le tournoi.'
    : f === 'suisse' ? 'À chaque ronde, tu affrontes le joueur le mieux classé que tu n’as pas encore rencontré. Un exempt marque un point.'
    : 'Chacun rencontre tous les autres, une fois.';
}
const statusChip = s => '<span class="chip ' + s + '">' + statutLabelTourn(s) + '</span>';
function rondeWords(T) {
  if (T.status !== 'en-cours') return '';
  const total = T.format === 'round-robin' ? T.rounds.length : T.format === 'suisse' ? T.plannedRounds : 0;
  return T.currentRound + (total ? ' sur ' + total : '');
}

function tournamentHeader(T) {
  const head = document.createElement('div');
  head.className = 'tourn-head';
  const facts = [['Format', formatLabelTourn(T.format)], ['Cadence', tcLabelTourn(T.tc)], ['Inscrits', String(T.players.length)]];
  if (rondeWords(T)) facts.push(['Ronde', rondeWords(T)]);
  head.innerHTML = '<h2>' + esc(T.name) + '</h2><p>' + statusChip(T.status) + '</p>' +
    (T.description ? '<p>' + esc(T.description) + '</p>' : '') + '<p>' + formatWords(T.format) + '</p>' +
    '<dl class="facts">' + facts.map(([k, v]) => '<div><dt>' + k + '</dt><dd>' + v + '</dd></div>').join('') + '</dl>';
  return head;
}

/* Inscrits, rondes et classement. pairingActions(round, pairing, row) ajoute les boutons d'une rencontre. */
function renderTournamentBody(box, T, pairingActions) {
  const meId = currentUser ? currentUser.id : null;
  const player = p => '<a href="#' + playerPath(p.id) + '">' + esc(p.pseudo) + '</a>';
  const section = (title, html) => {
    const el = document.createElement('section');
    el.className = 'tourn-part';
    el.innerHTML = '<h3>' + title + '</h3>' + html;
    box.appendChild(el);
    return el;
  };
  if (T.standings.length && T.status !== 'inscriptions') {
    section('Classement', '<table class="ranking"><thead><tr><th scope="col">Rang</th><th scope="col">Joueur</th><th scope="col">Points</th>' +
      '<th scope="col">Parties</th><th scope="col">Victoires</th></tr></thead><tbody>' + T.standings.map((c, i) =>
      '<tr' + (meId && c.player.id === meId ? ' class="me"' : '') + '><td>' + (i + 1) + '</td><td>' + player(c.player) + '</td><td>' + c.points +
      '</td><td>' + c.played + '</td><td>' + c.wins + '</td></tr>').join('') + '</tbody></table>');
  }
  /* La ronde en cours d'abord, puis les précédentes ; en toutes rondes, les suivantes à la fin. */
  const order = r => (r.number <= T.currentRound ? T.currentRound - r.number : r.number);
  for (const round of [...T.rounds].sort((a, b) => order(a) - order(b))) {
    const part = section('Ronde ' + round.number + (round.number === T.currentRound && T.status === 'en-cours' ? ', en cours' : ''), '');
    for (const p of round.pairings) {
      const row = document.createElement('div');
      const mine = meId && ((p.white && p.white.id === meId) || (p.black && p.black.id === meId));
      row.className = 'item' + (mine ? ' mine' : '');
      const name = s => (s ? player(s) : 'exempt');
      row.innerHTML = '<span>' + name(p.white) + ' – ' + name(p.black) + ' <strong>' + (p.result || '') + '</strong></span>';
      pairingActions(round, p, row);
      part.appendChild(row);
    }
  }
  section('Joueurs inscrits', '<p>' + (T.players.length ? T.players.map(player).join(', ') : 'Aucun inscrit pour l’instant : sois le premier, puis partage la page.') + '</p>');
}
