'use strict';
/* ===================== État de partie reçu du serveur =====================
   Fonctions pures : pendule affichée, choix de l'état le plus récent, textes de fin. */

const AI_LEVEL_NAMES = { 'ai-2': tx('débutant'), 'ai-3': tx('club'), 'ai-4': tx('maître') };
const tcText = tc => tc ? (tc.base / 60) + ' min' + (tc.inc ? ' + ' + tc.inc + ' s' : '') : tx('sans pendule');
/* « , Échecs960 » après la cadence d'une partie d'échecs960 ; rien aux échecs classiques. */
const variantTag = g => g.variant === 'chess960' ? ', ' + tx('Échecs960') : '';

/* Réglages d'une partie sur cet écran, en une ligne : « Débutant · Blancs · sans pendule ». Sans niveau (à deux),
   seule la cadence compte. s : { level, color, variant, tc }. */
function settingsText(s) {
  const level = s.level && AI_LEVEL_NAMES[s.level];
  const parts = level ? [level[0].toUpperCase() + level.slice(1), { w: tx('Blancs'), b: tx('Noirs') }[s.color] || tx('couleur au hasard')] : [];
  parts.push(tcText(s.tc));
  if (s.variant === 'chess960') parts.push(tx('Échecs960'));
  return parts.join(' · ');
}

/* Où en est une partie contre l'ordinateur, dit au joueur. thinking : son coup est parti, la réponse arrive. */
function aiStatusText(game, thinking) {
  if (thinking) return tx('L’ordinateur réfléchit…');
  if (game.turn !== game.yourColor) return tx('Au tour de l’ordinateur.');
  if (game.yourColor === 'w' && !game.moves.length) return tx('À toi : tu as les Blancs. Touche un pion pour commencer.');
  if (game.yourColor === 'b' && game.moves.length === 1) return tx('À toi : tu as les Noirs.');
  return tx('À toi.');
}

/* Temps restant d'un camp à l'instant now, à partir de la pendule reçue à receivedAt (ms). Sans cadence
   (clock.countUp), ms est un chrono ascendant : le temps écoulé depuis receivedAt s'ajoute au lieu de se
   retrancher, et n'est jamais plafonné (rien ne force un chrono ascendant à zéro). */
function remainingMs(clock, color, receivedAt, now) {
  if (!clock) return null;
  const ms = color === 'w' ? clock.whiteMs : clock.blackMs;
  if (clock.running !== color) return ms;
  const elapsed = Math.max(0, now - receivedAt);
  return clock.countUp ? ms + elapsed : Math.max(0, ms - elapsed);
}

/* Vrai si l'état a est plus récent que b (une réponse en retard ne fait pas reculer l'échiquier). */
function newer(a, b) {
  if (!b) return true;
  if (a.moves.length !== b.moves.length) return a.moves.length > b.moves.length;
  // Une partie en ligne avance de défi à partie en cours, puis à partie terminée.
  if (a.status !== b.status) return b.status !== 'finished' && a.status !== 'open';
  if (a.updatedAt !== b.updatedAt) return a.updatedAt > b.updatedAt;
  // Une contre-proposition peut être enregistrée à la même milliseconde.
  if (a.drawOffer && a.drawOffer !== b.drawOffer) return true;
  // Une revanche proposée, retirée ou acceptée n'écrit pas la partie terminée : seule la mention de la revanche change.
  const rematch = g => (g.rematch ? g.rematch.id + g.rematch.status : null);
  return rematch(a) !== rematch(b);
}

/* Ce que la fin d'une partie en ligne dit de la revanche, vue par un de ses joueurs. news : un encadré ; button : le
   bouton principal ; action : ce qu'il fait ; cancel : la proposition peut être retirée. */
function rematchWords(game) {
  const opponent = (game.yourColor === 'w' ? game.black : game.white).pseudo;
  const color = game.yourColor === 'w' ? tx('les Noirs') : tx('les Blancs');
  const pace = game.tc ? tx('Même cadence, {0}', tcText(game.tc)) : tx('Toujours sans pendule');
  const { rematch } = game;
  if (!rematch) return { button: tx('Proposer une revanche'), action: 'propose', note: tx('{0}, couleurs inversées : tu prendras {1}.', pace, color) };
  if (rematch.status !== 'open') return { button: tx('Ouvrir la revanche'), action: 'open', note: '' };
  if (rematch.mine) {
    return { news: tx('Revanche proposée à {0}.', opponent), cancel: true,
      note: game.tc ? tx('Elle commence dès que {0} accepte ; la pendule part à ce moment-là. Garde cette page ouverte.', opponent)
        : tx('Elle commence dès que {0} accepte. Garde cette page ouverte.', opponent) };
  }
  return { news: tx('{0} te propose une revanche.', opponent), button: tx('Accepter la revanche'), action: 'accept',
    note: tx('{0}. Tu prends {1}.', pace, color) };
}

