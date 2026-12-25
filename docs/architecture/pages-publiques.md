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
| `/blog/<slug>` | article complet avec ses échiquiers, appel à jouer, leçon liée ; données `BlogPosting` | `content/blog/<slug>.html` |
| `/probleme` | problème du jour (position, sans la solution), problème de la veille résolu, méthode pour chercher un mat en 2, article des dix mats, leçons sur les mats | `PuzzleService::published()`, `BlogLibrary` |
| `/tournoi` | liste des tournois, puis les règles : formats, points, inscription | `TournamentService::list()` |
| `/tournoi/<id>` | fiche : format, cadence, état, joueurs, date de début, classement ; données `Event` une fois le tournoi lancé | `TournamentService::get()` |
| `/partie/<id>` | une partie en ligne (défi, en cours, terminée) : joueurs, cadence, résultat, coups ; bouton vers l'application, partage ; **`noindex`** | `GameService::get()` (parties en ligne seulement) |
| `/og/<genre>/<id>.jpg` | image de partage 1200 × 630 d'une partie, d'un tournoi ou d'un article | `ShareCard` |
| `/lecon` | leçons publiées, sous un titre par genre | `LessonLibrary::all()` |
| `/lecon/<id>` | la leçon entière : ses étapes, leurs coups, leurs échiquiers et les réponses repliées ; leçons voisines, articles qui la citent ; données `LearningResource` | `LessonLibrary`, `LessonFrames::of()`, `BlogLibrary` |
| `/aide` | questions fréquentes ; données `FAQPage` | `public/index.html` (`HelpFaq`) |
| `/confidentialite`, `/conditions` | politique de confidentialité, conditions d'utilisation (avec contact et hébergeur) | `content/legal/<langue>/<page>.html` |
| `/en`, `/en/…` | les mêmes pages en anglais, avec un accueil (voir « En anglais ») | les mêmes |
| `/sitemap.xml` | accueil, pages fixes, chaque tournoi, chaque article, chaque leçon publiée, dans les deux langues | tout ce qui précède |

Une adresse inconnue, quelle qu'elle soit, répond 404 avec la page « Page introuvable » du site, `noindex`. Un tournoi absent, un
identifiant mal formé (`/tournoi/a/b`, `/lecon/a b`) ou une leçon en brouillon
suivent la même règle. Une adresse hors des sections du tableau est refusée avant l'ouverture de la base : c'est là que
mènent les robots qui cherchent des failles. Seules `/api/` et `/.well-known/` gardent le 404 d'Apache.

**Une seule adresse par page** : `/index.html` et la barre finale (`/blog/`) renvoient en 301 à `/` et à `/blog`.

## Dates et données structurées

Google cesse de croire un site dont les dates sont fausses : une date n'est donnée que si elle est connue, sinon elle est omise.

| Page | `<lastmod>` du plan du site |
|------|-----------------------------|
| article | `modified` du catalogue, sinon `published` ; la même date que `dateModified` et que « Mis à jour le » |
| leçon | la plus récente de `academy_lessons.updated_at` et de `PublicSite::LESSONS_UPDATED` (une date par langue), **à changer quand la page ou la traduction des leçons change** |
| tournoi | sa date de début |
| confidentialité, conditions | `PublicSite::LEGAL_UPDATED` |
| problème du jour | le jour courant (UTC) |
| accueil, listes, aide | aucune : rien ne la garde |

Articles, leçons et tournois portent aussi un fil d'Ariane (`BreadcrumbList`), dans un second bloc JSON-LD.

**La solution du problème du jour n'est jamais dans la page**, ni dans son code source : `PuzzleService::published()` ne la
calcule pas et n'accepte aucun jour en paramètre ; `PuzzlePageTest` et le contrôle HTTP la cherchent dans le HTML. Celle de
la veille coûte une demi-seconde au serveur : `FileSolutionMemo` la garde dans un fichier du dossier temporaire, récrit
quand le problème change. La page change à minuit UTC : son cache, et celui du plan du site qui la date, s'arrêtent là.

