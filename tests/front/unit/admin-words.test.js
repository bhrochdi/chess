// Administration en anglais, avec le vrai catalogue : phrases du journal et messages de l'éditeur de leçons.
setLang('en');
loadScript('public/js/i18n/en.js');
loadScript('public/js/core/admin-topics.js');

test('chaque modèle de phrase du serveur mène à sa propre traduction, jamais à celle d’un autre', () => {
  for (const [key, text] of Object.entries(langServer)) {
    const values = ['Zoé', '7', 'Ana', 'Bo', '1-0'];
    assertEqual(txServer(fillWords(key, values)), fillWords(text, values), key);
  }
});

test('journal : phrases telles que le serveur les enregistre', () => {
  const lines = {
    'Tournoi « Coupe d’hiver » : R2 Zoé–Max = 1/2-1/2': 'Tournament “Coupe d’hiver”: R2 Zoé–Max = 1/2-1/2',
    'Tournoi « Coupe d’hiver » : R2 Zoé–Max = effacé': 'Tournament “Coupe d’hiver”: R2 Zoé–Max = cleared',
    'Suppression d’un message du salon « Général » (Zoé)': 'Message deleted in room “Général” (Zoé)',
    'Suppression d’un message du salon « Général » (compte supprimé)': 'Message deleted in room “Général” (deleted account)',
    'Leçon « Fin. Partie » modifiée': 'Lesson “Fin. Partie” edited',
    'Rôle de Zoé → moderator': 'Role of Zoé → moderator',
    'Une phrase d’une autre version': 'Une phrase d’une autre version',
  };
  for (const [line, english] of Object.entries(lines)) assertEqual(txServer(line), english);
});

test('éditeur de leçons : les morceaux emboîtés sont tous traduits', () => {
  const messages = [
    ['Leçon « apercu » : titre manquant.', 'Lesson “apercu”: title missing.'],
    ['Leçon « apercu » : étape 2, question sans indice.', 'Lesson “apercu”: step 2, question without a hint.'],
    ['Étape 3 : coup « Nf9 » illégal ou inconnu.', 'Step 3: move “Nf9” illegal or unknown.'],
    ['Étape 1 : autre mat possible, Qh5#, Bc4# ; ajoute-le aux coups acceptés.',
      'Step 1: another mate is possible, Qh5#, Bc4#; add it to the accepted moves.'],
    ['Titre : coup en notation anglaise (« Nf3 ») ; écris-le à la française (R, D, T, F, C).\n'
      + 'Étape 2, indice : coup en notation anglaise (« Qh5 ») ; écris-le à la française (R, D, T, F, C).',
      'Title: move in English notation (“Nf3”); write it the French way (R, D, T, F, C).\n'
      + 'Step 2, hint: move in English notation (“Qh5”); write it the French way (R, D, T, F, C).'],
  ];
  for (const [message, english] of messages) assertEqual(txServer(message), english);
});

test('tuiles : titres, nombres et dates en anglais', () => {
  assertEqual(ADMIN_TOPICS.map(t => t.title), ['Accounts', 'Games', 'Rooms', 'Tournaments', 'Academy lessons', 'Log and maintenance']);
  assertEqual(adminTopicLine('comptes', { accounts: 0 }), '0 accounts');
  assertEqual(adminTopicLine('parties', { playing: 1, open: 2 }), '1 game in progress, 2 open challenges');
  assertEqual(adminTopicLine('lecons', { lessons: 32, drafts: 1 }), '32 lessons, 1 of them a draft');
  assertEqual(adminTopicLine('journal', { lastAction: Date.UTC(2026, 11, 7, 12) }), 'Last action on 07/12/2026');
});
