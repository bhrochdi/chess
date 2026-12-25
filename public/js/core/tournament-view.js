'use strict';
/* ===================== Affichage d'un tournoi reçu du serveur =====================
   Partagé par la vue Tournois et l'administration. */
function statutLabelTourn(s) {
  return s === 'inscriptions' ? tx('Inscriptions ouvertes') : s === 'en-cours' ? tx('En cours') : tx('Terminé');
}
function tcLabelTourn(tc) {
  if (!tc) return tx('sans pendule');
  return Math.round(tc.base / 60) + ' min' + (tc.inc ? ' + ' + tc.inc + ' s' : '');
}
function formatLabelTourn(f) {
  return f === 'elimination' ? tx('Élimination directe') : f === 'suisse' ? tx('Système suisse') : tx('Toutes rondes');
}
/* Le déroulement, en une phrase. Les appariements sont calculés par le serveur (src/Tournament/). */
function formatWords(f) {
  return f === 'elimination' ? tx('À chaque ronde, le vainqueur continue et le perdant quitte le tournoi.')
    : f === 'suisse' ? tx('À chaque ronde, tu affrontes le joueur le mieux classé que tu n’as pas encore rencontré. Un exempt marque un point.')
    : tx('Chacun rencontre tous les autres, une fois.');
}
const statusChip = s => '<span class="chip ' + s + '">' + statutLabelTourn(s) + '</span>';
function rondeWords(T) {
  if (T.status !== 'en-cours') return '';
  const total = T.format === 'round-robin' ? T.rounds.length : T.format === 'suisse' ? T.plannedRounds : 0;
  return total ? tx('{0} sur {1}', T.currentRound, total) : String(T.currentRound);
}

/* tag : « h1 » sur la page du tournoi, dont le nom est le titre ; « h2 » dans une carte de l'administration. */
function tournamentHeader(T, tag) {
  const head = document.createElement('div');
  head.className = 'tourn-head';
  const facts = [[tx('Format'), formatLabelTourn(T.format)], [tx('Cadence'), tcLabelTourn(T.tc)], [tx('Inscrits'), String(T.players.length)]];
  if (rondeWords(T)) facts.push([tx('Ronde'), rondeWords(T)]);
  head.innerHTML = '<' + tag + '>' + esc(T.name) + '</' + tag + '><p>' + statusChip(T.status) + '</p>' +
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
    section(tx('Classement du tournoi'), '<table class="ranking"><thead><tr>' + [tx('Rang'), tx('Joueur'), tx('Points'), tx('Parties'), tx('Victoires')]
      .map(name => '<th scope="col">' + name + '</th>').join('') + '</tr></thead><tbody>' + T.standings.map((c, i) =>
      '<tr' + (meId && c.player.id === meId ? ' class="me"' : '') + '><td>' + (i + 1) + '</td><td>' + player(c.player) + '</td><td>' + c.points +
      '</td><td>' + c.played + '</td><td>' + c.wins + '</td></tr>').join('') + '</tbody></table>');
  }
  /* La ronde en cours d'abord, puis les précédentes ; en toutes rondes, les suivantes à la fin. */
  const order = r => (r.number <= T.currentRound ? T.currentRound - r.number : r.number);
  for (const round of [...T.rounds].sort((a, b) => order(a) - order(b))) {
    const part = section(round.number === T.currentRound && T.status === 'en-cours' ? tx('Ronde {0}, en cours', round.number) : tx('Ronde {0}', round.number), '');
    for (const p of round.pairings) {
      const row = document.createElement('div');
      const mine = meId && ((p.white && p.white.id === meId) || (p.black && p.black.id === meId));
      row.className = 'item' + (mine ? ' mine' : '');
      const name = s => (s ? player(s) : tx('exempt'));
      row.innerHTML = '<span>' + name(p.white) + ' – ' + name(p.black) + ' <strong>' + (p.result || '') + '</strong></span>';
      pairingActions(round, p, row);
      part.appendChild(row);
    }
  }
  section(tx('Joueurs inscrits'), '<p>' + (T.players.length ? T.players.map(player).join(', ') : tx('Aucun inscrit pour l’instant : sois le premier, puis partage la page.')) + '</p>');
}