**Une leçon se lit en entier, sans compte.** Une étape sans coup garde l'échiquier de la précédente : son texte se range à
côté du même dessin. La réponse d'une question est dans un `<details>` fermé, avec la réplique et les autres coups
acceptés ; l'étape suivante la commente, comme dans l'Académie. Sans étape suivante, la position finale est avec la réponse. Les indices ne sont pas publiés, et jouer les coups demande un
compte : **Jouer cette leçon** mène à `/#/lecon/<id>/compte`, la fenêtre de compte pour un visiteur, la leçon pour un membre.
En bas de page, la leçon précédente et la suivante dans l'ordre de `/lecon`, puis les articles qui mènent à celle-ci, par un
lien de leur texte ou par `lesson` dans leur catalogue : rien à tenir à jour. Les questions de l'aide ne sont écrites
qu'une fois, dans `index.html` : `HelpFaq` les lit pour la page et pour les
données structurées.

## Confidentialité et conditions d'utilisation

Deux textes écrits par l'équipe, liés au pied de chaque page publique et de l'application. Ils décrivent **ce que le code
fait** : une donnée enregistrée, un cookie, une durée ou un service extérieur qui change se corrige aussi ici, dans la même
pull request.

- Un fichier par langue, `content/legal/fr/` et `content/legal/en/`, avec les mêmes parties dans le même ordre
  (`LegalPagesTest` compare les deux).
- La date affichée, aussi donnée au plan du site, est `PublicSite::LEGAL_UPDATED` : à changer avec le texte.
- Un changement important est annoncé sur le site avant de s'appliquer : la page le promet.

## En anglais

