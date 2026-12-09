'use strict';
/* -------- Sujets de l'administration : une tuile chacun sur #/admin, une page à #/admin/<slug> -------- */

const ADMIN_TOPICS = [
  { slug: 'comptes', title: 'Comptes' },
  { slug: 'parties', title: 'Parties' },
  { slug: 'salons', title: 'Salons' },
  { slug: 'tournois', title: 'Tournois' },
  { slug: 'lecons', title: 'Leçons de l\'Académie' },
  { slug: 'journal', title: 'Journal et maintenance' }
];

/* « 0 compte », « 1 compte », « 2 comptes » : singulier jusqu'à 1, comme en français. */
function countOf(n, one, many) {
  return n + ' ' + (n > 1 ? many : one);
}

/* Ligne d'une tuile, d'après les chiffres reçus ; vide tant qu'un chiffre manque. */
function adminTopicLine(slug, c) {
  const has = (...keys) => keys.every(k => c[k] !== undefined);
  switch (slug) {
    case 'comptes': return has('accounts') ? countOf(c.accounts, 'compte', 'comptes') : '';
    case 'parties': return has('playing', 'open')
      ? countOf(c.playing, 'partie en cours', 'parties en cours') + ', ' + countOf(c.open, 'défi ouvert', 'défis ouverts') : '';
    case 'salons': return has('rooms') ? countOf(c.rooms, 'salon', 'salons') : '';
    case 'tournois': return has('tournaments') ? countOf(c.tournaments, 'tournoi', 'tournois') : '';
    case 'lecons': return has('lessons', 'drafts')
      ? countOf(c.lessons, 'leçon', 'leçons') + (c.drafts ? ', dont ' + countOf(c.drafts, 'brouillon', 'brouillons') : '') : '';
    case 'journal': return has('lastAction')
      ? (c.lastAction === null ? 'Aucune action' : 'Dernière action le ' + new Date(c.lastAction).toLocaleDateString('fr-FR')) : '';
    default: return '';
  }
}
