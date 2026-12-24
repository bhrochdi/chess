# Organisation du code

[Architecture](README.md) › Organisation du code

```
public/        racine web : index.html, css/, js/ (affichage seulement)
api/           points d'entrée PHP, servis sous /api : un fichier par ressource
src/
  Chess/       domaine pur : position, coups légaux, SAN, fin de partie, IA
  Game/        parties : création, coups, pendule, ordinateur, nulle, PGN
  Chat/        salons, messages privés, commentaires de partie
  Tournament/  appariements, classements, cycle de vie d'un tournoi
  Academy/     leçons de l'Académie et progression des membres
  Puzzle/      problème du jour : solveur de mat, jour courant, série des comptes inscrits
  User/        comptes, connexion, invités, présence, administration des comptes
  Admin/       journal et tableau de bord (lecture)
  Contact/     formulaire de contact, envoyé par e-mail
  Shared/      ports communs : horloge, session, transactions, exceptions, accès
  Infra/       implémentations : PDO, HTTP, session PHP, horloge système, liens
sql/migrations numérotées, seule source du schéma (php bin/migrate.php)
bin/           migrate.php
tests/         Unit/, Integration/ (MySQL), http/ (contrôle HTTP), front/
docker/        image PHP/Apache, configuration Apache, pile du test de fumée
```

```mermaid
flowchart TB
    UI["Navigateur — public/<br/>vues, échiquier, api()"]
    API["api/&lt;ressource&gt;.php<br/>+ contrôleurs Infra/Http/Api"]
    subgraph Modules["Modules : règles métier"]
        GAME[Game]
        CHAT[Chat]
        TOUR[Tournament]
        ACAD[Academy]
        PUZ[Puzzle]
        USER[User]
        ADMIN[Admin]
    end
    CHESS["Chess : domaine pur"]
    SHARED["Shared : ports communs"]
    INFRA["Infra : PDO, session,<br/>horloge, liens entre modules"]
    DB[("MySQL")]
    UI -->|"POST JSON { action, … }"| API
    API --> GAME & CHAT & TOUR & ACAD & USER & ADMIN
    API -->|construit| INFRA
    GAME & TOUR & ACAD --> CHESS
    Modules --> SHARED
    INFRA -.->|implémente les ports| Modules
    INFRA --> DB
```

