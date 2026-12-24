'use strict';
/* ============================================================
   INTENTION — l'action commencée avant la connexion. La fenêtre de connexion dit pourquoi un compte est demandé ;
   une fois le compte ouvert, auth.js reprend l'action. Ici : les textes et ce qu'il faut pour reprendre. Les droits
   restent au serveur, qui vérifie chaque action.

   Une intention : { kind, name?, run? }. name : le joueur ou le tournoi concerné ; run : l'action à rejouer, absente
   quand la page relue pour le nouveau compte suffit (une leçon, une conversation).
============================================================ */

/* what : ce qui se passe une fois le compte ouvert. title : le titre à la création du compte.
   needs : 'member', un compte inscrit ; 'confirmed', un compte inscrit à l'adresse confirmée ; sinon un invité suffit. */
const INTENTS = {
  join: { what: i => (i.name ? tx('tu rejoins le défi de {0}', i.name) : tx('tu rejoins la partie')) },
  create: { what: () => tx('ton défi est créé, avec les réglages que tu as choisis') },
  chat: { what: () => tx('ton message part dans le salon') },
  comment: { what: () => tx('ton commentaire part sous la partie') },
  message: { needs: 'confirmed', what: i => (i.name ? tx('tu retrouves ta conversation avec {0}', i.name) : tx('tu retrouves ta conversation')),
    locked: tx('Ton compte créé, ouvre le lien reçu par e-mail : il ouvre les messages privés.') },
  tournament: { needs: 'confirmed', what: i => (i.name ? tx('ton inscription au tournoi « {0} » part', i.name) : tx('ton inscription part')),
    locked: tx('Ton compte créé, ouvre le lien reçu par e-mail : il ouvre les tournois.') },
  analysis: { needs: 'member', what: () => tx('l’analyse de cette partie démarre') },
  puzzle: { needs: 'member', title: tx('Garde ta série.'), what: () => tx('le problème que tu viens de résoudre compte : ta série commence aujourd’hui') },
  lesson: { needs: 'member', title: tx('Continue la leçon.'), what: () => tx('la leçon s’ouvre, et l’Académie garde ta progression') },
  /* Partie d'un invité contre l'ordinateur : elle n'appartient qu'à lui, le nouveau compte ne peut pas la lire. */
  guestAnalysis: { needs: 'member', text: tx('Ton compte analysera tes prochaines parties. Celle que tu viens de jouer reste au compte invité.') }
};

/* Mot de passe oublié : demander le lien, puis choisir le nouveau mot de passe avec celui reçu par e-mail. */
const PASSWORD_WORDS = {
  forgot: { title: tx('Mot de passe oublié ?'), reason: tx('Écris ton pseudo ou ton adresse : un lien t’arrive par e-mail pour en choisir un nouveau.') },
  reset: { title: tx('Choisis un nouveau mot de passe.'), reason: tx('Il te connecte ici et déconnecte tes autres appareils.') }
};

/* Retour de Google : il manque un pseudo pour créer le compte, ou le mot de passe du compte qui a déjà cette adresse. */
const GOOGLE_WORDS = {
  googleNew: email => ({ title: tx('Choisis ton pseudo.'), reason: tx('Dernière étape : ton compte sera créé avec l’adresse {0}.', email) }),
  googleLink: email => ({ title: tx('Relie ton compte.'), reason: tx('Un compte existe déjà avec l’adresse {0}. Donne son mot de passe, une seule fois : Google suffira ensuite.', email) })
};

/* Textes de la fenêtre. mode : 'login', 'register', 'forgot', 'reset', 'googleNew' ou 'googleLink' ; intent peut être nul
   (bouton « Connexion ») ; email : l'adresse donnée par Google. */
function authWords(mode, intent, email = '') {
  if (PASSWORD_WORDS[mode]) return PASSWORD_WORDS[mode];
  if (GOOGLE_WORDS[mode]) return GOOGLE_WORDS[mode](email);
  const known = intent && INTENTS[intent.kind];
  const title = mode === 'login' ? tx('Bon retour au Cercle.') : (known && known.title) || tx('Ton compte, gratuit.');
  if (!known) return { title, reason: '' };
  if (known.text) return { title, reason: known.text };
  /* Un compte neuf attend sa confirmation : l'action ne peut pas suivre aussitôt, le texte ne le promet pas. */
  if (mode === 'register' && known.needs === 'confirmed') {
    return { title, reason: known.locked };
  }
  return { title, reason: mode === 'login' ? tx('Après la connexion, {0}.', known.what(intent)) : tx('Ton compte créé, {0}.', known.what(intent)) };
}

/* Un compte invité suffit-il à cette action ? Sans intention, oui : on peut toujours entrer en invité. */
function guestIsEnough(intent) {
  const known = intent && INTENTS[intent.kind];
  return !known || !known.needs;
}

/* L'action peut-elle reprendre avec ce compte ? Sinon elle est oubliée : le serveur la refuserait. */
function intentResumes(intent, user) {
  if (!intent || !intent.run || !user || user.banned) return false;
  if (guestIsEnough(intent)) return true;
  if (user.provider === 'guest') return false;
  return INTENTS[intent.kind].needs !== 'confirmed' || !user.emailPending;
}
