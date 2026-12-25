// Titres d'index.html : une vue à la fois est affichée, et chacune a son titre principal ; le logo n'en est pas un.
const page = readText('public/index.html');
const main = /<main>([\s\S]*)<\/main>/.exec(page);

test('Les vues sont toutes dans <main>', () => {
  assertEqual((page.match(/<main>/g) || []).length, 1);
  assertEqual((main[1].match(/<div class="view[ "]/g) || []).length, (page.match(/<div class="view[ "]/g) || []).length);
});

test('Chaque vue a un titre principal, et rien d’autre n’en a', () => {
  const views = main[1].split(/(?=<div class="view[ "])/).slice(1);
  const without = views.filter((view) => !/<h1[ >]/.test(view)).map((view) => /id="([^"]+)"/.exec(view)[1]);
  /* La page d'un tournoi écrit le sien (tournaments.js), à la place de la liste et de son titre. */
  assertEqual(without, []);
  assertEqual((page.match(/<h1[ >]/g) || []).length, (main[1].match(/<h1[ >]/g) || []).length, 'hors des vues');
});

test('L’accueil : la promesse est le titre, la page et sa description disent qu’on joue sans compte', () => {
  assertEqual(/<h1 id="welcomeTitle">([^<]+)<\/h1>/.exec(page)[1], 'Joue aux échecs, tout de suite.');
  assertEqual(/sans inscription/.test(/<title>([^<]+)<\/title>/.exec(page)[1]), true);
  const description = /<meta name="description" content="([^"]+)">/.exec(page)[1];
  assertEqual(/sans compte/.test(description) && description.length <= 160, true);
});