Jouer un coup (partie locale, contre l'ordinateur ou en ligne) :

```mermaid
sequenceDiagram
    participant N as Navigateur
    participant API as GamesController
    participant GS as GameService
    participant R as GameRepository
    participant G as Game
    participant C as ChessRules
    participant IA as ComputerPlayers
    N->>API: POST api/games.php<br/>{ action: "move", id, uci, ply }
    API->>GS: move(id, uci, ply)
    GS->>R: getForUpdate(id) dans une transaction
    R-->>GS: partie verrouillée
    Note over GS: drapeau tombé ? ply attendu ?
    GS->>G: play(joueur, uci, règles, maintenant)
    Note over G: en cours ? son trait ?
    G->>C: moveFromUci(), san(), outcome()
    alt refusé : pas joueur, ply périmé, pas son trait, coup illégal
        GS-->>API: exception, transaction annulée
        API-->>N: 403, 409 ou 422 + message
    else accepté
        opt contre l'ordinateur, partie non finie
            GS->>IA: chooserFor(niveau), puis choose(position)
            GS->>G: playComputer(coup, règles, maintenant)
        end
        GS->>R: save(partie)
        opt la partie vient de finir
            Note over GS: GameEndListener : résultat de tournoi
        end
        GS-->>API: état de la partie
        API-->>N: 200 { ok: true, game }
    end
```

## Règles de dépendance

- `Chess` ne dépend de rien.
- Un module (`Game`, `Chat`, `Tournament`, `Academy`, `Puzzle`, `User`, `Admin`) ne référence que
  `Chess`, `Shared` et lui-même ; `tests/Unit/ArchitectureTest` le vérifie. Il
  n'appelle jamais directement PDO, `$_SESSION`, `time()` ou `random_int()` :
  il passe par des ports (`Clock`, `RandomSource`, `*Repository`…).
- `Infra` implémente ces ports. Quand deux modules doivent coopérer (une partie
  de tournoi qui se termine), c'est un adaptateur d'`Infra`
  (`Link/GameTournamentServices`) qui implémente le port de l'un en appelant
  l'autre : `Game` et `Tournament` ne se connaissent pas.
- `api/<ressource>.php` construit le graphe d'objets et confie la requête à un
  contrôleur (`Infra/Http/Api`), qui appelle une méthode de service par action.

Ce découpage est ce qui rend les règles testables sans base ni serveur web :
chaque service se teste avec des doublures en mémoire (`tests/Support/`), et
seuls les dépôts PDO ont besoin de MySQL.

## Navigateur (`public/`)

HTML, CSS et JavaScript sans framework ni dépendance npm, en scripts classiques
chargés dans l'ordre fixé par `index.html` : un fichier ne voit que ce que
déclarent les fichiers chargés avant lui.

- `js/core/` : langues (`i18n.js`, `language.js` ; voir [Langues](langues.md)), utilitaires (`$`, `esc`), client d'API (`api.js` ; une requête
  coupée parce que la page s'en va, au rechargement par exemple, n'affiche
  aucune erreur), échiquier
  piloté par le serveur (`server-board.js`), lecture FEN (`fen.js`), état
  affiché (`game-state.js` : pendule, état le plus récent, textes de fin),
  phrases du profil (`player.js`),
  courbes (`curve.js` : géométrie commune et courbe Elo ; `analysis.js` :
  avantage au fil d'une partie, signes et meilleur coup),
  semaine et phrases de la série (`streak.js`),
  proposition d'installer l'application (`install.js`), alerte « à ton tour » (`pwa.js`),
  navigation, tuiles de choix (`choice-tiles.js` : habillage d'un `<select>`
  masqué, qui reste la source de vérité), sons (`sound.js`), compte (`auth.js` :
  session, et tout ce qui en dépend à l'écran ; `intent.js` : l'action commencée
  avant la connexion, ce que la fenêtre en dit et ce qui reprend), présence et nombre de joueurs en
  ligne (`presence.js`),
  affichage des tournois, choix et place des leçons d'après le catalogue
  (`lessons.js`), petit échiquier de l'éditeur de leçons et de la leçon mise en
  avant (`mini-board.js`), sujets de l'administration et
  lignes de leurs tuiles (`admin-topics.js`).
- `js/i18n/` : un catalogue de traductions par langue ; tout texte affiché passe par `tx()`.
- `js/views/` : une vue par fichier, rangées en quatre sections : **Jouer**
  (`play.js` : accueil et parties en ligne à créer ou rejoindre ; `local.js` :
  contre l'ordinateur et à deux ; `online.js` : la page d'une partie),
  **Problème du jour** (`puzzle.js` : sur l'accueil et sur sa page, un seul état), **Apprendre** (`academy.js`) et **Club**
  (`club.js` : joueurs en ligne ; `salon.js`, `messages.js` ; `watch.js` : parties en
  cours et terminées ; `leaderboard.js` ; `tournaments.js`). Une seule barre, `#clubNav`,
  mène aux six rubriques du Club ; `showView()` la montre sur les vues qui portent
  `data-club`, et l'onglet Club ramène à la rubrique quittée en dernier. Une liste vide
  y laisse la place à une phrase et une action (`.empty`),
  plus l'aide (`help.js`), le profil, le sien ou celui d'un autre joueur
  (`profile.js`) et l'administration, ouverte depuis ce menu (`admin.js`,
  `admin-rooms.js`, `admin-tournaments.js`, `admin-lessons.js` pour l'éditeur
  de leçons). L'aide est du contenu statique
  d'`index.html` ; `help.js` n'y ajoute que la recherche dans les questions
  fréquentes. Ses chiffres (limites de débit, cadences, longueur des
  messages…) recopient des règles du serveur : une règle qui change met aussi
  l'aide à jour.
- `js/main.js` : démarrage.

Chaque vue a son adresse dans le fragment de l'URL : `#/jouer` (l'accueil),
`#/jouer/ordinateur` (suivi de `debutant`, la partie démarre), `#/jouer/a-deux`, `#/jouer/en-ligne` (suivi d'un pseudo
quand on défie ce joueur), `#/partie/<id>`, `#/profil`, `#/joueur/<id>`, `#/classement`,
`#/regarder`, `#/tournois`, `#/tournoi/<id>`, `#/club/salons`,
`#/club/messages/<pseudo>`, `#/club/joueurs`, `#/academie`,
`#/academie/<catégorie>` (`cours`, `partie`, `piege`), `#/lecon/<id>` (suivi de `compte`,
la fenêtre de compte s'ouvre pour un visiteur),
`#/mot-de-passe/<jeton>` (lien reçu par e-mail), `#/aide/<section>`, `#/admin`, `#/admin/<sujet>` (`comptes`, `parties`, `salons`, `tournois`,
`lecons`, `journal`), `#/admin/lecon/nouvelle`, `#/admin/lecon/<id>`.
Une vue déclare les siennes avec `defineRoute()` (`navigation.js`) ; `go()` y
mène en ajoutant une entrée à l'historique, si bien que Retour, Suivant, le
rechargement et un lien partagé ramènent à la même vue. Au démarrage, la vue de
l'adresse n'est affichée qu'une fois la session connue. Une partie n'a pas
d'onglet : elle est rangée sous Jouer quand on y joue, sous Club sinon, et
« ← Retour » revient à la page d'où l'on vient (`goBack()`). Sous 1000 px, les
quatre onglets passent dans une barre fixée en bas de l'écran : le même élément
`nav`, autrement mis en page par la feuille de style, sans doublon pour les
lecteurs d'écran. Le menu « Plus » (`#topMore`) porte
l'aide et trois interrupteurs (`role="switch"`), alerte, sons et thème nuit. `core/menu.js` ouvre et ferme ce menu et celui du compte. Un
visiteur ne voit ni l'alerte ni le nombre de joueurs en ligne. Les pages publiques
ont les quatre mêmes entrées (`PageLayout.php`). L'adresse ne porte que
des identifiants publics, et le serveur décide toujours de ce qui s'affiche :
une partie inconnue ou interdite répond 404, que la vue annonce
(« Partie introuvable »).

Le « temps réel » est un polling : défis à relever, parties en cours, parties à
reprendre et joueurs en ligne 5 s, chacun sur sa page ; partie en ligne 2,5 s,
salon 3 s, messages privés 8 s (3 s pour la conversation ouverte), tournois
6 s, présence et nombre de joueurs en ligne 25 s. L'Académie n'interroge le serveur qu'aux actions du membre. Entre deux réponses, la pendule affichée décompte à partir
des valeurs du serveur ; à zéro, le navigateur relit la partie et le serveur
constate la chute du drapeau. Une réponse en retard ne fait jamais reculer
l'échiquier (`newer()`).

Les relectures les plus fréquentes (partie en ligne, commentaires, salon,
conversation ouverte) envoient ce que le navigateur affiche déjà (`known`) ;
tant que rien n'a changé, le serveur répond `unchanged` sans relire les
données ([contrats communs](infrastructure.md#contrats-communs-des-api)). Les
cadences ne changent pas : c'est le coût de chaque relecture qui baisse.

Les sons sont synthétisés par Web Audio (`sound.js`) : aucun fichier à servir,
rien à ouvrir dans la CSP. Ce qui sonne se déduit de l'état reçu, en comparant
l'état affiché avant et après une réponse (`gameSoundCues()` dans
`game-state.js`) : coups nouveaux lus dans leur SAN (prise, échec, roque,
promotion), arrivée de l'adversaire, nulle proposée, fin de partie vue par le
visiteur. S'y ajoutent la pendule du joueur sous 10 s et un message privé
reçu. Le navigateur ne décide d'aucune règle : il ne fait que lire `moves`,
`status`, `drawOffer`, `result` et `yourColor`. Le contexte audio n'est créé
qu'au premier geste sur la page, comme l'exigent les navigateurs ; le choix
« sons coupés » reste dans le `localStorage` de ce navigateur.

Les animations sont regroupées dans la section « Mouvement » de
`css/styles.css`, sous `prefers-reduced-motion: no-preference` : qui demande
moins d'animation garde un site immobile. Le polling redessine listes, fils,
échiquier et pendules ; une animation posée sur eux rejouerait à chaque relève.
Elles dépendent donc d'un événement que le JS marque : arrivée sur une vue
(`.entering`, retirée après 1,4 s, `navigation.js`), coup joué (`.fresh` sur
l'échiquier, `.capture-burst`, `.ply-new`, `server-board.js`), message arrivé
(`.msg-new`, `chat-log.js`). Un redessin pendant l'animation la reprend où elle
en était (`animation-delay` négatif) ; la pendule sous 10 s (`.clock.low`) cale
de même son battement sur l'heure. La pastille de l'onglet actif (`.nav-ink`)
est placée d'après la position de l'onglet, mesurée par `navigation.js`.

Les pages à échiquier (partie locale, partie en ligne, problème, leçon)
tiennent dans la fenêtre sans défiler, de 900×700 à 1920×1080.
`--vh` est la hauteur utile de la fenêtre (moins la barre d'onglets du bas sous
1000 px de large). Sur grand écran (plus de 820 px), la case de l'échiquier
(`--cell`) se règle sur `--vh` moins ce qui l'entoure (`--board-chrome`, propre à
chaque page) et sur la largeur laissée par le panneau (`--board-side`), entre
36 et 80 px ; le panneau latéral défile en lui-même s'il dépasse. L'accueil
défile : sa promesse et « Jouer maintenant » tiennent dans le premier écran.
Sur téléphone, une partie montre l'échiquier entier, puis son statut et ses
commandes ; une leçon, son titre, l'échiquier, puis le texte et ses boutons ; la
page défile.

Les couleurs des deux thèmes sont dans `css/tokens.css`, une seule liste de
variables `--lc-*` : fonds ivoire, encre et cobalt le jour ; fonds presque noirs
et cobalt éclairci la nuit. Le thème ne change que des valeurs, jamais des noms.
Une règle nouvelle prend une variable de cette liste, pas une couleur en dur ; un
texte posé sur le cobalt prend `--lc-on-primary`. Aucune feuille n'est propre à un
thème : une disposition vaut pour le jour et pour la nuit.
`tests/front/unit/tokens.test.js` contrôle que les deux thèmes ont les mêmes noms,
que les contrastes atteignent WCAG AA, qu'aucune variable lue ne manque, qu'aucun nom
des anciennes palettes ne revient et qu'aucune couleur en dur n'entre dans `club.css`
ni `pages.css` (dessin des pièces mis à part).

Les commandes ont une seule forme, définie en tête de `css/styles.css` : rayon
`--lc-r-xs`, hauteur `--lc-h-bouton` (48 px), ou `--lc-zone-tactile` (44 px) dans une
liste, un tableau ou une barre d'outils. `button.primary` est l'action principale,
sur fond cobalt ; un bouton sans classe est secondaire, à contour cobalt ;
`button.danger` détruit ou abandonne ; `button.link-btn` est un lien dans une phrase.
Un champ a un contour `--lc-champ` (3:1) et un texte de 16 px, sans quoi Safari
agrandit la page à la saisie. Un choix (`.tile`, onglets de connexion) coché prend
le fond `--lc-select` et un contour cobalt de 2 px.
La règle `:focus-visible` pose le même anneau partout : ne pas en écrire une autre
par composant, et ne pas retirer le contour. Seule la case de l'échiquier a le sien,
un double cadre intérieur, distinct de la case choisie.

L'accueil (`css/club.css`, `js/views/play.js`) commence par une promesse et un seul
bouton principal, « Jouer maintenant » ; la connexion reste dans la barre du haut
(`#btnAuth`). Si le joueur a une partie en cours, « Reprendre la partie » et la
position prennent cette place : une partie en ligne commencée passe avant les
autres, listées dessous. Sa relecture envoie `known`, comme sur la page de la
partie. Viennent ensuite « Choisis ta partie » (une ligne par façon de jouer) et la
bande « Apprendre », qui mène aux pages publiques. Le cavalier
(`img/accueil-cavalier.webp`) est découpé le long de sa diagonale par `clip-path` :
le fond du thème passe derrière, de jour comme de nuit.

Le choix des cookies est une carte compacte posée au bas de l'écran sur l'accueil,
sous « Jouer maintenant ». Sur les autres pages, et sur un écran de moins de 640 px
de haut, elle prend place dans la page : elle ne couvre jamais l'échiquier. Sans
choix, la mesure d'audience reste désactivée.

L'interrupteur « Thème nuit » du menu « Plus » (`btnTheme`) passe du thème clair, par
défaut, au thème nuit. `js/theme.js`, chargé dans `<head>`, lit le choix gardé
dans le `localStorage` de ce navigateur (`lecercle.theme`) et pose `data-theme`
sur `<html>` avant le premier affichage, sans éclair de l'autre thème ; la couleur
de la barre du navigateur (`meta theme-color`) suit. Valeur absente ou inconnue,
ou `localStorage` refusé (navigation privée) : clair. Le test unitaire
`tests/front/unit/theme.test.js` couvre ces cas et la bascule ; le scénario
navigateur (`tests/front/smoke.mjs`) bascule l'interrupteur, vérifie le fond de la page
et recharge.
Les pages publiques (`pages-publiques.md`) chargent le même script et suivent
ce choix.

Les seules fonctions de calcul du navigateur (`fen.js`, `game-state.js`) sont
testées par `node tests/front/unit/run.mjs`.

---

← [Cas d'utilisation](cas-d-utilisation.md) · [Sommaire](README.md) · [Domaine échecs](echecs.md) →