| Français | Anglais |
|----------|---------|
| `/` (l'application) | `/en` (accueil rendu par le serveur) |
| `/blog`, `/blog/<slug>` | `/en/blog`, `/en/blog/<slug anglais>` |
| `/probleme` | `/en/puzzle` |
| `/tournoi`, `/tournoi/<id>` | `/en/tournament`, `/en/tournament/<id>` |
| `/partie/<id>` | `/en/game/<id>` |
| `/aide` | `/en/help` |
| `/confidentialite`, `/conditions` | `/en/privacy`, `/en/terms` |
| `/og/<genre>/<id>.jpg` | `/og/en/<genre>/<id>.jpg` |
| `/lecon`, `/lecon/<id>` | `/en/lesson`, `/en/lesson/<slug anglais>` |

- **Une adresse par langue.** Un moteur de recherche n'indexe une traduction que si elle a la sienne : ni le choix
  gardé par le navigateur ni `?lang=en` ne comptent pour lui. Une adresse qui mélange les langues (`/en/tournoi`)
  n'existe pas.
- **Même code pour les deux langues.** `Language` donne l'adresse d'une page et ses textes ; `PublicSite` reçoit la
  langue à la construction. Le texte français sert de clé, comme dans l'application ([Langues](langues.md)).
- **Pages jumelles.** Chacune annonce l'autre par `hreflang` et porte un lien vers elle, dans le menu « Plus » et en pied
  de page. `x-default` est la page anglaise : c'est elle que reçoit le lecteur d'une troisième langue. Une leçon
  pas encore traduite n'annonce rien et son lien mène à `/en`.
- **Leçons** : `slug` et textes viennent de `src/Infra/Academy/words/en.php` ([Langues](langues.md#leçons-de-lacadémie)). Une
  leçon sans traduction n'a pas de page anglaise ; si l'administration en modifie un texte, la page reste, avec ce texte en
  français. **Play this lesson** ouvre l'application par l'identifiant, le même dans les deux langues.
- **Vers l'application**, une page anglaise passe par `/?lang=en#/…`, qui garde ce choix. Le lien « Français » de `/en`
  est `/?lang=fr` pour la même raison.
- **Depuis l'application** en anglais, le partage donne l'adresse anglaise (`sharePageUrl`, d'après `LANGS`), et le pied de
  page mène aux pages anglaises (`data-en-href`).
- **Image de partage** : l'image fixe du site porte un texte français. Les pages anglaises sans image propre ont donc
  `/og/en/site/accueil.jpg`, écrite par `ShareCard`.
- **Questions de l'aide** : aucune copie. `HelpFaq` relit `index.html` et traduit chaque phrase avec le catalogue de
  l'application (`public/js/i18n/en.js`).

## Partage

Chaque page de partie, de tournoi et d'article porte une rangée de boutons : WhatsApp, Facebook, X (de simples
liens, sans script tiers) et « Copier le lien » (`js/page-share.js`). Dans l'application, `js/core/share.js` pose
la même rangée sur une partie commencée ou finie et sur un tournoi. Tant que le défi attend un adversaire, son auteur a
deux choix seulement, WhatsApp ou copier le lien (`renderWaiting`, dans `online.js`). Le lien partagé est toujours la page publique (`/partie/<id>`, `/tournoi/<id>`), pas
le fragment « #/ » : c'est elle qui porte l'aperçu, et son bouton ouvre l'application à la même ressource, où un
invité relève le défi en un clic.

Une partie n'est jamais indexée (`noindex`) et reste hors du plan du site ; son aperçu de partage fonctionne
quand même. Les parties contre l'ordinateur et à deux sur un écran sont privées : 404.

**Image du site** (`public/img/le-cercle-partage.jpg`, 1200 × 630) : la promesse de l'accueil en encre sur ivoire, et le
cavalier devant son triangle cobalt. C'est l'aperçu de l'accueil et des pages sans image propre.

**Image dynamique.** `ShareCard` écrit à la place de cette promesse le genre, le titre et le sous-titre de la page, en
Bricolage Grotesque (`content/share/`, licence OFL : une graisse par fichier, GD ne sait pas en choisir une dans une
police variable). La colonne de texte est d'une seule couleur, que `ShareCard` prend sur le bord pour effacer l'ancien.
Le sous-titre a deux lignes au plus. Le titre tient sur trois lignes : il est écrit en taille 50, puis 44, puis 38, à la plus grande taille
où il tient en entier ; ce n'est qu'au-delà, en taille 38, que la troisième ligne finit par une ellipse.
Les textes viennent du serveur ; la requête n'apporte que l'identifiant, jamais un texte libre. Le JPEG pèse
entre 60 et 85 Ko (WhatsApp ignore les aperçus trop lourds) et se met en cache une dizaine de minutes. Il demande
l'extension GD avec FreeType : sans elle, `ShareCard::available()` est faux, les pages gardent l'image fixe et
`/og/…` répond 404.

## Application installable

`public/manifest.webmanifest` (nom, couleurs, icônes `img/pwa-192.png` et `img/pwa-512.png`, affichage
`standalone`) et `public/sw.js` rendent le site installable (« Ajouter à l'écran d'accueil »). Le service
worker **ne met rien en cache** : l'état d'une partie vient toujours du serveur, une page périmée serait fausse.
Il sert aux notifications et à leur clic, qui ramène l'onglet du Cercle sur la partie.

**Proposition d'installer** (`js/core/install.js`) : jamais à l'arrivée. Un lien paraît sous une partie finie contre
l'ordinateur ou à deux, et sous le problème du jour résolu, si l'installation est possible et que l'application n'est pas
déjà ouverte. `beforeinstallprompt` est gardé jusqu'au clic (Chrome, Edge), ce qui retire aussi le bandeau du navigateur ;
sur iPhone et iPad, qui n'ont pas cet événement, la fenêtre montre les deux gestes du menu Partager. « Plus tard », ou un
refus dans la fenêtre du navigateur, retire la proposition pour 30 jours (`localStorage`,
`lecercle.installer-plus-tard`) ; fermer la fenêtre ne la retire pas.

**Alerte « à ton tour »** (`js/core/pwa.js`) : l'interrupteur « Alerte » du menu « Plus », absent pour un visiteur et répété sur un défi en attente, demande la permission du navigateur, puis garde
le choix dans `localStorage` (`lecercle.alerte-tour`). Avec l'alerte active, la partie en ligne ouverte continue
d'être relue toutes les 2,5 s même onglet masqué ; dès que l'adversaire a joué, ou rejoint le défi, et qu'un coup est possible
(`shouldNotifyTurn`, dans `game-state.js`), une notification s'affiche. Pas de Web Push : aucune clé ni abonnement
côté serveur, donc aucune alerte une fois l'onglet fermé, ni pour une partie qui n'est pas affichée. Les
navigateurs ralentissent les onglets masqués : le délai peut atteindre une minute. La CSP n'a pas à changer
(`worker-src` et `manifest-src` retombent sur `'self'`).

## Icône du site

Google n'affiche une icône dans ses résultats que si elle est carrée, d'un côté multiple de 48 px, et
accessible aux robots. Le logo est donc déclaré en `favicon.ico` (48 px, PNG dans un conteneur ICO, servi à la
racine pour les robots qui l'y cherchent), en SVG, et en PNG de 32, 96 et 192 px (`public/img/favicon-*.png`),
dans `public/index.html` et dans `PageLayout`. Les PNG sont rendus depuis `logo-marque.svg`, fond transparent ;
`apple-touch-icon.png` et les icônes `pwa-*.png` en ont un, l'ivoire de la page. Un changement du logo les refait tous,
ainsi que `favicon.ico` et l'image de partage.
Google rafraîchit l'icône d'un site à son rythme (plusieurs jours à quelques semaines) : une ancienne icône
peut rester affichée après la correction.

## Invitation à créer un compte

À la fin d'une partie (contre l'ordinateur, locale ou en ligne), la fenêtre de résultat propose à un **invité**
(et à lui seul) de créer un compte gratuit : « Créer mon compte » ouvre l'inscription. Le jeu reste sans
inscription ; l'invitation se ferme avec le bouton « Fermer » comme le reste de la fenêtre (contre
l'ordinateur ou à deux, la fenêtre propose aussi « Nouvelle partie »). L'inscription crée
un nouveau compte : les parties de l'invité ne lui sont pas transférées (voir l'aide).

## Maillage depuis l'application

L'accueil (`public/index.html`) est une application rendue en JavaScript : un robot n'y trouve aucun lien
sans exécuter le script. Son pied de page porte donc des liens HTML simples vers `/blog`, `/probleme`, `/lecon`, `/tournoi`
et `/aide`, pour que les pages publiques soient découvertes sans passer par le seul sitemap.
Sans réponse de l'API, que `robots.txt` interdit aux robots, le bloc du problème du jour y montre un lien vers `/probleme`
à la place d'un échiquier vide (`puzzleOffline()`, dans `puzzle.js`).

## Blog

Les articles sont des fichiers du dépôt, relus comme le reste du code : `content/blog/catalogue.json`
(slug, titre, description, date de publication, date de modification `modified` si le texte a changé depuis, leçon liée)
et un fragment `<slug>.html` par article (titres `h2`/`h3`, paragraphes, listes, liens, échiquiers ; le `h1` est le titre du catalogue). Ils tutoient le lecteur. `BlogLibrary` les lit ; une entrée sans fichier,
au slug ou à la date invalides est ignorée. Le HTML n'est jamais saisi par un visiteur : il est servi tel quel,
et `BlogTest` interdit scripts, attributs `on…` et balises hors liste, vérifie que chaque lien interne mène à
une page ou à une leçon existante, que chaque article fait au moins 800 mots, et qu'un autre article y mène.

**Aucun coup n'est écrit de mémoire.** `ArticleMovesTest` lit les coups de chaque article, dans les deux langues, et les
rejoue par le moteur : une suite numérotée doit se jouer depuis le départ ou depuis un échiquier de la même section, avec
son échec et son mat ; un échiquier légendé par des coups doit être leur position. Les mats et les gains annoncés sont
comptés, les dix mats en 2 ont une solution unique et ne sont pas au catalogue des problèmes du jour, et une traduction
cite les mêmes coups que l'original. Un article qui suit une seule partie d'un titre à l'autre s'ajoute à `ONE_STORY`,
une suite qu'il résume sans numéros à `LINES`, un mat ou un gain à `RESULTS`.

Un échiquier s'écrit avec sa position, et le serveur le dessine en SVG (`BoardDiagram`), sans script ni image :

```html
<figure data-fen="…" data-last="h5f7" data-side="black"><figcaption>Mat du berger.</figcaption></figure>
```

`data-last` marque les deux cases du dernier coup, `data-side="black"` retourne l'échiquier ; les deux sont
facultatifs. Un roi en échec est marqué d'office, et un lecteur d'écran entend la liste des pièces. `BlogTest` dessine
chaque échiquier : une position mal écrite fait échouer les tests. Le serveur pose les espaces insécables devant
« : », « ; », « ? », « ! » et dans les guillemets.

Après l'article, **Jouer au niveau Débutant** (`/#/jouer/ordinateur/debutant`) lance la partie sans autre clic. Le champ
`lesson` du catalogue nomme la leçon qui reprend le sujet : elle est proposée à côté de l'article, dans sa langue, et omise
si elle n'est plus publiée.

**En anglais**, l'article a sa traduction dans `content/blog/en/<slug anglais>.html` et une clé `en` dans son entrée du
catalogue (slug, titre, description, date) : mêmes échiquiers, mêmes leçons citées, notation anglaise, liens vers des pages anglaises. Sans
cette clé, un article n'existe qu'en français ; `BlogTest` demande la traduction de chacun.

Pour ajouter un article : écrire `content/blog/<slug>.html` et sa traduction, les ajouter au catalogue, lancer les tests.
Le sitemap le reprend seul. `content/blog/` et `content/share/` font partie du paquet OVH (`deploy/ovh/package.php`).

## Mesure d'audience Plausible (désactivée)

`public/js/analytics.js` est chargé par `index.html` et par chaque page publique
(`PageLayout`). Tant que `PLAUSIBLE_DOMAIN` est vide, il ne fait rien : aucune
requête, aucun cookie. L'activer suppose aussi d'élargir la CSP (`script-src` et
`connect-src` vers `plausible.io`) ; la marche à suivre est dans
`docs/plan-actions-seo.md`, avec les démarches Search Console et de partage.

## Code

- `api/pages.php` : point d'entrée (GET et HEAD seulement, 405 sinon). La page se
  déduit de l'adresse demandée (`REQUEST_URI`). Réponse sans cookie, avec sa
  propre CSP (`script-src 'none'`) et `Cache-Control: public, max-age=300`
  (sitemap : une heure).
- `PublicSite` : adresse → `Page` (titre, description, corps, données
  structurées). `PublicData` est la lecture dont il a besoin ; `LiveData` la
  fournit avec les services du site, comme un visiteur anonyme.
- `Language` : adresses, textes, nombres, dates et notation des coups (`san()`) d'une langue ; les textes anglais sont dans `words/en.php`.
- `PageLayout` : gabarit commun. Titre `… — Le Cercle`, description, `canonical`,
  `hreflang`, Open Graph et Twitter, JSON-LD (échappé avec `JSON_HEX_TAG`,
  qui interdit toute sortie du bloc). Tout texte venu des données passe par
  `PageLayout::e()`.
- `BoardDiagram` : échiquier en SVG d'une page publique. Ses pièces sont celles de
  `public/js/core/util.js` (`BoardDiagramTest` vérifie qu'elles sont identiques) ; ses couleurs,
  celles du thème.
- `SiteUrl` : base des liens absolus, tirée de la requête ; un `Host` qui n'a pas
  la forme d'un nom d'hôte est remplacé par `le-cercle.space`.
- `Sitemap` : le plan du site. `public/sitemap.xml` n'existe plus.
- Style : `public/css/pages.css` (variables de `tokens.css`). Le thème ivoire et cobalt est celui de la première visite.
  Le script externe `js/theme.js`, chargé dans `<head>`, reprend le choix clair ou sombre
  enregistré dans l’application (`lecercle.theme`).

Un tournoi qui n'a pas démarré n'a pas de date : il n'est pas décrit comme
`Event` (schema.org exige `startDate`). La page existe quand même et est
indexable.

## Branchement des adresses

`api/pages.php` n'est pas dans la racine web : chaque environnement y mène les
adresses ci-dessus.

- **Docker** : `AliasMatch` dans `docker/php/apache-site.conf` ; `FallbackResource` y mène toute adresse sans fichier.
- **WampServer** : les mêmes lignes dans l'hôte virtuel (voir le README).
- **OVH** : `RewriteRule` dans `deploy/ovh/.htaccess` (le mutualisé n'accepte ni
  Alias ni hôte virtuel).
- **o2switch** : les mêmes règles, reprises de ce fichier par
  `deploy/ovh/package.php --cible=o2switch`.

Sur les mutualisés, `www.le-cercle.space` renvoie (301) à la même adresse sur `le-cercle.space`, sauf `/api/` et
`/.well-known/`. `tests/deploy/htaccess.sh` vérifie ces règles avec un vrai Apache.

`robots.txt` reste un fichier statique ; il référence le sitemap.

## Contrôles

`tests/Unit/Infra/Pages/` (pages, échappement, plan du site, lecture de l'aide ; `EnglishPagesTest` refuse tout mot
français sur une page anglaise, `LanguageTest` toute traduction absente ou sans usage) et
`tests/http/smoke.d/800-pages-publiques.sh` (statuts, balises, absence de cookie).
