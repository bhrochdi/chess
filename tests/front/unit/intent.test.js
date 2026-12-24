// Action commencée avant la connexion (public/js/core/intent.js) : ce que dit la fenêtre, et ce qui reprend.
loadScript('public/js/core/intent.js');

const guest = { provider: 'guest', banned: false, emailPending: false };
const member = { provider: 'local', banned: false, emailPending: false };
const fresh = { provider: 'local', banned: false, emailPending: true };
const run = () => {};

test('sans intention : un titre, aucune raison, et l’invité reste possible', () => {
  assertEqual(authWords('login', null), { title: 'Bon retour au Cercle.', reason: '' });
  assertEqual(authWords('register', null), { title: 'Ton compte, gratuit.', reason: '' });
  assertEqual(guestIsEnough(null), true);
  assertEqual(intentResumes(null, member), false);
});

test('mot de passe oublié : les textes ne dépendent pas de l’action commencée', () => {
  assertEqual(authWords('forgot', { kind: 'join', name: 'Karim', run }).title, 'Mot de passe oublié ?');
  assertEqual(authWords('reset', null).title, 'Choisis un nouveau mot de passe.');
  assertEqual(authWords('reset', null).reason, 'Il te connecte ici et déconnecte tes autres appareils.');
});

test('retour de Google : la fenêtre dit ce qui manque, et pour quelle adresse', () => {
  assertEqual(authWords('googleNew', null, 'ana@gmail.com'), { title: 'Choisis ton pseudo.', reason: 'Dernière étape : ton compte sera créé avec l’adresse ana@gmail.com.' });
  assertEqual(authWords('googleLink', { kind: 'join' }, 'ana@gmail.com').title, 'Relie ton compte.');
  assertEqual(/ana@gmail\.com.*mot de passe, une seule fois/.test(authWords('googleLink', null, 'ana@gmail.com').reason), true);
});

test('rejoindre un défi : la fenêtre nomme le joueur, un invité suffit', () => {
  const join = { kind: 'join', name: 'Karim', run };
  assertEqual(authWords('login', join).reason, 'Après la connexion, tu rejoins le défi de Karim.');
  assertEqual(authWords('register', join).reason, 'Ton compte créé, tu rejoins le défi de Karim.');
  assertEqual(authWords('login', { kind: 'join' }).reason, 'Après la connexion, tu rejoins la partie.');
  assertEqual(guestIsEnough(join), true);
  assertEqual(intentResumes(join, guest), true);
});

test('problème, leçon, analyse : il faut un compte inscrit', () => {
  for (const kind of ['puzzle', 'lesson', 'analysis']) {
    assertEqual(guestIsEnough({ kind }), false, kind);
    assertEqual(intentResumes({ kind, run }, guest), false, kind);
    assertEqual(intentResumes({ kind, run }, fresh), true, kind);
  }
  assertEqual(authWords('register', { kind: 'puzzle' }).title, 'Garde ta série.');
  assertEqual(authWords('login', { kind: 'puzzle' }).title, 'Bon retour au Cercle.');
});

test('tournoi : reprise seulement avec une adresse confirmée, et la fenêtre ne promet rien d’autre', () => {
  const enter = { kind: 'tournament', name: 'Blitz du soir', run };
  assertEqual(authWords('login', enter).reason, 'Après la connexion, ton inscription au tournoi « Blitz du soir » part.');
  assertEqual(authWords('register', enter).reason, 'Ton compte créé, ouvre le lien reçu par e-mail : il ouvre les tournois.');
  assertEqual(intentResumes(enter, fresh), false);
  assertEqual(intentResumes(enter, member), true);
});

test('partie d’un invité : aucune promesse sur la partie finie', () => {
  const words = authWords('register', { kind: 'guestAnalysis' });
  assertEqual(/prochaines parties/.test(words.reason) && /reste au compte invité/.test(words.reason), true);
  assertEqual(intentResumes({ kind: 'guestAnalysis' }, member), false);
});

test('compte suspendu, ou rien à rejouer : pas de reprise', () => {
  assertEqual(intentResumes({ kind: 'join', run }, { ...member, banned: true }), false);
  assertEqual(intentResumes({ kind: 'lesson' }, member), false);
});
