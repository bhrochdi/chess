// Ordre de chargement des scripts (public/index.html) : un nom lu par une minuterie doit être déclaré
// plus tôt que tout fichier qui l'appelle, sinon « inClub is not defined » tant que la page charge.
const scripts = [...readText('public/index.html').matchAll(/<script src="(js\/[^"]+)"/g)].map((m) => 'public/' + m[1]);
const sources = Object.fromEntries(scripts.map((s) => [s, readText(s)]));

for (const name of ['inClub', 'clubTab']) {
  test(`${name} : déclaré une fois, avant tous les fichiers qui l'utilisent`, () => {
    const declaration = new RegExp(`^(?:let|const|var)\\s+${name}\\b`, 'm');
    const use = new RegExp(`\\b${name}\\b`);
    const declaring = scripts.filter((s) => declaration.test(sources[s]));
    assertEqual(declaring.length, 1, 'fichiers qui déclarent ' + name);
    const rank = scripts.indexOf(declaring[0]);
    const tooEarly = scripts.filter((s, i) => i < rank && use.test(sources[s]));
    assertEqual(tooEarly, [], 'fichiers chargés avant la déclaration de ' + name + ' (' + declaring[0] + ')');
  });
}
