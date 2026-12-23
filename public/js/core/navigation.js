'use strict';

/* ===================== Navigation =====================
   Chaque vue a son adresse, dans le fragment de l'URL : #/tournoi/t1a2b3c4d5e6f. Retour et Suivant, le
   rechargement et un lien partagé ramènent à la même vue. L'adresse ne porte que des identifiants publics
   (partie, tournoi, pseudo) : ce qui s'affiche reste décidé par le serveur.
   Chaque vue déclare ses adresses avec defineRoute() ; go() y mène, en ajoutant une entrée à l'historique.
   Les onglets de la barre sont des liens (<a href="#/…">) vers les quatre sections du site ; le reste est dans le menu « Plus » (menu.js). */
const DEFAULT_PATH = '/jouer';
const HOME_TITLE = document.title;

let currentView = null;
let clubTab = 'salons';     // rubrique de la vue Club (modifiée par views/club.js)
/* Vrai si la vue Club affiche la rubrique tab. Ici et non dans club.js : chargé avant les fichiers qui
   l'appellent depuis une minuterie (salon.js, messages.js), il ne peut pas être « not defined ». */
const inClub = tab => currentView === 'club' && clubTab === tab;
let routedHash = null;      // fragment déjà affiché : Retour déclenche popstate puis hashchange, un seul compte
let navIndex = 0;           // rang de l'entrée d'historique courante parmi celles du site (0 : arrivée sur le site)
const routes = new Map();   // premier segment de l'adresse → fonction(segments suivants)

function defineRoute(name, show) {
  routes.set(name, show);
}

/* Marque l'onglet de la section (jouer, probleme, academie, club), ou aucun. */
function setNavSection(section) {
  document.querySelectorAll('.mainnav a').forEach(a => {
    const on = a.dataset.nav === section;
    a.classList.toggle('active', on);
    if (on) a.setAttribute('aria-current', 'page');
    else a.removeAttribute('aria-current');
  });
  placeNavInk();
}

/* Repère de l'onglet actif : une seule pastille (ou, sur téléphone, un trait) qui glisse d'un onglet à l'autre.
   La feuille de style la place d'après --ink-x et --ink-w, mesurés ici. */
const navEl = document.querySelector('.mainnav');
const navInk = document.createElement('span');
navInk.className = 'nav-ink';
navInk.setAttribute('aria-hidden', 'true');
navEl.prepend(navInk);
navEl.classList.add('has-ink');

function placeNavInk() {
  const a = navEl.querySelector('a.active');
  navInk.classList.toggle('off', !a);
  if (!a) return;
  navEl.style.setProperty('--ink-x', a.offsetLeft + 'px');
  navEl.style.setProperty('--ink-w', a.offsetWidth + 'px');
  /* Première pose sans glissement : la pastille n'arrive pas du bord gauche au chargement. */
  if (!navInk.classList.contains('ready')) requestAnimationFrame(() => navInk.classList.add('ready'));
}
window.addEventListener('resize', placeNavInk);
if (document.fonts) document.fonts.ready.then(placeNavInk);

/* Entrée d'une vue : ses cartes et les lignes de ses listes arrivent en cascade (styles.css, .entering). La classe
   ne dure qu'un instant : les listes redessinées par les rafraîchissements ne rejouent pas l'entrée. */
let enteringTimer = null;
function markEntering(el) {
  document.querySelectorAll('.view.entering').forEach(x => x.classList.remove('entering'));
  el.classList.add('entering');
  clearTimeout(enteringTimer);
  enteringTimer = setTimeout(() => el.classList.remove('entering'), 1400);
}

/* Titre de l'onglet du navigateur : « title — Le Cercle », ou le titre du site. */
function setTitle(title) {
  document.title = title ? title + ' — Le Cercle' : HOME_TITLE;
}

/* Barre des six rubriques du Club. Trois sont dans la vue Club (salons, messages, joueurs), trois ont leur vue
   (data-club). L'onglet Club ramène à celle quittée en dernier. */
