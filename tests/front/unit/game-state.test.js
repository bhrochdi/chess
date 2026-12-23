const clock = { whiteMs: 60000, blackMs: 30000, running: 'w', serverNow: 1000 };
const countUpClock = { whiteMs: 1000, blackMs: 4000, running: 'b', countUp: true };

test('temps restant du camp au trait décompté depuis la réception', () => {
  assertEqual(remainingMs(clock, 'w', 5000, 7500), 57500);
  assertEqual(remainingMs(clock, 'b', 5000, 7500), 30000, 'pendule arrêtée');
  assertEqual(remainingMs(clock, 'w', 5000, 500000), 0, 'jamais négatif');
  assertEqual(remainingMs(null, 'w', 0, 0), null, 'sans pendule stockée (ancienne partie)');
});

test('chrono ascendant (sans cadence) : le temps de réflexion monte au lieu de descendre', () => {
  assertEqual(remainingMs(countUpClock, 'b', 5000, 7500), 6500, 'monte pour le camp au trait');
  assertEqual(remainingMs(countUpClock, 'w', 5000, 7500), 1000, 'arrêté pour l’autre camp');
  assertEqual(remainingMs(countUpClock, 'b', 5000, 500000), 499000, 'jamais plafonné');
});

test('notification « à ton tour » : seulement quand l’adversaire vient de jouer', () => {
  const before = { id: 'g1', status: 'playing', mode: 'online', yourColor: 'w', moves: ['e4'], legalMoves: [] };
  const mine = { ...before, moves: ['e4', 'e5'], legalMoves: ['d2d4'] };
  assertEqual(shouldNotifyTurn(before, mine), true);
  assertEqual(shouldNotifyTurn(null, mine), false, 'ouverture de la partie');
  assertEqual(shouldNotifyTurn({ ...before, status: 'open' }, { ...mine, moves: before.moves }), true, 'l’ami rejoint, à moi de commencer');
  assertEqual(shouldNotifyTurn({ ...before, status: 'open' }, { ...mine, moves: before.moves, legalMoves: [] }), false, 'l’ami rejoint et commence');
  assertEqual(shouldNotifyTurn(before, { ...mine, id: 'g2' }), false, 'autre partie');
  assertEqual(shouldNotifyTurn(mine, mine), false, 'rien de nouveau');
  assertEqual(shouldNotifyTurn(before, { ...mine, legalMoves: [] }), false, 'c’est encore à l’adversaire (mon propre coup)');
  assertEqual(shouldNotifyTurn(before, { ...mine, status: 'finished' }), false, 'partie terminée');
  assertEqual(shouldNotifyTurn(before, { ...mine, yourColor: null }), false, 'spectateur');
  assertEqual(shouldNotifyTurn(before, { ...mine, mode: 'ai' }), false, 'hors ligne');
});

test('état plus récent', () => {
  const a = { moves: ['e4'], status: 'playing' };
  assertEqual(newer({ moves: ['e4', 'e5'], status: 'playing' }, a), true);
  assertEqual(newer({ moves: [], status: 'playing' }, a), false, 'réponse en retard');
  assertEqual(newer({ moves: ['e4'], status: 'finished' }, a), true, 'statut changé');
  assertEqual(newer(a, null), true);
  assertEqual(newer(a, { ...a, status: 'finished' }), false);
  const done = { moves: ['e4'], status: 'finished', updatedAt: 5, rematch: null };
  const proposed = { ...done, rematch: { id: 'g1', mine: false, status: 'open' } };
  assertEqual(newer(proposed, done), true, 'revanche proposée');
  assertEqual(newer(done, proposed), true, 'revanche retirée');
  assertEqual(newer({ ...done, rematch: { id: 'g1', mine: false, status: 'playing' } }, proposed), true, 'revanche acceptée');
  assertEqual(newer({ ...proposed }, proposed), false, 'même revanche');
  assertEqual(newer({ ...a, updatedAt: 10, drawOffer: 'b' }, { ...a, updatedAt: 11 }), false);
  assertEqual(newer({ ...a, drawOffer: 'w' }, a), true);
  assertEqual(newer({ ...a, drawOffer: 'b' }, { ...a, drawOffer: 'w' }), true);
});

