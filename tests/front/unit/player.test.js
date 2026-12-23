// Phrases du profil (public/js/core/player.js) et liens des défis reçus en message (public/js/core/chat-log.js).
loadScript('public/js/core/player.js');
loadScript('public/js/core/chat-log.js');

const now = Date.parse('2026-12-23T18:00:00');
const point = (delta, at) => ({ rating: 1200 + delta, delta, at: Date.parse(at) });

test('ancienneté : aujourd’hui, sinon le mois', () => {
  assertEqual(memberSince(Date.parse('2026-12-23T08:00:00'), now), 'Membre depuis aujourd’hui');
  assertEqual(memberSince(Date.parse('2026-10-02T08:00:00'), now), 'Membre depuis octobre 2026');
});

test('Elo : l’écart de la dernière partie, rien avant la première', () => {
  assertEqual(lastEloChange({ start: 1200, points: [] }), null);
  const last = delta => lastEloChange({ start: 1200, points: [point(-4, '2026-12-01'), point(delta, '2026-12-02')] });
  assertEqual(last(9), { text: '+9 à la dernière partie', tone: 'win' });
  assertEqual(last(-13), { text: '−13 à la dernière partie', tone: 'loss' });
  assertEqual(last(0), { text: 'Inchangé à la dernière partie', tone: 'draw' });
});

test('courbe : ses deux bouts disent combien de parties, et jusqu’à quand', () => {
  assertEqual(eloSpan({ points: [point(9, '2026-12-23T10:00:00')] }, now), { from: 'avant la partie', to: 'aujourd’hui' });
  assertEqual(eloSpan({ points: [point(9, '2026-12-01T10:00:00'), point(4, '2026-12-02T10:00:00')] }, now), { from: 'il y a 2 parties', to: '2 déc. 2026' });
});

test('partie : le résultat et l’adversaire du joueur du profil, pas du visiteur', () => {
  const game = { white: { id: 'u1', pseudo: 'Ana' }, black: { id: 'u2', pseudo: 'Bo' }, result: '0-1', reason: 'mat' };
  assertEqual(gameSeenBy(game, 'u2'), { label: 'Victoire', tone: 'win', opponent: game.white });
  assertEqual(gameSeenBy(game, 'u1'), { label: 'Défaite', tone: 'loss', opponent: game.black });
  assertEqual(gameSeenBy({ ...game, white: null }, 'u2').opponent, null, 'compte supprimé');
});

test('message : seule l’adresse d’une partie ou d’un tournoi du site devient un lien', () => {
  const site = 'https://club.example';
  assertEqual(linkGames('Viens : ' + site + '/partie/g0123456789ab !', site),
    'Viens : <a href="#/partie/g0123456789ab">' + site + '/partie/g0123456789ab</a> !');
  assertEqual(linkGames(site + '/tournoi/t0123456789ab', site), '<a href="#/tournoi/t0123456789ab">' + site + '/tournoi/t0123456789ab</a>');
  for (const text of ['Bonjour', site, site + '/admin', site + '/partie/g0123456789abc', 'https://autre.example/partie/g0123456789ab', site + '.evil/partie/g0123456789ab']) {
    assertEqual(linkGames(text, site), text);
  }
});
