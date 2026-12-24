// Choix et place des leçons (public/js/core/lessons.js).
loadScript('public/js/core/lessons.js');

const lesson = (id, kind, status = 'nouveau', stepReached = 0) => ({ id, kind, title: id, steps: 5, status, stepReached });
const catalogue = (...changes) => [
  lesson('mat-du-couloir', 'cours'), lesson('la-fourchette', 'cours'), lesson('le-clouage', 'cours'),
  lesson('partie-de-l-opera', 'partie'), lesson('mat-du-sot', 'piege'), lesson('le-coup-du-berger', 'piege')
].map(l => Object.assign(l, changes.find(c => c.id === l.id)));

test('leçon proposée : le coup du berger à qui n’a rien commencé', () => {
  const s = suggestedLesson(catalogue());
  assertEqual([s.lesson.id, s.why, s.action], ['le-coup-du-berger', 'Pour commencer', 'Commencer la leçon']);
});

test('leçon proposée : celle en cours, puis la première à découvrir, puis rien', () => {
  const going = suggestedLesson(catalogue({ id: 'le-clouage', status: 'en-cours', stepReached: 2 }));
  assertEqual([going.lesson.id, going.why, going.action], ['le-clouage', 'À reprendre', 'Continuer la leçon']);
  const next = suggestedLesson(catalogue({ id: 'mat-du-couloir', status: 'termine' }));
  assertEqual([next.lesson.id, next.why], ['la-fourchette', 'Ensuite']);
  assertEqual(suggestedLesson(catalogue().map(l => ({ ...l, status: 'termine' }))), null);
  assertEqual(suggestedLesson([]), null);
});

test('leçon proposée : la première du catalogue si le coup du berger n’y est plus', () => {
  assertEqual(suggestedLesson(catalogue().slice(0, 4)).lesson.id, 'mat-du-couloir');
});

test('état d’une leçon', () => {
  assertEqual(lessonState(lesson('a', 'cours')), '');
  assertEqual(lessonState(lesson('a', 'cours', 'en-cours', 2)), 'Étape 3 sur 5');
  assertEqual(lessonState(lesson('a', 'cours', 'en-cours', 5)), 'Étape 5 sur 5');
  assertEqual(lessonState(lesson('a', 'cours', 'termine', 5)), 'Terminée');
});

test('compte d’un genre : la progression du membre, sinon le nombre de leçons', () => {
  const lessons = catalogue({ id: 'mat-du-couloir', status: 'termine' });
  assertEqual(kindCount(lessons, 'cours', true), '1 / 3 terminée');
  assertEqual(kindCount(lessons.map(l => ({ ...l, status: 'termine' })), 'cours', true), '3 / 3 terminées');
  assertEqual(kindCount(lessons, 'cours', false), '3 leçons');
  assertEqual(kindCount(lessons, 'partie', false), '1 leçon');
});

test('place d’une leçon, et la suivante à faire', () => {
  const lessons = catalogue({ id: 'la-fourchette', status: 'termine' });
  const place = lessonPlace(lessons, 'mat-du-couloir');
  assertEqual([place.kind, place.text, place.next.id], ['cours', 'Cours · leçon 1 sur 3', 'le-clouage']);
  assertEqual(lessonPlace(lessons, 'le-clouage').next, null);
  assertEqual(lessonPlace(lessons, 'le-coup-du-berger').text, 'Pièges d’ouverture · leçon 2 sur 2');
  assertEqual(lessonPlace(lessons, 'brouillon'), null);
});

test('adresse d’une leçon : son étape pour un membre, sinon sa page publique dans la langue du site', () => {
  const french = { id: 'mat-du-couloir', slug: null };
  const english = { id: 'mat-du-couloir', slug: 'back-rank-mate' };
  assertEqual([lessonHref(french, true), lessonHref(french, false)], ['#/lecon/mat-du-couloir', '/lecon/mat-du-couloir']);
  setLang('en');
  assertEqual([lessonHref(english, true), lessonHref(english, false)], ['#/lecon/mat-du-couloir', '/en/lesson/back-rank-mate']);
  assertEqual(lessonHref(french, false), '/lecon/mat-du-couloir', 'leçon pas encore traduite');
  setLang('fr');
});