/* Relecture : la partie telle qu'elle était après le demi-coup ply (0 = position de départ), à partir des
   positions calculées par le serveur. Seule la feuille de partie garde tous les coups ; aucun coup n'est jouable. */
function replayGame(game, frames, ply) {
  const i = Math.max(0, Math.min(ply, frames.length - 1));
  const f = frames[i];
  return Object.assign({}, game, {
    fen: f.fen,
    inCheck: f.inCheck,
    lastMove: f.lastMove,
    captured: f.captured,
    clock: f.clock ? { whiteMs: f.clock.whiteMs, blackMs: f.clock.blackMs, running: null, countUp: Boolean(game.clock && game.clock.countUp) } : null,
    legalMoves: [],
    replayPly: i
  });
}

/* Ligne de l'historique vue par le joueur meId : victoire, défaite ou nulle, et comment. */
const REASON_SHORT = {
  mat: tx('mat'), pat: tx('pat'), '50coups': tx('règle des 50 coups'), repetition: tx('triple répétition'), materiel: tx('matériel insuffisant'),
  accord: tx('accord mutuel'), abandon: tx('abandon'), temps: tx('au temps'), admin: tx('décision administrative')
};
function historyOutcome(game, meId) {
  const reason = REASON_SHORT[game.reason] || '';
  if (game.result === '1/2-1/2') return { label: tx('Nulle'), tone: 'draw', reason };
  const myColor = game.white && game.white.id === meId ? 'w' : 'b';
  const won = (game.result === '1-0') === (myColor === 'w');
  return { label: won ? tx('Victoire') : tx('Défaite'), tone: won ? 'win' : 'loss', reason };
}

