'use strict';
/* -------- Sujets de l'administration : une tuile chacun sur #/admin, une page à #/admin/<slug> -------- */

const ADMIN_TOPICS = [
  { slug: 'comptes', title: tx('Comptes') },
  { slug: 'parties', title: tx('Parties') },
  { slug: 'salons', title: tx('Salons') },
  { slug: 'tournois', title: tx('Tournois') },
  { slug: 'lecons', title: tx('Leçons de l\'Académie') },
  { slug: 'journal', title: tx('Journal et maintenance') }
];

/* Ligne d'une tuile, d'après les chiffres reçus ; vide tant qu'un chiffre manque. */
function adminTopicLine(slug, c) {
  const has = (...keys) => keys.every(k => c[k] !== undefined);
  switch (slug) {
    case 'comptes': return has('accounts') ? txn(c.accounts, '{n} compte', '{n} comptes') : '';
    case 'parties': return has('playing', 'open')
      ? txn(c.playing, '{n} partie en cours', '{n} parties en cours') + ', ' + txn(c.open, '{n} défi ouvert', '{n} défis ouverts') : '';
    case 'salons': return has('rooms') ? txn(c.rooms, '{n} salon', '{n} salons') : '';
    case 'tournois': return has('tournaments') ? txn(c.tournaments, '{n} tournoi', '{n} tournois') : '';
    case 'lecons': return has('lessons', 'drafts')
      ? txn(c.lessons, '{n} leçon', '{n} leçons') + (c.drafts ? ', ' + txn(c.drafts, 'dont {n} brouillon', 'dont {n} brouillons') : '') : '';
    case 'journal': return has('lastAction')
      ? (c.lastAction === null ? tx('Aucune action') : tx('Dernière action le {0}', new Date(c.lastAction).toLocaleDateString(langInfo().locale))) : '';
    default: return '';
  }
}
