// Test de fumée navigateur : un scénario HTTP complet dans Chromium (l'application a besoin du serveur).
// Toute erreur console, exception de page, dialogue ou réponse HTTP >= 400 fait échouer le test.
import { chromium } from 'playwright-core';

const BASE_URL = process.env.BASE_URL || 'http://web/';
const T = 20000;
const errors = [];
let scenario = '';
let step = '';

const browser = await chromium.launch({ args: ['--no-sandbox'] });
const context = await browser.newContext({ locale: 'fr-FR' });
let page = null;

function record(kind, msg) {
  errors.push({ scenario, step, kind, msg });
}

function collect(p, origin) {
  p.on('console', (m) => { if (m.type() === 'error') record('console.error', m.text()); });
  p.on('pageerror', (e) => record('pageerror', String(e.stack || e)));
  p.on('dialog', (d) => { record('dialog', d.message()); d.dismiss().catch(() => {}); });
  p.on('response', (r) => {
    if (r.status() >= 400 && new URL(r.url()).origin === origin) record('http ' + r.status(), r.url());
  });
}

async function newPage(origin) {
  const p = await context.newPage();
  collect(p, origin);
  await p.route('**/*', (route) => {
    const u = new URL(route.request().url());
    if (u.pathname === '/favicon.ico') return route.fulfill({ status: 204 });
    if (u.protocol === 'file:' || u.origin === origin) return route.continue();
    return route.fulfill({ status: 200, body: '' });
  });
  return p;
}

/* Navigateur supplémentaire : refus de la mesure d'audience déjà enregistré, sans bandeau des cookies
   (le parcours du bandeau est vérifié une fois, dans le scénario http). */
async function refuseAudience(ctx) {
  await ctx.addCookies([{ name: 'lc_audience', value: 'off', url: BASE_URL }]);
}

/* Attend que fn(arg), exécutée dans la page, soit vraie. Remplace page.waitForFunction, qui évalue sa
   condition comme une chaîne et que la politique de sécurité du site (CSP sans 'unsafe-eval') bloque ;
   page.evaluate n'y est pas soumis. Le test vérifie ainsi l'application avec sa vraie CSP. */
async function until(p, fn, arg, { timeout = T } = {}) {
  const deadline = Date.now() + timeout;
  for (;;) {
    try { if (await p.evaluate(fn, arg)) return; }
    catch (e) { if (!/context was destroyed|navigation/i.test(String(e.message))) throw e; }
    if (Date.now() > deadline) throw new Error('condition non remplie après ' + timeout + ' ms : ' + String(fn).slice(0, 120));
    await new Promise((r) => setTimeout(r, 100));
  }
}

const wait = (sel, opts = {}) => page.waitForSelector(sel, { timeout: T, ...opts });
const waitText = (sel, text) =>
  until(page, ([s, t]) => (document.querySelector(s)?.textContent || '').includes(t),
    [sel, text], { timeout: T });
/* Interrupteur du menu « Plus » (thème, sons) : le menu reste ouvert, on le referme. */
const setting = async (id) => {
  await page.click('#moreBtn');
  await page.click(id);
  await page.keyboard.press('Escape');
  await wait('#moreMenu', { state: 'hidden' });
};
/* Section de la barre (jouer, probleme, academie), rubrique du Club, ou aide (menu « Plus »), puis attente de sa
   vue. L'onglet Club ramène à la rubrique quittée en dernier : la barre des rubriques mène à la bonne. */
const IN_CLUB = ['joueurs', 'regarder', 'classement', 'salons', 'messages', 'tournois'];
const openSection = async (p, section) => {
  if (section === 'aide') { await p.click('#moreBtn'); await p.click('#moreMenu [data-more=aide]'); return; }
  if (!IN_CLUB.includes(section)) { await p.click(`.mainnav a[data-nav=${section}]`); return; }
  await p.click('.mainnav a[data-nav=club]');
  await p.click(`#clubNav a[data-club=${section}]`);
};
const nav = async (section, v) => {
  await openSection(page, section);
  await wait(`#view-${v}.active`);
};
/* Ligne « Choisis ta partie » de l'accueil : ordinateur, a-deux, en-ligne. */
const tile = async (mode, v) => {
  await nav('jouer', 'play');
  await page.click(`.mode-row[href="#/jouer/${mode}"]`);
  await wait(`#view-${v}.active`);
};
/* Entrée du menu du compte, sous l'avatar : #menuProfile, #menuAdmin, #btnLogout… */
const account = async (item, v) => {
  await page.click('#accountBtn');
  await page.click(item);
  if (v) await wait(`#view-${v}.active`);
};
const clubTab = async (tab) => {
  await openSection(page, tab);
  await wait(`#club-${tab}:not([hidden])`);
};
const S = (name) => { step = name; };