/* Son d'un coup, lu dans sa notation SAN : 'check' (échec ou mat), 'castle', 'promote', 'capture' ou 'move'. */
function moveSoundOf(san) {
  if (/[+#]$/.test(san)) return 'check';
  if (san.startsWith('O-O')) return 'castle';
  if (san.includes('=')) return 'promote';
  return san.includes('x') ? 'capture' : 'move';
}

/* Son de fin de partie pour le visiteur : 'win', 'loss' ou 'draw' pour un joueur ; 'end' pour un spectateur
   ou une partie à deux sur un même écran, sauf nulle. */
function endSoundOf(game) {
  if (game.result === '1/2-1/2') return 'draw';
  if (game.yourColor !== 'w' && game.yourColor !== 'b') return 'end';
  return (game.result === '1-0') === (game.yourColor === 'w') ? 'win' : 'loss';
}

/* Sons à jouer, dans l'ordre, quand l'affichage d'une même partie passe de before à after : coups nouveaux
   (deux au plus : le coup du joueur et la réponse de l'ordinateur arrivent ensemble), arrivée de
   l'adversaire, nulle proposée au joueur, fin de partie. Rien au premier affichage ni après une annulation. */
function gameSoundCues(before, after) {
  if (!before || before.id !== after.id) return [];
  const cues = after.moves.slice(before.moves.length).slice(-2).map(moveSoundOf);
  const player = after.yourColor === 'w' || after.yourColor === 'b';
  if (before.status === 'open' && after.status === 'playing') cues.push('start');
  if (player && after.drawOffer && after.drawOffer !== before.drawOffer && after.drawOffer !== after.yourColor) cues.push('notify');
  if (before.status !== 'finished' && after.status === 'finished') cues.push(endSoundOf(after));
  return cues;
}

/* « À toi de jouer » : l'adversaire vient de jouer, ou de rejoindre le défi, et ce joueur a un coup à faire. before est
   l'état déjà affiché de la même partie (null à l'ouverture : rien à signaler, le joueur la regarde). */
function shouldNotifyTurn(before, after) {
  if (!before || before.id !== after.id || after.status !== 'playing' || after.mode !== 'online') return false;
  if (after.yourColor !== 'w' && after.yourColor !== 'b') return false;
  return (before.status === 'open' || after.moves.length > before.moves.length) && after.legalMoves.length > 0;
}

function uciOf(from, to, promo) {
  const sq = p => FILES[p.c] + (8 - p.r);
  return sq(from) + sq(to) + (promo ? promo.toLowerCase() : '');
}

/* Nom d'un camp : le pseudo en ligne, « Les Blancs » / « Les Noirs » sinon. */
function sideName(game, color) {
  const seat = color === 'w' ? game.white : game.black;
  if (game.mode === 'online' && seat) return { name: seat.pseudo, plural: false };
  return { name: color === 'w' ? tx('Les Blancs') : tx('Les Noirs'), plural: true };
}

/* Titre et détail de la fin de partie, avec les formulations de l'ancien front. */
function endText(game) {
  const winnerColor = game.result === '1-0' ? 'w' : game.result === '0-1' ? 'b' : null;
  const winner = winnerColor ? sideName(game, winnerColor) : null;
  const loser = winnerColor ? sideName(game, winnerColor === 'w' ? 'b' : 'w') : null;
  const draw = tx('Partie nulle');
  const wins = who => (who.plural ? tx('{0} gagnent.', who.name) : tx('{0} gagne.', who.name));
  const turns = Math.ceil(game.moves.length / 2);
  switch (game.reason) {
    case 'mat':
      return { title: tx('Échec et mat'), detail: winner.plural ? tx('{0} remportent la partie en {1} coups.', winner.name, turns)
        : tx('{0} remporte la partie en {1} coups.', winner.name, turns) };
    case 'pat': return { title: tx('Pat'), detail: tx('Aucun coup légal : la partie est nulle.') };
    case '50coups': return { title: draw, detail: tx('Règle des 50 coups : 50 coups sans prise ni mouvement de pion.') };
    case 'repetition': return { title: draw, detail: tx('Triple répétition de la même position.') };
    case 'materiel': return { title: draw, detail: tx('Matériel insuffisant pour mater.') };
    case 'accord': return { title: draw, detail: tx('Nulle par accord mutuel.') };
    case 'abandon':
      return { title: tx('Abandon'), detail: (loser.plural ? tx('{0} abandonnent.', loser.name) : tx('{0} abandonne.', loser.name)) + ' ' + wins(winner) };
    case 'temps':
      if (!winner) return { title: draw, detail: tx('Temps écoulé. Le camp adverse manque de matériel pour mater.') };
      return { title: tx('Temps écoulé'), detail: winner.plural ? tx('{0} gagnent au temps.', winner.name) : tx('{0} gagne au temps.', winner.name) };
    case 'admin': return { title: tx('Partie close'), detail: tx('Clôturée par l’administration.') };
    default: return { title: tx('Partie terminée'), detail: '' };
  }
}

/* La même fin, dite à celui qui regarde : « Échec et mat. Tu gagnes ! ». Un spectateur, ou deux joueurs sur un écran,
   lisent le texte neutre. outcome : 'win', 'loss' ou 'draw' pour un joueur, vide sinon. */
function endHeadline(game) {
  const t = endText(game);
  const me = game.mode !== 'local' && (game.yourColor === 'w' || game.yourColor === 'b') ? game.yourColor : null;
  const winner = game.result === '1-0' ? 'w' : game.result === '0-1' ? 'b' : null;
  if (!me || !winner || game.reason === 'admin') return { title: t.title + '.', detail: t.detail, outcome: me && !winner ? 'draw' : '' };
  const won = winner === me;
  const opponent = game.mode === 'ai' ? tx('L’ordinateur') : sideName(game, me === 'w' ? 'b' : 'w').name;
  const title = game.reason === 'abandon'
    ? (won ? tx('{0} abandonne. Tu gagnes !', opponent) : tx('Tu as abandonné.'))
    : (won ? tx('{0}. Tu gagnes !', t.title) : tx('{0}. {1} gagne.', t.title, opponent));
  const turns = Math.ceil(game.moves.length / 2);
  const rival = game.mode === 'ai' ? tx('l’ordinateur, niveau {0}', AI_LEVEL_NAMES[game.level] || '?') : opponent;
  return {
    title,
    detail: turns ? txn(turns, 'Contre {0}, en {n} coup.', 'Contre {0}, en {n} coups.', rival) : tx('Contre {0}.', rival),
    outcome: won ? 'win' : 'loss'
  };
}
