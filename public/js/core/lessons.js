'use strict';
/* -------- Leçons de l'Académie, d'après le catalogue du serveur : genres, leçon à proposer, place d'une leçon --------
   Une leçon : { id, kind, title, summary, steps, status, stepReached, fen, orientation }, dans l'ordre choisi par
   l'administration. Rien ici ne dit si un membre peut l'ouvrir : le serveur en décide. */

const LESSON_KINDS = [
  { id: 'cours', label: 'Cours', tab: 'Cours' },
  { id: 'partie', label: 'Parties de maîtres', tab: 'Parties' },
  { id: 'piege', label: 'Pièges d’ouverture', tab: 'Pièges' }
];
/* Proposée à qui n'a rien commencé : le mat que tout débutant rencontre. */
const FIRST_LESSON = 'le-coup-du-berger';

const lessonsOf = (lessons, kind) => lessons.filter(l => l.kind === kind);
const kindLabel = kind => (LESSON_KINDS.find(k => k.id === kind) || { label: 'Leçon' }).label;

/* La leçon mise en avant : celle en cours, sinon la première à découvrir ; null quand tout est terminé. */
function suggestedLesson(lessons) {
  const going = lessons.find(l => l.status === 'en-cours');
  if (going) return { lesson: going, why: 'À reprendre', action: 'Continuer la leçon' };
  const started = lessons.some(l => l.status === 'termine');
  const lesson = (!started && lessons.find(l => l.id === FIRST_LESSON)) || lessons.find(l => l.status === 'nouveau');
  return lesson ? { lesson, why: started ? 'Ensuite' : 'Pour commencer', action: 'Commencer la leçon' } : null;
}

/* État d'une leçon dans la liste ; rien pour une leçon pas encore ouverte. */
function lessonState(l) {
  if (l.status === 'termine') return 'Terminée';
  return l.status === 'en-cours' ? 'Étape ' + Math.min(l.stepReached + 1, l.steps) + ' sur ' + l.steps : '';
}

/* « 3 / 10 terminées » pour un membre, « 10 leçons » pour qui n'a pas de progression. */
function kindCount(lessons, kind, member) {
  const mine = lessonsOf(lessons, kind);
  if (!member) return mine.length + (mine.length > 1 ? ' leçons' : ' leçon');
  const done = mine.filter(l => l.status === 'termine').length;
  return done + ' / ' + mine.length + (done > 1 ? ' terminées' : ' terminée');
}

/* Place d'une leçon dans son genre, et la suivante qui n'est pas terminée ; null pour une leçon absente du catalogue. */
function lessonPlace(lessons, id) {
  const lesson = lessons.find(l => l.id === id);
  if (!lesson) return null;
  const mine = lessonsOf(lessons, lesson.kind);
  const at = mine.indexOf(lesson);
  return {
    kind: lesson.kind,
    text: kindLabel(lesson.kind) + ' · leçon ' + (at + 1) + ' sur ' + mine.length,
    next: mine.slice(at + 1).find(l => l.status !== 'termine') || null
  };
}