async function http() {
  scenario = 'http';
  const origin = new URL(BASE_URL).origin;
  page = await newPage(origin);

  S('chargement');
  const deadline = Date.now() + 60000;
  for (;;) {
    try { await page.goto(BASE_URL, { timeout: 10000 }); break; }
    catch (e) { if (Date.now() > deadline) throw e; await new Promise((r) => setTimeout(r, 2000)); }
  }
  await until(page, () => document.querySelectorAll('#localBoard .sq').length === 64, null, { timeout: T });

  await wait('#welcomeTitle', { state: 'visible' });

  /* Le bandeau des cookies s'ouvre tant qu'aucun choix n'est fait ; le refus est mémorisé pour ce navigateur. */
  S('cookies : refus de la mesure d\'audience');
  await wait('#cookiePanel', { state: 'visible' });
  const originalViewport = page.viewportSize();
  for (const width of [360, 390, 768, 1024, 1366, 1920]) {
    await page.setViewportSize({ width, height: 900 });
    for (const theme of ['nuit', 'clair']) {
      await setting('#btnTheme');
      const layout = await page.evaluate(() => ({
        theme: document.documentElement.dataset.theme,
        width: document.documentElement.scrollWidth,
        playEnd: document.querySelector('#btnPlayNow').getBoundingClientRect().bottom,
        consentStart: document.querySelector('#cookiePanel').getBoundingClientRect().top
      }));
      if (layout.theme !== theme || layout.width > width || layout.playEnd > layout.consentStart) {
        throw new Error('Disposition de l’accueil à ' + width + ' px : ' + JSON.stringify(layout));
      }
    }
  }
  await page.setViewportSize(originalViewport);
  await page.click('#cookieNo');
  await wait('#cookiePanel', { state: 'hidden' });

  /* Thème : clair dans un navigateur neuf ; le bouton bascule, le choix survit au rechargement. */
  S('thème : clair par défaut');
  const theme = () => page.evaluate(() => ({
    root: document.documentElement.dataset.theme,
    pressed: document.getElementById('btnTheme').getAttribute('aria-checked'),
    bg: getComputedStyle(document.body).backgroundColor,
  }));
  const expectTheme = (got, root, pressed) => {
    const bg = root === 'clair' ? 'rgb(248, 243, 237)' : 'rgb(18, 20, 25)';
    if (got.root !== root || got.pressed !== pressed || got.bg !== bg) {
      throw new Error('thème attendu ' + JSON.stringify({ root, pressed, bg }) + ', obtenu ' + JSON.stringify(got));
    }
  };
  const initial = await theme();
  expectTheme(initial, 'clair', 'false');
  await setting('#btnTheme');
  const dark = await theme();
  expectTheme(dark, 'nuit', 'true');

  S('thème : clair, puis rechargement');
  await setting('#btnTheme');
  const light = await theme();
  expectTheme(light, 'clair', 'false');
  if (light.bg === dark.bg) throw new Error('le fond doit changer avec le thème : ' + dark.bg);
  await page.reload();
  await until(page, () => document.querySelectorAll('#localBoard .sq').length === 64, null, { timeout: T });
  expectTheme(await theme(), 'clair', 'false');

  S('thème : retour au sombre, puis rechargement');
  await setting('#btnTheme');
  expectTheme(await theme(), 'nuit', 'true');
  await page.reload();
  await until(page, () => document.querySelectorAll('#localBoard .sq').length === 64, null, { timeout: T });
  expectTheme(await theme(), 'nuit', 'true');
  if ((await theme()).bg !== dark.bg) throw new Error('le fond sombre doit revenir');

  S('inscription');
  await page.click('#btnAuth');
  await page.click('#tabRegister');
  await page.fill('#authEmail', 'fumee@example.test');
  await page.fill('#authPseudo', 'Fumee');
  await page.fill('#authPass', 'fumee-123');
  await page.click('#authSubmit');
  await wait('#topUser', { state: 'visible' });
  await waitText('#welcomeKicker', 'Bon retour, Fumee');
  await wait('#topOnline', { state: 'visible' });

  for (const [section, v] of [['jouer', 'play'], ['probleme', 'probleme'], ['regarder', 'watch'], ['tournois', 'tournois'], ['classement', 'leaderboard'], ['salons', 'club'],
    ['academie', 'academie'], ['aide', 'aide']]) {
    S('section ' + section);
    await nav(section, v);
  }

  S('menu du compte');
  await account('#menuProfile', 'profile');
  await waitText('#profileLine', 'Fumee');
  await waitText('#menuSub', 'ADMIN');
  await page.click('#accountBtn');
  await page.keyboard.press('Escape');
  await wait('#accountMenu', { state: 'hidden' });
  await account('#menuAdmin', 'admin');

  S('pages de Jouer et du Club');
  await tile('a-deux', 'local');
  await waitText('#localTitle', 'À deux');
  await tile('en-ligne', 'lobby');
  for (const tab of ['messages', 'joueurs', 'salons']) await clubTab(tab);
  await clubTab('joueurs');
  await waitText('#playersList', 'Fumee');
  await nav('aide', 'aide');
  await account('#menuAdmin', 'admin');

  S('adresses : retour, suivant, rechargement');
  await page.goBack();
  await wait('#view-aide.active');
  await page.goForward();
  await wait('#view-admin.active');
  await page.reload();
  await wait('#view-admin.active');
  await waitText('#admStats', 'Comptes');

  S('administration : adresse inconnue');
  await page.goto(BASE_URL + '#/admin/inconnu');
  await until(page, () => location.hash === '#/admin' && !document.querySelector('#admTopics').hidden, null, { timeout: T });

  S('aide : sommaire');
  await nav('aide', 'aide');
  await page.click('.help-toc a[href="#/aide/faq"]');
  await until(page, () => location.hash === '#/aide/faq' && document.activeElement?.id === 'aide-faq', null, { timeout: T });

  S('aide : recherche dans les questions fréquentes');
  await page.fill('#faqSearch', 'mot de passe');
  await until(page, () => {
    const items = [...document.querySelectorAll('#faqList .faq-item')];
    const shown = items.filter((d) => !d.hidden);
    return shown.length > 0 && shown.length < items.length;
  }, null, { timeout: T });
  /* Les nouveautés ont chacune leur question : une recherche par leur nom en trouve une. */
  for (const word of ['analyser la partie', 'revanche', 'echecs960', 'alerte', 'installer']) {
    await page.fill('#faqSearch', word);
    await until(page, () => document.querySelector('#faqEmpty').hidden
      && [...document.querySelectorAll('#faqList .faq-item')].some((d) => !d.hidden), null, { timeout: T });
  }
  await page.fill('#faqSearch', '');

  S('partie locale contre l\'ordinateur');
  await tile('ordinateur', 'local');
  await waitText('#localStatus', 'À toi');   // partie reprise ou créée : l'échiquier attend un coup
  await page.locator('#localBoard .sq').nth(52).click();
  await page.locator('#localBoard .sq').nth(36).click();
  await until(page,
    () => [...document.querySelectorAll('#localMoves .ply')].filter((s) => s.textContent.trim()).length >= 2,
    null, { timeout: T });

  await wait('#localBoard .piece-arrives .pc');

  S('annulation contre l\'ordinateur');
  await page.click('#btnLocalUndo');
  await until(page,
    () => [...document.querySelectorAll('#localMoves .ply')].filter((s) => s.textContent.trim()).length === 0,
    null, { timeout: T });

  S('réglages : pour la prochaine partie');
  await page.click('#btnLocalSettings');
  await page.selectOption('#localLevel', 'ai-3');
  await page.click('#btnLocalKeep');
  await waitText('#localSummary', 'Débutant');         // celle-ci continue
  await page.click('#btnLocalSettings');
  await page.click('#btnLocalNew');
  await waitText('#localSummary', 'Club');
  if (await page.isVisible('#localSettings')) throw new Error('les réglages doivent se refermer');

  S('partie en ligne');
  await tile('en-ligne', 'lobby');
  await page.click('#btnCreateGame');
  await wait('#view-online.active');
  await waitText('#onlineStatus', 'attente');
  if (!/#\/partie\/g[0-9a-f]+$/.test(page.url())) throw new Error('adresse de la partie attendue : ' + page.url());
  await waitText('#waitStart', 'La partie commence dès que ton ami la rejoint.');
  const invite = await page.evaluate(() => ({ link: document.querySelector('#waitLink').value, whatsapp: document.querySelector('#waitWhatsapp').href }));
  if (!/\/partie\/g[0-9a-f]+$/.test(invite.link) || !invite.whatsapp.includes(encodeURIComponent(invite.link))) {
    throw new Error('lien du défi attendu : ' + JSON.stringify(invite));
  }
  await page.reload();
  await waitText('#onlineStatus', 'attente');
  await page.fill('#gameChatInput', 'coucou partie');
  await page.click('#gameChatSend');
  await waitText('#gameChatLog', 'coucou partie');
  await page.click('#btnOnlineLeave');
  await wait('#view-lobby.active');      // Retour : la page d'où l'on vient

  S('reprendre depuis l\'accueil');
  await nav('jouer', 'play');
  await waitText('#resumeTitle', 'Ton défi');
  await waitText('#resumeList', 'ordinateur');
  await tile('en-ligne', 'lobby');

  S('annulation du défi depuis la liste');
  await page.locator('#openGames button', { hasText: 'Annuler' }).first().click();
  await page.click('#confirmYes');
  await until(page, () => !document.querySelector('#openGames button.danger'), null, { timeout: T });

  S('annulation du défi depuis la partie');
  await page.click('#btnCreateGame');
  await wait('#view-online.active');
  await wait('#btnCancelChallenge', { state: 'visible' });
  await page.click('#btnCancelChallenge');
  await page.click('#confirmYes');
  await wait('#view-lobby.active');
  await until(page, () => !document.querySelector('#openGames button.danger'), null, { timeout: T });

  S('salon');
  await clubTab('salons');
  await page.fill('#salonInput', 'bonjour salon');
  await page.click('#salonSend');
  await waitText('#salonLog', 'bonjour salon');

  S('admin');
  await account('#menuAdmin', 'admin');
  await waitText('#admStats', 'Comptes');
  await page.click('#admTopics a[href="#/admin/salons"]');
  await wait('#admBack', { state: 'visible' });
  await page.fill('#admRoomName', 'Analyses');
  await page.click('#admRoomCreate');
  await waitText('#admRooms', 'Analyses');
  // Un sujet a son adresse : un rechargement y revient, avec ses seules cartes.
  await page.goto(BASE_URL + '#/admin/tournois');
  // Rechargé en plein chargement : les requêtes coupées ne doivent afficher aucune alerte.
  await page.reload();
  await wait('#admTournNom', { state: 'visible' });
  await wait('#admRoomName', { state: 'hidden' });
  await page.fill('#admTournNom', 'Tournoi fumée');
  await page.click('#admTournCreate');
  await waitText('#admTournList', 'Tournoi fumée');

  S('éditeur de leçon : échiquier');
  await page.click('#admBack');
  await page.click('#admTopics a[href="#/admin/lecons"]');
  await page.click('#admLessonNew');
  await wait('#view-admin-lecon.active');
  const play = '#lessonEdSteps .lesson-step input[data-f="play"]';
  const sq = (name) => `#lessonEdSteps .lesson-step .board.playable .sq[aria-label="${name}"]`;
  await page.click(play);
  await page.click(sq('e2'));
  await page.click(sq('e4'));
  await until(page, (sel) => document.querySelector(sel).value === 'e4', play, { timeout: T });
  // La position suivante vient du serveur : l'échiquier rejoue une fois l'aperçu revenu.
  await page.click(sq('e7'));
  await page.click(sq('e5'));
  await until(page, (sel) => document.querySelector(sel).value === 'e4 e5', play, { timeout: T });
  await page.click('#lessonEdSteps .lesson-step textarea');
  await until(page, () => !document.querySelector('#lessonEdSteps .lesson-step .board').classList.contains('playable')
    && document.querySelector('#lessonEdSteps .lesson-step-caption').textContent === '', null, { timeout: T });

  S('éditeur de leçon : message d\'enregistrement');
  await page.fill('#lessonEdTitle', 'Leçon fumée');
  await page.fill('#lessonEdSummary', 'Un résumé.');
  // Enregistrer aussitôt après la frappe : l'aperçu part ensuite, et ne doit pas effacer le message.
  await page.fill('#lessonEdSteps .lesson-step textarea', 'Un texte.');
  const drawn = page.waitForResponse((r) => r.url().includes('/api/academy.php') && (r.request().postData() || '').includes('"preview"'), { timeout: T });
  await page.click('#lessonEdSave');
  await waitText('#lessonEdMsgs', 'Leçon enregistrée.');
  await (await drawn).finished();
  await page.waitForTimeout(300);
  await waitText('#lessonEdMsgs', 'Leçon enregistrée.');
  // La modification suivante le retire : la leçon affichée n'est plus celle enregistrée.
  await page.fill('#lessonEdSummary', 'Un autre résumé.');
  await until(page, () => !document.querySelector('#lessonEdMsgs').textContent.includes('Leçon enregistrée.'), null, { timeout: T });
  await account('#menuAdmin', 'admin');

  /* Le journal est en français dans la base : la page le traduit, comme les messages de l'éditeur. */
  S('administration en anglais');
  await page.goto(BASE_URL + '?lang=en#/admin/journal');
  await waitText('#admLog', 'Room “Analyses” created');
  await waitText('#admLog', 'Tournament “Tournoi fumée” created');
  await until(page, () => document.title.startsWith('Log and maintenance'), null, { timeout: T });
  await page.click('#admBack');
  await waitText('#admTopics', 'Academy lessons');
  await page.click('#admTopics a[href="#/admin/lecons"]');
  await page.click('#admLessonNew');
  await waitText('#lessonEdHeading', 'New lesson');
  await waitText('#lessonEdMsgs', 'title missing.');
  await page.goto(BASE_URL + '?lang=fr#/admin');
  await waitText('#admTopics', 'Leçons de l\'Académie');

  S('tournois');
  await nav('tournois', 'tournois');
  await waitText('#tournList', 'Tournoi fumée');
  await page.locator('#tournList button', { hasText: 'Voir' }).first().click();
  await until(page, () => /^#\/tournoi\/t[0-9a-f]+$/.test(location.hash), null, { timeout: T });
  await page.locator('button', { hasText: "M'inscrire" }).first().click();
  await page.locator('button', { hasText: 'Me désinscrire' }).first().waitFor({ timeout: T });
  await page.waitForTimeout(7000);
  await page.click('.back-link[href="#/tournois"]');
  await waitText('#tournList', 'Tournoi fumée');

  S('téléphone : barre du bas');
  await page.setViewportSize({ width: 390, height: 844 });
  await until(page, () => getComputedStyle(document.querySelector('.mainnav')).position === 'fixed', null, { timeout: T });
  await nav('regarder', 'watch');
  await nav('salons', 'club');
  await page.setViewportSize({ width: 1280, height: 720 });

  S('académie');
  await nav('academie', 'academie');
  await waitText('#acadTotal', '31');
  await waitText('#acadGroups', 'Le mat du couloir');
  // Rien de commencé : le coup du berger est mis en avant.
  await waitText('#acadFeatured', 'Le coup du berger');
  const row = (title) => page.locator('#acadGroups li a', { hasText: title });
  // Ouverture refusée par le serveur : le message s'affiche au-dessus du catalogue, sans erreur de page.
  await page.route('**/api/academy.php', (route) => (route.request().postData() || '').includes('"open"')
    ? route.fulfill({ status: 200, contentType: 'application/json', body: '{"ok":false,"error":"Ouverture refusée (test)."}' })
    : route.continue());
  await row('Le mat du couloir').click();
  await waitText('#acadError', 'Ouverture refusée (test).');
  await page.unroute('**/api/academy.php');
  await waitText('#acadFeatured', 'Le mat du couloir');
  await page.click('#acadFeaturedLink');
  await waitText('#acadStep', 'Étape 1 sur 5');
  await waitText('#acadPlace', 'Cours · leçon 1 sur 10');
  await until(page, () => location.hash.startsWith('#/lecon/'), null, { timeout: T });
  for (const n of [2, 3, 4]) {
    await page.click('#acadNext');
    await waitText('#acadStep', 'Étape ' + n + ' sur 5');
  }
  // Cases dans l'ordre d'affichage (Blancs en bas) : b1 = 58e, b2 = 50e, b8 = 2e.
  const square = (n) => page.click('#acadBoard .sq:nth-child(' + n + ')');
  await square(58); await square(50);
  await waitText('#acadFeedback', "Ce n'est pas le coup attendu.");
  await page.click('#acadHint');
  await waitText('#acadHintText', 'ses propres pions');
  await square(58); await square(2);
  await waitText('#acadFeedback', 'Bravo');
  await page.click('#acadNext');
  await waitText('#acadStep', 'Étape 5 sur 5');
  await waitText('#acadNext', 'Terminer');
  await page.click('#acadNext');
  await waitText('#acadStep', 'leçon terminée');
  await waitText('#acadNextLesson', 'Leçon suivante : ');
  // « Toutes les leçons » ramène au catalogue : la leçon y est terminée, la suivante est proposée.
  await page.click('#acadBack');
  await waitText('#acadGroups', '1 / 10 terminée');
  await until(page, () => location.hash === '#/academie/cours', null, { timeout: T });
  await waitText('#acadNote', '1 leçon terminée sur 31');
  await waitText('#acadFeaturedWhy', 'Ensuite');
  // Téléphone : une liste à la fois.
  await page.setViewportSize({ width: 390, height: 844 });
  await page.click('#acadTabs [data-kind="piege"]');
  await until(page, () => [...document.querySelectorAll('#acadGroups section')].filter(s => s.offsetHeight).map(s => s.dataset.kind).join() === 'piege',
    null, { timeout: T });
  await page.setViewportSize({ width: 1280, height: 720 });
  await account('#menuProfile', 'profile');
  await waitText('#profileAcademy', '1 leçon terminée sur ');

  S('déconnexion');
  await nav('academie', 'academie');
  await row('Le piège de Légal').click();
  await waitText('#acadStep', 'Étape 1 sur');
  await nav('jouer', 'play');
  await page.waitForTimeout(9000);
  await account('#btnLogout', 'play');
  await waitText('#profileLine', 'Connecte-toi');
  await wait('#welcomeCard', { state: 'visible' });

  // Un autre compte dans le même onglet ne retrouve ni la leçon ni la progression du précédent.
  S('académie, autre compte');
  await page.click('#btnAuth');
  await page.click('#tabRegister');
  await page.fill('#authEmail', 'eleve2@example.test');
  await page.fill('#authPseudo', 'Eleve2');
  await page.fill('#authPass', 'eleve-1234');
  await page.click('#authSubmit');
  await waitText('#profileLine', 'Eleve2');
  await nav('academie', 'academie');
  await waitText('#acadGroups', '0 / 10 terminée');
  await until(page, () => $('acadLesson').hidden, null, { timeout: T });
  await account('#btnLogout', 'play');
  await waitText('#profileLine', 'Connecte-toi');

  S('invité');
  await page.click('#btnAuth');
  await page.click('#authForgot');
  await waitText('#authTitle', 'Mot de passe oublié ?');
  if (await page.isVisible('#authPass')) throw new Error('demander un lien ne demande pas de mot de passe');
  await page.click('#tabLogin');
  await waitText('#authTitle', 'Bon retour au Cercle.');
  await page.fill('#authPseudo', '');
  await page.click('#authGuest');
  await waitText('#profileLine', 'Invite_');
  await page.reload();
  await waitText('#profileLine', 'Invite_');
}


/* Première visite : un clic ouvre la partie, sans compte ni fenêtre ; le premier coup reçoit sa réponse. */
async function firstClick() {
  scenario = 'premier clic';
  const origin = new URL(BASE_URL).origin;
  const visitor = await browser.newContext({ locale: 'fr-FR', viewport: { width: 390, height: 844 } });
  await refuseAudience(visitor);
  page = await visitor.newPage();
  collect(page, origin);

  S('un clic');
  await page.goto(BASE_URL);
  await wait('#btnAuth', { state: 'visible' });
  await page.click('#btnPlayNow');
  await wait('#view-local.active');
  await waitText('#localStatus', 'À toi : tu as les Blancs');
  const seen = await page.evaluate(() => {
    const board = document.querySelector('#localBoard').getBoundingClientRect();
    return { top: board.top, bottom: board.bottom, right: board.right, tabs: document.querySelector('.mainnav').getBoundingClientRect().top,
      settings: document.querySelector('#localSettings').open };
  });
  if (seen.top < 0 || seen.bottom > seen.tabs || seen.right > 390 || seen.settings) {
    throw new Error('échiquier entier et réglages repliés attendus à 390 px : ' + JSON.stringify(seen));
  }
  await waitText('#profileLine', 'Invite_');
  if (await page.isVisible('#authOverlay')) throw new Error('aucune fenêtre ne doit s’ouvrir');

  S('un coup joué');
  await page.locator('#localBoard .sq').nth(52).click();
  await page.locator('#localBoard .sq').nth(36).click();
  await until(page,
    () => [...document.querySelectorAll('#localMoves .ply')].filter((s) => s.textContent.trim()).length === 2,
    null, { timeout: T });

  S('la partie attend sur l’accueil');
  await nav('jouer', 'play');
  await waitText('#resumeTitle', 'contre l’ordinateur');
  await until(page, () => document.querySelectorAll('#resumeBoard .sq').length === 64, null, { timeout: T });
  await page.click('#btnResume');
  await wait('#view-local.active');

  S('fin : le résultat dans le panneau, puis l’aperçu de l’analyse');
  await page.click('#btnLocalResign');
  await page.click('#confirmYes');
  await waitText('#localStatus', 'Tu as abandonné');
  await wait('#btnLocalAgain', { state: 'visible' });
  await waitText('#localAnalyseNote', 'compte gratuit');

  S('installation proposée après la partie, puis remise à plus tard');
  const linkHidden = () => page.evaluate(() => document.querySelector('#localInstall').hidden);
  if (!await linkHidden()) throw new Error('rien à installer : pas de lien');
  await page.evaluate(() => dispatchEvent(new Event('beforeinstallprompt', { cancelable: true })));
  await page.click('#localInstall');
  await wait('#btnInstall', { state: 'visible' });
  await page.click('#installLater');
  await wait('#installOverlay', { state: 'hidden' });
  if (!await linkHidden()) throw new Error('« Plus tard » retire le lien');
  await page.click('#btnLocalAnalyse');
  await wait('#analysisInvite', { state: 'visible' });
  await waitText('#analysisInviteText', 'reste au compte invité');
  await page.click('#btnAnalysisReplay');
  await wait('#view-local.active');
  await waitText('#localStatus', 'À toi');
  await visitor.close();
}

/* Une action qui demande un compte reprend une fois le compte ouvert : une leçon, puis un défi reçu par un lien. */
async function resume() {
  scenario = 'reprise';
  const origin = new URL(BASE_URL).origin;
  const visitor = await browser.newContext({ locale: 'fr-FR', viewport: { width: 390, height: 844 } });
  await refuseAudience(visitor);
  page = await visitor.newPage();
  collect(page, origin);

  S('leçon');
  // Sans compte, la page publique donne la leçon entière, réponses repliées ; « Jouer cette leçon » ouvre la fenêtre de compte.
  await page.goto(BASE_URL + 'lecon/mat-du-couloir');
  await wait('.lesson svg.board');
  if (await page.isVisible('.step details .moves')) throw new Error('la réponse doit être repliée');
  await page.click('.step summary');
  await waitText('.step details[open] .moves', '2. Tb8#');
  await page.click('.lesson .btn');
  await waitText('#authTitle', 'Continue la leçon.');
  // Refermée, elle laisse le catalogue, la leçon de l'adresse mise en avant.
  await page.keyboard.press('Escape');
  await waitText('#acadFeaturedTitle', 'Le mat du couloir');
  await waitText('#acadGroups', '10 leçons');
  await page.click('#acadLogin');
  await waitText('#authTitle', 'Continue la leçon.');
  await waitText('#authReasonText', 'Ton compte créé, la leçon s’ouvre');
  if (await page.isVisible('#authGuest')) throw new Error('un invité ne peut pas suivre une leçon : pas de bouton');
  await page.fill('#authPseudo', 'Reprise');
  await page.fill('#authEmail', 'reprise@example.test');
  await page.fill('#authPass', 'reprise-123');
  await page.press('#authPass', 'Enter');
  await waitText('#acadStep', 'Étape 1 sur');

  S('défi par un lien');
  const game = await page.evaluate(async () => (await api('games', 'create', { mode: 'online', tc: null, color: 'w' })).game.id);
  const friendContext = await browser.newContext({ locale: 'fr-FR', viewport: { width: 390, height: 844 } });
  await refuseAudience(friendContext);
  const friend = await friendContext.newPage();
  collect(friend, origin);
  await friend.goto(origin + '/partie/' + game);
  await friend.click('a.btn');
  await until(friend, () => document.querySelector('#onlineStatus')?.textContent.includes('Reprise t’attend'), null, { timeout: T });
  await friend.click('#btnOnlineJoin');
  await until(friend, () => document.querySelector('#onlineStatus')?.textContent.includes('Au trait'), null, { timeout: T });
  await friendContext.close();
  await visitor.close();
}

/* Problème du jour : joué sur l'accueil sans compte, fini sur sa page, compté une fois connecté. */
async function dailyPuzzle() {
  scenario = 'probleme';
  const origin = new URL(BASE_URL).origin;

  /* Sans /api/ (ce que voit un robot) : l'accueil mène à la page publique, sans message d'erreur ni cadre vide. */
  S('accueil sans API');
  const robot = await browser.newContext({ locale: 'fr-FR', viewport: { width: 390, height: 844 } });
  page = await robot.newPage();
  await page.route('**/api/**', route => route.abort());
  await page.goto(BASE_URL);
  await wait('.home-puzzle a[href="/probleme"]', { state: 'visible' });
  if (await page.isVisible('#homePuzzleBoard')) throw new Error('un échiquier vide reste à l’écran');
  if ((await page.innerText('.home-puzzle')).includes('injoignable')) throw new Error('l’accueil sans API montre une erreur');
  await page.unroute('**/api/**');
  await page.click('.home-puzzle a[href="/probleme"]');
  await page.waitForURL('**/probleme', { timeout: T });
  if (await page.locator('.lesson-board svg.board').count() !== 1) throw new Error('/probleme ne montre pas la position du jour');
  await robot.close();

  const visitor = await browser.newContext({ locale: 'fr-FR', viewport: { width: 390, height: 844 } });
  await refuseAudience(visitor);
  page = await visitor.newPage();
  collect(page, origin);
  await page.goto(BASE_URL);
  await until(page, () => document.querySelectorAll('#homePuzzleBoard .sq').length === 64, null, { timeout: T });

  /* La page ne connaît pas la solution : chaque coup est demandé au serveur. */
  S('recherche des coups');
  const { side, wrong, key, mate } = await page.evaluate(async () => {
    const { puzzle } = await api('puzzles', 'today');
    const ask = (...moves) => api('puzzles', 'attempt', { day: puzzle.day, moves });
    let wrong = null, key = null, reply = null, mate = null;
    for (const uci of puzzle.board.legalMoves) {
      const answer = await ask(uci);
      if (answer.status === 'wrong') wrong = uci;
      else { key = uci; reply = answer; }
      if (wrong && key) break;
    }
    for (const uci of reply.status === 'continue' ? reply.shown[1].legalMoves : []) {
      if ((await ask(key, uci)).status === 'solved') { mate = uci; break; }
    }
    return { side: puzzle.side, wrong, key, mate };
  });
  const play = async (board, uci) => {
    for (const name of [uci.slice(0, 2), uci.slice(2, 4)]) {
      const index = (8 - +name[1]) * 8 + name.charCodeAt(0) - 97;
      await page.locator(board + ' .sq').nth(side === 'b' ? 63 - index : index).click();
    }
    if (uci.length === 5) await page.locator('.promo-choices button').first().click();
  };

  S('coup faux, puis coup clé sur l’accueil');
  await play('#homePuzzleBoard', wrong);
  await waitText('.home-puzzle [data-pz=status]', 'Pas tout à fait');
  await play('#homePuzzleBoard', key);
  if (mate) {
    await waitText('.home-puzzle [data-pz=status]', 'mate en un coup');
    S('le mat sur la page du problème');
    await page.click('.home-puzzle a[href="#/probleme"]');
    await wait('#view-probleme.active');
    await play('#puzzleBoard', mate);
  } else await nav('probleme', 'probleme');
  await waitText('#view-probleme [data-pz=title]', 'Résolu');

  S('garder la série');
  await page.click('#view-probleme [data-pz=keep]');
  await waitText('#authTitle', 'Garde ta série.');
  await page.click('#tabLogin');
  await page.fill('#authPseudo', 'Reprise');
  await page.fill('#authPass', 'reprise-123');
  await page.press('#authPass', 'Enter');
  await waitText('#view-probleme .pz-count', '1 jour');
  await waitText('#view-probleme .pz-week .done.today', 'résolu');
  await visitor.close();
}

/* Deux joueurs, deux sessions : défi, coups dans les deux sens, nulle proposée puis acceptée. */
async function duel() {
  scenario = 'duel';
  const origin = new URL(BASE_URL).origin;
  const other = await browser.newContext({ locale: 'fr-FR' });
  await refuseAudience(other);
  const pageA = await newPage(origin);
  const pageB = await other.newPage();
  collect(pageB, origin);
  const on = (p) => ({
    click: (sel) => p.click(sel),
    text: (sel, t) => until(p, ([s, x]) => (document.querySelector(s)?.textContent || '').includes(x), [sel, t], { timeout: T }),
    plies: (n) => until(p, (k) => [...document.querySelectorAll('#onlineMoves .ply')].filter((e) => e.textContent.trim()).length === k, n, { timeout: T }),
  });
  const register = async (p, name) => {
    await p.goto(BASE_URL);
    await until(p, () => document.querySelectorAll('#localBoard .sq').length === 64, null, { timeout: T });
    await p.waitForSelector('#view-play.active', { timeout: T });   // la session est connue
    /* Déconnecté : bouton Connexion. Invité (fin du scénario http) : menu du compte → Créer un compte. */
    if (await p.isVisible('#btnAuth')) await p.click('#btnAuth');
    else { await p.click('#accountBtn'); await p.click('#menuRegister'); }
    if (await p.isVisible('#tabRegister')) await p.click('#tabRegister');
    await p.fill('#authEmail', name.toLowerCase() + '@example.test');
    await p.fill('#authPseudo', name);
    await p.fill('#authPass', 'duel-1234');
    await p.click('#authSubmit');
    await on(p).text('#profileLine', name);
  };
  const A = on(pageA), B = on(pageB);
  page = pageA;

  S('inscriptions');
  await register(pageA, 'DuelBlanc');
  await register(pageB, 'DuelNoir');

  S('défi');
  for (const p of [pageA, pageB]) {
    await p.click('.mode-row[href="#/jouer/en-ligne"]');
    await p.waitForSelector('#view-lobby.active', { timeout: T });
  }
  await pageA.selectOption('#newColor', 'w');
  await A.click('#btnCreateGame');
  await A.text('#onlineStatus', 'attente');
  await pageA.waitForSelector('#onlineWait', { state: 'visible', timeout: T });
  await B.text('#openGames', 'DuelBlanc');
  await pageB.locator('#openGames button', { hasText: 'Rejoindre' }).first().click();
  await B.text('#onlineStatus', 'Au trait');
  await pageA.waitForSelector('#onlineWait', { state: 'hidden', timeout: T });

  S('coups');
  await A.text('#onlineStatus', 'à toi');
  await pageA.locator('#onlineBoard .sq').nth(52).click();
  await pageA.locator('#onlineBoard .sq').nth(36).click();
  await B.plies(1);
  await B.text('#onlineStatus', 'à toi');
  await pageB.locator('#onlineBoard .sq').nth(51).click();   // échiquier retourné : e7 vu des Noirs
  await pageB.locator('#onlineBoard .sq').nth(35).click();   // e5
  await A.plies(2);

  S('nulle');
  await B.click('#btnDraw');
  await A.text('#onlineStatus', 'propose la nulle');
  await A.click('#acceptDraw');
  await A.text('#onlineStatus', 'Partie nulle');
  await B.text('#onlineStatus', 'Partie nulle');

  S('relecture');
  for (const p of [pageA, pageB]) await p.waitForSelector('#onlineStatus .end-title', { timeout: T });
  const square = (p, i) => p.locator('#onlineBoard .sq').nth(i).textContent();
  await pageA.waitForSelector('#replayBar:not([hidden])', { timeout: T });
  await A.text('#replayPos', '2/2');
  await A.click('#replayFirst');
  await A.text('#replayPos', 'Position de départ');
  if ((await square(pageA, 52)) !== '♙' || (await square(pageA, 36)) !== '') throw new Error('position de départ attendue en relecture');
  await A.click('#replayNext');
  await A.text('#replayPos', '1/2');
  if ((await square(pageA, 36)) !== '♙') throw new Error('e4 attendu après le premier coup');
  await pageA.locator('#onlineMoves .ply.pick').nth(1).click();
  await A.text('#replayPos', '2/2');
  await pageA.keyboard.press('ArrowLeft');
  await A.text('#replayPos', '1/2');

  S('historique');
  await openSection(pageB, 'regarder');
  await B.text('#historyList', 'DuelBlanc');
  await B.text('#historyList', 'Nulle');
  await pageB.locator('#historyList button', { hasText: 'Revoir' }).first().click();
  await pageB.waitForSelector('#replayBar:not([hidden])', { timeout: T });
  await B.text('#replayPos', '2/2');

  S('revanche : proposée, retirée, reproposée, acceptée');
  await A.text('#rematchNote', 'tu prendras les Noirs');
  await A.click('#btnRematch');
  await A.text('#rematchNews', 'Revanche proposée à DuelNoir');
  await B.text('#rematchNews', 'DuelBlanc te propose une revanche');
  await A.click('#btnRematchCancel');
  await A.text('#btnRematch', 'Proposer une revanche');
  await B.text('#btnRematch', 'Proposer une revanche');
  await A.click('#btnRematch');
  await B.text('#btnRematch', 'Accepter la revanche');
  await B.click('#btnRematch');
  await B.text('#onlineStatus', 'à toi');        // couleurs inversées : Noir joue les Blancs
  await A.text('#onlineStatus', 'Au trait');     // l'auteur est mené à la revanche dès qu'elle commence
  await B.click('#btnResign');
  await B.click('#confirmYes');
  await A.text('#onlineStatus', 'DuelNoir');

  S('profil : ouvert du classement, défi envoyé en message');
  await openSection(pageB, 'classement');
  await pageB.locator('#leaderboardList a', { hasText: 'DuelBlanc' }).click();
  await B.text('#profileName', 'DuelBlanc');
  await B.text('#profileGames', 'contre DuelNoir');
  await B.text('#profileEloChange', 'à la dernière partie');
  await B.click('#profileChallenge');
  await B.text('#lobbyTitle', 'Défie DuelBlanc.');
  await B.click('#btnCreateGame');
  await B.click('#waitMessage');
  await B.text('#waitMessage', 'Envoyé à DuelBlanc');
  await openSection(pageA, 'messages');
  await pageA.locator('#dmThreads button', { hasText: 'DuelNoir' }).click();
  await pageA.locator('#dmLog a', { hasText: '/partie/' }).click();
  await pageA.waitForSelector('#btnOnlineJoin', { timeout: T });
  await A.click('#btnOnlineLeave');               // la page ne relit plus un défi qui va disparaître
  await B.click('#btnCancelChallenge');
  await B.click('#confirmYes');

  S('messages privés');
  for (const p of [pageA, pageB]) {
    await openSection(p, 'messages');
    await p.waitForSelector('#club-messages:not([hidden])', { timeout: T });
  }
  await pageA.fill('#dmNewPeer', 'DuelNoir');
  await A.click('#dmNewBtn');
  await A.text('#dmTitle', 'DuelNoir');
  await pageA.fill('#dmInput', 'bien joué');
  await A.click('#dmSend');
  await A.text('#dmLog', 'bien joué');
  await B.text('#dmThreads', 'DuelBlanc');
  await pageB.locator('#dmThreads button', { hasText: 'DuelBlanc' }).click();
  await B.text('#dmLog', 'bien joué');

  S('tournoi : partie liée et résultat reporté');
  const third = await browser.newContext({ locale: 'fr-FR' });
  await refuseAudience(third);
  const pageR = await third.newPage();
  collect(pageR, origin);
  const R = on(pageR);
  await pageR.goto(BASE_URL);
  await pageR.click('#btnAuth');
  await pageR.fill('#authPseudo', 'Fumee');
  await pageR.fill('#authPass', 'fumee-123');
  await pageR.click('#authSubmit');
  await R.text('#profileLine', 'ADMIN');
  await pageR.click('#accountBtn');
  await pageR.click('#menuAdmin');
  await pageR.click('#admTopics a[href="#/admin/tournois"]');
  await pageR.fill('#admTournNom', 'Coupe duel');
  await pageR.click('#admTournCreate');
  await R.text('#admTournDetail', 'Coupe duel');
  for (const [p, X] of [[pageA, A], [pageB, B]]) {
    await openSection(p, 'tournois');
    await X.text('#tournList', 'Coupe duel');
    await p.locator('#tournList .item', { hasText: 'Coupe duel' }).locator('button').click();
    await p.locator('button', { hasText: "M'inscrire" }).click();
    await p.locator('button', { hasText: 'Me désinscrire' }).waitFor({ timeout: T });
  }
  await pageR.locator('#admTournDetail button', { hasText: 'Lancer le tournoi' }).click();
  await R.text('#admTournDetail', 'En cours');
  await pageA.locator('button', { hasText: 'Jouer ma partie' }).waitFor({ timeout: T });
  await pageA.locator('button', { hasText: 'Jouer ma partie' }).click();
  await A.text('#onlineStatus', 'Au trait');
  await A.click('#btnResign');
  await A.click('#confirmYes');
  await A.text('#onlineStatus', 'Tu as abandonné');
  await pageR.click('.mainnav a[data-nav=jouer]');
  await pageR.click('#accountBtn');
  await pageR.click('#menuAdmin');
  await pageR.click('#admTopics a[href="#/admin/tournois"]');
  // Ligne du tournoi visé : déjà sélectionné, son bouton affiche « ✓ Géré » et non « Gérer ».
  await pageR.locator('#admTournList tr', { hasText: 'Coupe duel' }).locator('button', { hasText: /Gér/ }).click();
  await R.text('#admTournDetail', '0-1');
  await third.close();
  await other.close();
}

/* Un navigateur en anglais arrive sur la page française, qui lui propose l'anglais : la page, une partie et ses coups
   suivent, le choix reste, et le menu « Plus » ramène au français. */
async function english() {
  scenario = 'anglais';
  const origin = new URL(BASE_URL).origin;
  const visitor = await browser.newContext({ locale: 'en-GB', viewport: { width: 390, height: 844 } });
  await refuseAudience(visitor);
  page = await visitor.newPage();
  collect(page, origin);

  S('proposition à l’arrivée');
  await page.goto(BASE_URL + '#/jouer');
  await wait('#langBanner', { state: 'visible' });
  if (await page.evaluate(() => document.documentElement.lang) !== 'fr') throw new Error('le français est servi par défaut');
  await page.click('#langBannerYes');
  /* Le titre est traduit avant la fin des scripts : un clic trop tôt tomberait sur un bouton pas encore branché. */
  await until(page, () => document.documentElement.lang === 'en' && document.title.includes('Play chess online')
    && document.readyState === 'complete', null, { timeout: T });
  await waitText('#welcomeTitle', 'Play chess');
  const shown = await page.evaluate(() => ({ search: location.search, hash: location.hash, wide: document.documentElement.scrollWidth,
    banner: !document.querySelector('#langBanner').hidden, visible: getComputedStyle(document.body).visibility }));
  if (shown.search || shown.hash !== '#/jouer' || shown.wide > 390 || shown.banner || shown.visible !== 'visible') {
    throw new Error('même adresse, page visible et sans débordement attendues : ' + JSON.stringify(shown));
  }

  S('une partie : textes et notation');
  await page.click('#btnPlayNow');
  await waitText('#localStatus', 'White');
  await page.click('#localBoard [aria-label^="g1"]');
  await page.click('#localBoard [aria-label^="f3"]');
  await waitText('#localMoves', 'Nf3');
  await until(page,
    () => [...document.querySelectorAll('#localMoves .ply')].filter((s) => s.textContent.trim()).length === 2,
    null, { timeout: T });

  /* Le serveur de test n'envoie pas d'e-mail : on lit ce que la page lui demande, puis on ouvre le lien reçu. */
  S('e-mail demandé et lien reçu en anglais');
  const asked = [];
  await page.route('**/api/auth.php', (route) => {
    const body = route.request().postDataJSON();
    if (!['requestPasswordReset', 'confirmEmail'].includes(body.action)) return route.continue();
    asked.push(body);
    return route.fulfill({ status: 200, contentType: 'application/json', body: '{"ok":true}' });
  });
  await page.goto(BASE_URL + '#/mot-de-passe');
  await wait('#authOverlay.show');
  await page.fill('#authPseudo', 'alice');
  await page.click('#authSubmit');
  await waitText('#authMsg', 'If an account matches');
  if (asked[0]?.lang !== 'en') throw new Error('la page annonce sa langue : ' + JSON.stringify(asked));
  await page.goto(BASE_URL + '?lang=en&confirmer=' + '0'.repeat(48));
  await until(page, () => document.documentElement.lang === 'en' && location.search === '', null, { timeout: T });
  await until(page, () => document.body.textContent.includes('Email address confirmed.'), null, { timeout: T });
  if (asked[1]?.token !== '0'.repeat(48)) throw new Error('le jeton du lien part au serveur : ' + JSON.stringify(asked));
  await page.goto(BASE_URL + '?lang=en#/mot-de-passe/' + '0'.repeat(48));
  await waitText('#authTitle', 'Choose a new password.');
  if (/lang=|0000/.test(page.url())) throw new Error('adresse nettoyée attendue : ' + page.url());
  await page.unroute('**/api/auth.php');

  S('choix gardé, puis retour au français');
  await page.goto(BASE_URL + '#/jouer');
  await page.reload();
  await waitText('#resumeKicker', 'Welcome back');
  await page.click('#moreBtn');
  await page.click('#langChoice [lang=fr]');
  await until(page, () => document.documentElement.lang === 'fr', null, { timeout: T });
  await waitText('#resumeKicker', 'Bon retour');
  if (await page.isVisible('#langBanner')) throw new Error('le choix fait, la proposition ne revient pas');

  S('pages publiques : du français à l’anglais, puis l’application en anglais');
  await page.click('.privacy-footer a[href="/blog"]');
  await page.click('a[href="/blog/regles-des-echecs"]');
  await page.click('.site-foot a[href="/en/blog/chess-rules-for-beginners"]');
  await waitText('h1', 'The rules of chess');
  const article = await page.evaluate(() => ({ lang: document.documentElement.lang, wide: document.documentElement.scrollWidth,
    boards: document.querySelectorAll('.diagram svg.board').length }));
  if (article.lang !== 'en' || article.wide > 390 || article.boards < 2) {
    throw new Error('article anglais, sans débordement, avec ses échiquiers attendu : ' + JSON.stringify(article));
  }
  await page.click('.site-head .brand');
  await waitText('h1', 'Play chess');
  await page.click('.welcome .btn');
  await waitText('#localMoves', 'Nf3');   // la partie commencée plus haut, reprise en anglais
  if (await page.getAttribute('.privacy-footer a', 'href') !== '/en/blog') throw new Error('le pied de page mène au blog anglais');

  S('leçon : de sa page anglaise à l’Académie en anglais');
  await page.click('.privacy-footer a[href="/en/lesson"]');
  await waitText('h1', 'The Chess Academy');
  await page.click('a[href="/en/lesson/back-rank-mate"]');
  await waitText('h1', 'The back-rank mate');
  const lesson = await page.evaluate(() => ({ lang: document.documentElement.lang, wide: document.documentElement.scrollWidth,
    text: document.querySelector('.step p').textContent, twin: !!document.querySelector('.site-foot a[href="/lecon/mat-du-couloir"]') }));
  if (lesson.lang !== 'en' || lesson.wide > 390 || !lesson.text.startsWith('Both kings') || !lesson.twin) {
    throw new Error('leçon anglaise, sans débordement, liée à la française attendue : ' + JSON.stringify(lesson));
  }
  await page.click('.lesson .btn');
  await waitText('#authTitle', 'Continue the lesson.');
  if (await page.isVisible('#tabRegister')) await page.click('#tabRegister');
  await page.fill('#authEmail', 'reader@example.test');
  await page.fill('#authPseudo', 'Reader');
  await page.fill('#authPass', 'reader-1234');
  await page.click('#authSubmit');
  await waitText('#acadText', 'Both kings');
  for (const n of [2, 3, 4]) {
    await page.click('#acadNext');
    await waitText('#acadStep', 'Step ' + n + ' of 5');
  }
  await page.click('#acadHint');
  await waitText('#acadHintText', 'its own pawns are in the way');
  await page.click('#acadBoard [aria-label^="b1"]');
  await page.click('#acadBoard [aria-label^="b8"]');
  await waitText('#acadMoves', 'Rb8#');
  await page.click('#acadBack');
  await waitText('#acadGroups', 'The scholar’s mate');
  if (await page.isVisible('#acadFrench')) throw new Error('toutes les leçons livrées sont traduites');
  await visitor.close();
}

/* http avant tout scénario qui crée un compte : le premier compte inscrit devient administrateur, et http en a besoin. */
for (const run of [firstClick, http, english, resume, dailyPuzzle, duel]) {
  const before = errors.length;
  try { await run(); }
  catch (e) { record('exception', String(e.message || e)); }
  if (errors.length > before) {
    try { await page.screenshot({ path: '/out/echec.png' }); } catch {}
  }
  await page?.close().catch(() => {});
}
await browser.close();

if (errors.length) {
  for (const e of errors) console.error(`[${e.scenario} / ${e.step}] ${e.kind}: ${e.msg}`);
  process.exit(1);
}
console.log('fumée OK');