function renderClubNav(tab) {
  $('clubNav').hidden = !tab;
  if (!tab) return;
  document.querySelectorAll('#clubNav a').forEach(a => {
    const on = a.dataset.club === tab;
    a.classList.toggle('active', on);
    if (on) a.setAttribute('aria-current', 'page');
    else a.removeAttribute('aria-current');
  });
  rememberClubPath();
}

/* Affiche la vue v (élément #view-v) : sa section (data-nav) est marquée, son titre (data-title, ou title)
   donné à la page. */
function showView(v, title) {
  const el = $('view-' + v);
  if (v !== currentView) { window.scrollTo(0, 0); markEntering(el); }
  currentView = v;
  document.querySelectorAll('.view').forEach(x => x.classList.toggle('active', x === el));
  setNavSection(el.dataset.nav || null);
  renderClubNav(v === 'club' ? clubTab : el.dataset.club);
  setTitle(title === undefined ? el.dataset.title : title);
}

/* Segments de l'adresse courante, décodés ; une adresse mal formée n'en a aucun. */
function routeParts() {
  try {
    return location.hash.replace(/^#\/?/, '').split('/').filter(Boolean).map(decodeURIComponent);
  } catch (e) {
    return [];
  }
}

/* Affiche la vue de l'adresse courante. Sans force, rien n'est fait si elle est déjà affichée. */
function route(force) {
  if (!force && location.hash === routedHash) return;
  routedHash = location.hash;
  const parts = routeParts();
  const show = routes.get(parts[0]);
  if (show) show(parts.slice(1));
  else go(DEFAULT_PATH, true);
}

/* Va à l'adresse path (« /tournoi/t1a2… ») : nouvelle entrée d'historique, ou remplacement de la courante
   avec replace. La vue est toujours réaffichée : rouvrir la page affichée la relit. */
function go(path, replace) {
  const hash = '#' + path;
  if (location.hash !== hash) {
    if (replace) history.replaceState({ lcIndex: navIndex }, '', hash);
    else history.pushState({ lcIndex: ++navIndex }, '', hash);
  }
  route(true);
}

/* Corrige l'adresse affichée sans rien réafficher : la vue y est déjà (pseudo écrit autrement, sous-onglet
   par défaut…). */
function setRoute(path) {
  history.replaceState({ lcIndex: navIndex }, '', '#' + path);
  routedHash = location.hash;
}

/* Revient à la page précédente du site ; arrivé ici directement (lien partagé, favori), va à fallback. */
function goBack(fallback) {
  if (navIndex > 0) history.back();
  else go(fallback);
}

/* Démarrage, une fois la session connue : affiche la vue de l'adresse d'arrivée, puis suit l'historique
   (Retour et Suivant, liens <a href="#/…">, adresse saisie à la main). */
function startRouting() {
  history.scrollRestoration = 'manual';
  if (history.state && typeof history.state.lcIndex === 'number') navIndex = history.state.lcIndex;
  else history.replaceState({ lcIndex: 0 }, '');
  window.addEventListener('popstate', e => {
    if (e.state && typeof e.state.lcIndex === 'number') navIndex = e.state.lcIndex;
    route();
  });
  /* Lien ou adresse saisie : une entrée nouvelle, encore sans rang (popstate l'a déjà affichée). */
  window.addEventListener('hashchange', () => {
    if (!history.state) history.replaceState({ lcIndex: ++navIndex }, '');
    route();
  });
  route(true);
}

/* Un clic sur le lien de la page affichée la relit, comme l'ancien onglet : le navigateur, lui, ne ferait
   rien pour un fragment inchangé. */
document.addEventListener('click', e => {
  const a = e.target.closest && e.target.closest('a[href^="#/"]');
  if (!a || e.defaultPrevented || e.button !== 0 || e.ctrlKey || e.metaKey || e.shiftKey || e.altKey) return;
  if (a.getAttribute('href') === location.hash) { e.preventDefault(); route(true); }
});