test('coup UCI avec promotion', () => {
  assertEqual(uciOf({ r: 6, c: 4 }, { r: 4, c: 4 }, null), 'e2e4');
  assertEqual(uciOf({ r: 1, c: 0 }, { r: 0, c: 0 }, 'Q'), 'a7a8q');
});

test('textes de fin', () => {
  const g = (reason, result, extra) => Object.assign({ mode: 'online', reason, result, moves: ['f3', 'e5', 'g4', 'Qh4#'],
    white: { pseudo: 'alice' }, black: { pseudo: 'bob' } }, extra || {});
  assertEqual(endText(g('mat', '0-1')), { title: 'Échec et mat', detail: 'bob remporte la partie en 2 coups.' });
  assertEqual(endText(g('mat', '0-1', { mode: 'local' })), { title: 'Échec et mat', detail: 'Les Noirs remportent la partie en 2 coups.' });
  assertEqual(endText(g('abandon', '1-0')), { title: 'Abandon', detail: 'bob abandonne. alice gagne.' });
  assertEqual(endText(g('temps', '1-0', { mode: 'ai' })), { title: 'Temps écoulé', detail: 'Les Blancs gagnent au temps.' });
  assertEqual(endText(g('temps', '1/2-1/2')).title, 'Partie nulle');
  assertEqual(endText(g('accord', '1/2-1/2')).title, 'Partie nulle');
  assertEqual(endText(g('pat', '1/2-1/2')).title, 'Pat');
  assertEqual(endText(g('50coups', '1/2-1/2')).detail, 'Règle des 50 coups : 50 coups sans prise ni mouvement de pion.');
  assertEqual(endText(g('repetition', '1/2-1/2')).detail, 'Triple répétition de la même position.');
  assertEqual(endText(g('materiel', '1/2-1/2')).detail, 'Matériel insuffisant pour mater.');
  assertEqual(endText(g('admin', '1/2-1/2')), { title: 'Partie close', detail: 'Clôturée par l’administration.' });
});

test('fin de partie dite au joueur', () => {
  const moves = ['e4', 'e5', 'Bc4', 'Nc6', 'Qh5', 'Nf6', 'Qxf7#'];
  const g = (reason, result, extra) => Object.assign({ mode: 'ai', level: 'ai-2', yourColor: 'w', reason, result, moves,
    white: { pseudo: 'alice' }, black: null }, extra || {});
  assertEqual(endHeadline(g('mat', '1-0')), { title: 'Échec et mat. Tu gagnes !', detail: 'Contre l’ordinateur, niveau débutant, en 4 coups.', outcome: 'win' });
  assertEqual(endHeadline(g('mat', '0-1')).title, 'Échec et mat. L’ordinateur gagne.');
  assertEqual(endHeadline(g('abandon', '0-1')), { title: 'Tu as abandonné.', detail: 'Contre l’ordinateur, niveau débutant, en 4 coups.', outcome: 'loss' });
  const online = { mode: 'online', level: null, yourColor: 'b', black: { pseudo: 'bob' } };
  assertEqual(endHeadline(g('abandon', '0-1', online)).title, 'alice abandonne. Tu gagnes !');
  assertEqual(endHeadline(g('temps', '1-0', online)), { title: 'Temps écoulé. alice gagne.', detail: 'Contre alice, en 4 coups.', outcome: 'loss' });
  assertEqual(endHeadline(g('pat', '1/2-1/2')), { title: 'Pat.', detail: 'Aucun coup légal : la partie est nulle.', outcome: 'draw' });
});

test('fin de partie : un spectateur et deux joueurs sur un écran lisent le texte neutre', () => {
  const g = extra => Object.assign({ reason: 'mat', result: '1-0', moves: ['e4', 'e5', 'Qh5'], white: { pseudo: 'alice' }, black: { pseudo: 'bob' } }, extra);
  assertEqual(endHeadline(g({ mode: 'online', yourColor: null })), { title: 'Échec et mat.', detail: 'alice remporte la partie en 2 coups.', outcome: '' });
  assertEqual(endHeadline(g({ mode: 'local', yourColor: 'w' })).title, 'Échec et mat.');
});

