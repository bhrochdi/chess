'use strict';
/* -------- Leçons de l'Académie, d'après le catalogue du serveur : genres, leçon à proposer, place d'une leçon --------
   Une leçon : { id, slug, kind, title, summary, steps, status, stepReached, fen, orientation }, dans l'ordre choisi par
   l'administration ; slug : le nom de sa page dans la langue du site, null en français et sans traduction. Rien ici ne
   dit si un membre peut l'ouvrir : le serveur en décide. */

const LESSON_KINDS = [
  { id: 'cours', label: tx('Cours'), tab: tx('Cours') },
  { id: 'partie', label: tx('Parties de maîtres'), tab: tx('Parties') },
  { id: 'piege', label: tx('Pièges d’ouverture'), tab: tx('Pièges') }
];
/* Proposée à qui n'a rien commencé : le mat que tout débutant rencontre. */
const FIRST_LESSON = 'le-coup-du-berger';

/* Où mène une leçon : à son étape pour un membre ; sinon à sa page publique, qui montre la première. Celle d'une leçon
   pas encore traduite est la française. */
function lessonHref(l, member) {
  if (member) return '#/lecon/' + encodeURIComponent(l.id);
  const translated = l.slug && (langInfo().pages || {}).lecon;
  return translated ? '/' + translated + '/' + encodeURIComponent(l.slug) : '/lecon/' + encodeURIComponent(l.id);
}

const lessonsOf = (lessons, kind) => lessons.filter(l => l.kind === kind);
const kindLabel = kind => (LESSON_KINDS.find(k => k.id === kind) || { label: tx('Leçon') }).label;

/* La leçon mise en avant : celle en cours, sinon la première à découvrir ; null quand tout est terminé. */
function suggestedLesson(lessons) {
  const going = lessons.find(l => l.status === 'en-cours');
  if (going) return { lesson: going, why: tx('À reprendre'), action: tx('Continuer la leçon') };
  const started = lessons.some(l => l.status === 'termine');
  const lesson = (!started && lessons.find(l => l.id === FIRST_LESSON)) || lessons.find(l => l.status === 'nouveau');
  return lesson ? { lesson, why: started ? tx('Ensuite') : tx('Pour commencer'), action: tx('Commencer la leçon') } : null;
}

/* État d'une leçon dans la liste ; rien pour une leçon pas encore ouverte. */
function lessonState(l) {
  if (l.status === 'termine') return tx('Terminée');
  return l.status === 'en-cours' ? tx('Étape {0} sur {1}', Math.min(l.stepReached + 1, l.steps), l.steps) : '';
}

/* « 3 / 10 terminées » pour un membre, « 10 leçons » pour qui n'a pas de progression. */
function kindCount(lessons, kind, member) {
  const mine = lessonsOf(lessons, kind);
  if (!member) return txn(mine.length, '{n} leçon', '{n} leçons');
  const done = mine.filter(l => l.status === 'termine').length;
  return txn(done, '{n} / {0} terminée', '{n} / {0} terminées', mine.length);
}

/* Place d'une leçon dans son genre, et la suivante qui n'est pas terminée ; null pour une leçon absente du catalogue. */
function lessonPlace(lessons, id) {
  const lesson = lessons.find(l => l.id === id);
  if (!lesson) return null;
  const mine = lessonsOf(lessons, lesson.kind);
  const at = mine.indexOf(lesson);
  return {
    kind: lesson.kind,
    text: tx('{0} · leçon {1} sur {2}', kindLabel(lesson.kind), at + 1, mine.length),
    next: mine.slice(at + 1).find(l => l.status !== 'termine') || null
  };
}
