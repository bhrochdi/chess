# Pages publiques et référencement (`src/Infra/Pages/`)

[Architecture](README.md) › Pages publiques

L'application est une page unique (`public/index.html`) dont les vues vivent
dans le fragment de l'adresse (`#/tournoi/…`). Un moteur de recherche ne voit
que `/`, et WhatsApp ou Facebook ne lisent pas le JavaScript : un lien vers un
tournoi montrerait toujours la carte de l'accueil. Les pages publiques donnent à
ces lecteurs de vraies adresses, rendues par le serveur, **en lecture seule**.
L'application reste inchangée ; chaque page publique renvoie vers elle (« Je
m'inscris » mène à `/#/tournoi/<id>`).

## Pages

| Adresse | Contenu | Données |
|---------|---------|---------|
| `/blog` | liste des articles | `content/blog/catalogue.json` |
| `/blog/<slug>` | article complet, appel à jouer, données `BlogPosting` | `content/blog/<slug>.html` |
| `/tournoi` | liste des tournois | `TournamentService::list()` |
| `/tournoi/<id>` | fiche : format, cadence, état, joueurs, date de début, classement ; données `Event` une fois le tournoi lancé | `TournamentService::get()` |
| `/lecon` | liste des leçons publiées | `LessonLibrary::all()` |
| `/lecon/<id>` | titre, genre et résumé seulement ; données `LearningResource` | idem |
| `/aide` | questions fréquentes ; données `FAQPage` | `public/index.html` (`HelpFaq`) |
| `/sitemap.xml` | accueil, pages fixes, chaque tournoi, chaque leçon publiée | tout ce qui précède |

Une adresse inconnue répond 404 avec une page `noindex`. Un tournoi absent, un
identifiant mal formé (`/tournoi/a/b`, `/lecon/a b`) ou une leçon en brouillon
suivent la même règle.

Le contenu d'une leçon (étapes, coups, réponses) n'est jamais publié : l'Académie
reste réservée aux comptes inscrits. Les questions de l'aide ne sont écrites
qu'une fois, dans `index.html` : `HelpFaq` les lit pour la page et pour les
données structurées.

## Blog

Les articles sont des fichiers du dépôt, relus comme le reste du code : `content/blog/catalogue.json`
(slug, titre, description, date de publication) et un fragment `<slug>.html` par article (titres `h2`/`h3`,
paragraphes, listes, liens ; le `h1` est le titre du catalogue). `BlogLibrary` les lit ; une entrée sans fichier,
au slug ou à la date invalides est ignorée. Le HTML n'est jamais saisi par un visiteur : il est servi tel quel,
et `BlogTest` interdit scripts, attributs `on…` et balises hors liste, vérifie que chaque lien interne mène à
une page ou à une leçon existante, et que chaque article fait au moins 800 mots.

Pour ajouter un article : écrire `content/blog/<slug>.html`, l'ajouter au catalogue, lancer les tests. Le
sitemap le reprend seul. `content/blog/` fait partie du paquet OVH (`deploy/ovh/package.php`).

## Code

- `api/pages.php` : point d'entrée (GET et HEAD seulement, 405 sinon). La page se
  déduit de l'adresse demandée (`REQUEST_URI`). Réponse sans cookie, avec sa
  propre CSP (`script-src 'none'`) et `Cache-Control: public, max-age=300`
  (sitemap : une heure).
- `PublicSite` : adresse → `Page` (titre, description, corps, données
  structurées). `PublicData` est la lecture dont il a besoin ; `LiveData` la
  fournit avec les services du site, comme un visiteur anonyme.
- `PageLayout` : gabarit commun. Titre `… — Le Cercle`, description, `canonical`,
  `hreflang="fr"`, Open Graph et Twitter, JSON-LD (échappé avec `JSON_HEX_TAG`,
  qui interdit toute sortie du bloc). Tout texte venu des données passe par
  `PageLayout::e()`.
- `SiteUrl` : base des liens absolus, tirée de la requête ; un `Host` qui n'a pas
  la forme d'un nom d'hôte est remplacé par `le-cercle.space`.
- `Sitemap` : le plan du site. `public/sitemap.xml` n'existe plus.
- Style : `public/css/pages.css` (jetons de `tokens.css`). Sombre par défaut, comme
  l'application, sans dépendre du réglage du système ; le thème clair choisi dans
  l'application (`lecercle.theme`) est repris par `js/theme.js`, script externe
  chargé dans `<head>` (la page n'a aucun autre script que ses données JSON-LD).
  Pas de bouton de bascule sur ces pages : on le change dans l'application.

Un tournoi qui n'a pas démarré n'a pas de date : il n'est pas décrit comme
`Event` (schema.org exige `startDate`). La page existe quand même et est
indexable.

## Branchement des adresses

`api/pages.php` n'est pas dans la racine web : chaque environnement y mène les
adresses ci-dessus.

- **Docker** : `AliasMatch` dans `docker/php/apache-site.conf`.
- **WampServer** : la même ligne `AliasMatch` dans l'hôte virtuel (voir le README).
- **OVH** : `RewriteRule` dans `deploy/ovh/.htaccess` (le mutualisé n'accepte ni
  Alias ni hôte virtuel).

`robots.txt` reste un fichier statique ; il référence le sitemap.

## Contrôles

`tests/Unit/Infra/Pages/` (pages, échappement, plan du site, lecture de l'aide) et
`tests/http/smoke.d/800-pages-publiques.sh` (statuts, balises, absence de cookie).