const frames = [
  { fen: 'start w', inCheck: false, lastMove: null, captured: { w: [], b: [] }, clock: { whiteMs: 300000, blackMs: 300000 } },
  { fen: 'after-e4 b', inCheck: false, lastMove: { from: 'e2', to: 'e4' }, captured: { w: [], b: [] }, clock: { whiteMs: 298000, blackMs: 300000 } },
  { fen: 'after-qh4 w', inCheck: true, lastMove: { from: 'd8', to: 'h4' }, captured: { w: [], b: ['P'] }, clock: null }
];
const live = { id: 'g1', status: 'finished', moves: ['e4', 'Qh4'], fen: 'live', legalMoves: ['e2e4'], clock: { whiteMs: 1, blackMs: 2, running: 'w' } };

test('relecture : position, dernier coup, prises et pendule du demi-coup demandé', () => {
  const g = replayGame(live, frames, 1);
  assertEqual([g.fen, g.lastMove, g.replayPly], ['after-e4 b', { from: 'e2', to: 'e4' }, 1]);
  assertEqual(g.clock, { whiteMs: 298000, blackMs: 300000, running: null, countUp: false }, 'pendule arrêtée');
  assertEqual(g.legalMoves, [], 'aucun coup jouable');
  assertEqual(g.moves, ['e4', 'Qh4'], 'feuille de partie complète');
  assertEqual(live.fen, 'live', 'la partie reçue ne change pas');
});

test('relecture : bornes, échec et partie sans pendule', () => {
  assertEqual(replayGame(live, frames, -3).replayPly, 0);
  const last = replayGame(live, frames, 99);
  assertEqual([last.replayPly, last.inCheck, last.clock, last.captured.b], [2, true, null, ['P']]);
});

test('relecture : le chrono ascendant d’une partie sans cadence se propage aux demi-coups', () => {
  const countUpLive = Object.assign({}, live, { clock: { whiteMs: 1, blackMs: 2, running: 'w', countUp: true } });
  const g = replayGame(countUpLive, frames, 1);
  assertEqual(g.clock, { whiteMs: 298000, blackMs: 300000, running: null, countUp: true });
});

test('historique vu par le joueur', () => {
  const g = (result, reason) => ({ result, reason, white: { id: 'ua' }, black: { id: 'ub' } });
  assertEqual(historyOutcome(g('1-0', 'mat'), 'ua'), { label: 'Victoire', tone: 'win', reason: 'mat' });
  assertEqual(historyOutcome(g('1-0', 'abandon'), 'ub'), { label: 'Défaite', tone: 'loss', reason: 'abandon' });
  assertEqual(historyOutcome(g('0-1', 'temps'), 'ub').label, 'Victoire');
  assertEqual(historyOutcome(g('1/2-1/2', 'repetition'), 'ua'), { label: 'Nulle', tone: 'draw', reason: 'triple répétition' });
  assertEqual(historyOutcome(g('0-1', 'inconnu'), 'ua').reason, '');
});

test('son d\'un coup', () => {
  assertEqual(moveSoundOf('e4'), 'move');
  assertEqual(moveSoundOf('Nf3'), 'move');
  assertEqual(moveSoundOf('exd5'), 'capture');
  assertEqual(moveSoundOf('O-O'), 'castle');
  assertEqual(moveSoundOf('O-O-O'), 'castle');
  assertEqual(moveSoundOf('e8=Q'), 'promote');
  assertEqual(moveSoundOf('exd8=N'), 'promote', 'promotion avec prise');
  assertEqual(moveSoundOf('Bb5+'), 'check');
  assertEqual(moveSoundOf('Qxf7#'), 'check', 'mat');
  assertEqual(moveSoundOf('O-O+'), 'check', 'roque avec échec');
});

test('son de fin de partie', () => {
  assertEqual(endSoundOf({ result: '1-0', yourColor: 'w' }), 'win');
  assertEqual(endSoundOf({ result: '1-0', yourColor: 'b' }), 'loss');
  assertEqual(endSoundOf({ result: '0-1', yourColor: 'b' }), 'win');
  assertEqual(endSoundOf({ result: '1/2-1/2', yourColor: 'w' }), 'draw');
  assertEqual(endSoundOf({ result: '1/2-1/2', yourColor: null }), 'draw', 'nulle vue en spectateur');
  assertEqual(endSoundOf({ result: '0-1', yourColor: null }), 'end', 'spectateur');
  assertEqual(endSoundOf({ result: '1-0', yourColor: 'both' }), 'end', 'deux joueurs sur un écran');
});

