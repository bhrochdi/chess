'use strict';

/* ===================== Navigation =====================
   Chaque vue a son adresse, dans le fragment de l'URL : #/tournoi/t1a2b3c4d5e6f. Retour et Suivant, le
   rechargement et un lien partagé ramènent à la même vue. L'adresse ne porte que des identifiants publics
   (partie, tournoi, pseudo) : ce qui s'affiche reste décidé par le serveur.
   Chaque vue déclare ses adresses avec defineRoute() ; go() y mène, en ajoutant une entrée à l'historique. */
const DEFAULT_PATH = '/accueil';
const HOME_TITLE = document.title;

let currentView = null;
let routedHash = null;      // fragment déjà affiché : Retour déclenche popstate puis hashchange, un seul compte
const routes = new Map();   // premier segment de l'adresse → fonction(segments suivants)

function defineRoute(name, show) {
  routes.set(name, show);
}

/* Affiche la vue v (élément #view-v), marque son onglet et donne son titre à la page. */
function showView(v) {
  if (v !== currentView) window.scrollTo(0, 0);
  currentView = v;
  document.querySelectorAll('nav button').forEach(b => {
    const on = b.dataset.view === v;
    b.classList.toggle('active', on);
    if (on) b.setAttribute('aria-current', 'page');
    else b.removeAttribute('aria-current');
  });
  document.querySelectorAll('.view').forEach(x => x.classList.toggle('active', x.id === 'view-' + v));
  const title = $('view-' + v).dataset.title;
  document.title = title ? title + ' — Le Cercle' : HOME_TITLE;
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
   avec replace. La vue est toujours réaffichée : un clic sur l'onglet ouvert la relit. */
function go(path, replace) {
  const hash = '#' + path;
  if (location.hash !== hash) history[replace ? 'replaceState' : 'pushState'](null, '', hash);
  route(true);
}

/* Corrige l'adresse affichée sans rien réafficher : la vue y est déjà (pseudo écrit autrement, partie
   introuvable…). */
function setRoute(path) {
  history.replaceState(null, '', '#' + path);
  routedHash = location.hash;
}

/* Démarrage, une fois la session connue : affiche la vue de l'adresse d'arrivée, puis suit l'historique
   (Retour et Suivant, liens <a href="#/…">, adresse saisie à la main). */
function startRouting() {
  history.scrollRestoration = 'manual';
  window.addEventListener('popstate', () => route());
  window.addEventListener('hashchange', () => route());
  route(true);
}

document.querySelectorAll('nav button').forEach(b => {
  b.addEventListener('click', () => go(b.dataset.path));
});
