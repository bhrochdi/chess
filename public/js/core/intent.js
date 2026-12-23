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
  join: { what: i => 'tu rejoins ' + (i.name ? 'le défi de ' + i.name : 'la partie') },
  create: { what: () => 'ton défi est créé, avec les réglages que tu as choisis' },
  chat: { what: () => 'ton message part dans le salon' },
  comment: { what: () => 'ton commentaire part sous la partie' },
  message: { needs: 'confirmed', what: i => 'tu retrouves ta conversation' + (i.name ? ' avec ' + i.name : ''), locked: 'ouvre les messages privés' },
  tournament: { needs: 'confirmed', what: i => 'ton inscription' + (i.name ? ' au tournoi « ' + i.name + ' »' : '') + ' part', locked: 'ouvre les tournois' },
  analysis: { needs: 'member', what: () => 'l’analyse de cette partie démarre' },
  puzzle: { needs: 'member', title: 'Garde ta série.', what: () => 'le problème que tu viens de résoudre compte : ta série commence aujourd’hui' },
  lesson: { needs: 'member', title: 'Continue la leçon.', what: () => 'la leçon s’ouvre, et l’Académie garde ta progression' },
  /* Partie d'un invité contre l'ordinateur : elle n'appartient qu'à lui, le nouveau compte ne peut pas la lire. */
  guestAnalysis: { needs: 'member', text: 'Ton compte analysera tes prochaines parties. Celle que tu viens de jouer reste au compte invité.' }
};

/* Mot de passe oublié : demander le lien, puis choisir le nouveau mot de passe avec celui reçu par e-mail. */
const PASSWORD_WORDS = {
  forgot: { title: 'Mot de passe oublié ?', reason: 'Écris ton pseudo ou ton adresse : un lien t’arrive par e-mail pour en choisir un nouveau.' },
  reset: { title: 'Choisis un nouveau mot de passe.', reason: 'Il te connecte ici et déconnecte tes autres appareils.' }
};

/* Textes de la fenêtre. mode : 'login', 'register', 'forgot' ou 'reset' ; intent peut être nul (bouton « Connexion »). */
function authWords(mode, intent) {
  if (PASSWORD_WORDS[mode]) return PASSWORD_WORDS[mode];
  const known = intent && INTENTS[intent.kind];
  const title = mode === 'login' ? 'Bon retour au Cercle.' : (known && known.title) || 'Ton compte, gratuit.';
  if (!known) return { title, reason: '' };
  if (known.text) return { title, reason: known.text };
  /* Un compte neuf attend sa confirmation : l'action ne peut pas suivre aussitôt, le texte ne le promet pas. */
  if (mode === 'register' && known.needs === 'confirmed') {
    return { title, reason: 'Ton compte créé, ouvre le lien reçu par e-mail : il ' + known.locked + '.' };
  }
  return { title, reason: (mode === 'login' ? 'Après la connexion, ' : 'Ton compte créé, ') + known.what(intent) + '.' };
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