test('sons d\'une partie qui avance', () => {
  const g = extra => Object.assign({ id: 'g1', status: 'playing', moves: ['e4'], yourColor: 'w', drawOffer: null, result: null }, extra);
  assertEqual(gameSoundCues(null, g()), [], 'premier affichage');
  assertEqual(gameSoundCues(g({ id: 'g0' }), g()), [], 'autre partie');
  assertEqual(gameSoundCues(g(), g()), [], 'rien de neuf');
  assertEqual(gameSoundCues(g(), g({ moves: ['e4', 'd5'] })), ['move']);
  assertEqual(gameSoundCues(g(), g({ moves: ['e4', 'd5', 'exd5', 'Qxd5'] })), ['capture', 'capture'], 'coup et réponse de l\'ordinateur');
  assertEqual(gameSoundCues(g({ moves: ['e4', 'e5', 'Nf3'] }), g()), [], 'annulation');
  assertEqual(gameSoundCues(g({ status: 'open', moves: [] }), g({ moves: [] })), ['start'], 'adversaire arrivé');
  assertEqual(gameSoundCues(g(), g({ drawOffer: 'b' })), ['notify'], 'nulle proposée par l\'adversaire');
  assertEqual(gameSoundCues(g(), g({ drawOffer: 'w' })), [], 'sa propre proposition');
  assertEqual(gameSoundCues(g({ drawOffer: 'b' }), g({ drawOffer: 'b' })), [], 'proposition déjà signalée');
  assertEqual(gameSoundCues(g({ yourColor: null }), g({ yourColor: null, drawOffer: 'b' })), [], 'spectateur');
  assertEqual(gameSoundCues(g({ moves: ['f3', 'e5', 'g4'], yourColor: 'b' }),
    g({ moves: ['f3', 'e5', 'g4', 'Qh4#'], yourColor: 'b', status: 'finished', result: '0-1' })), ['check', 'win'], 'mat');
  assertEqual(gameSoundCues(g(), g({ status: 'finished', result: '1-0', reason: 'abandon' })), ['win'], 'abandon adverse');
});

test('Les réglages d’une partie tiennent en une ligne', () => {
  assertEqual(settingsText({ level: 'ai-2', color: 'w', variant: 'standard', tc: null }), 'Débutant · Blancs · sans pendule');
  assertEqual(settingsText({ level: 'ai-4', color: 'random', variant: 'chess960', tc: { base: 180, inc: 2 } }),
    'Maître · couleur au hasard · 3 min + 2 s · Échecs960');
  assertEqual(settingsText({ level: null, color: null, variant: 'standard', tc: { base: 600, inc: 0 } }), '10 min', 'à deux');
});

test('Contre l’ordinateur, le statut dit à qui est le tour', () => {
  const g = (yourColor, turn, moves) => ({ yourColor, turn, moves });
  assertEqual(aiStatusText(g('w', 'w', []), false), 'À toi : tu as les Blancs. Touche un pion pour commencer.');
  assertEqual(aiStatusText(g('b', 'b', ['e4']), false), 'À toi : tu as les Noirs.');
  assertEqual(aiStatusText(g('w', 'w', ['e4', 'e5']), false), 'À toi.');
  assertEqual(aiStatusText(g('w', 'w', ['e4', 'e5']), true), 'L’ordinateur réfléchit…');
});

test('revanche : à proposer, proposée, à accepter, commencée', () => {
  const game = { mode: 'online', status: 'finished', yourColor: 'w', white: { pseudo: 'Alice' }, black: { pseudo: 'Bob' }, tc: { base: 600, inc: 0 }, rematch: null };
  const with_ = (mine, status) => rematchWords({ ...game, rematch: { id: 'g2', mine, status } });
  assertEqual(rematchWords(game), { button: 'Proposer une revanche', action: 'propose', note: 'Même cadence, 10 min, couleurs inversées : tu prendras les Noirs.' });
  assertEqual([with_(true, 'open').news, with_(true, 'open').cancel, with_(true, 'open').button], ['Revanche proposée à Bob.', true, undefined]);
  assertEqual(with_(false, 'open').action, 'accept');
  assertEqual(with_(false, 'open').note, 'Même cadence, 10 min. Tu prends les Noirs.');
  assertEqual([with_(true, 'playing').action, with_(false, 'finished').action], ['open', 'open']);
  assertEqual(rematchWords({ ...game, yourColor: 'b', tc: null }).note, 'Toujours sans pendule, couleurs inversées : tu prendras les Blancs.');
});
