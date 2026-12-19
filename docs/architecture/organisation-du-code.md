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
- Un module (`Game`, `Chat`, `Tournament`, `Academy`, `User`, `Admin`) ne référence que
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

- `js/core/` : utilitaires (`$`, `esc`), client d'API (`api.js` ; une requête
  coupée parce que la page s'en va, au rechargement par exemple, n'affiche
  aucune erreur), échiquier
  piloté par le serveur (`server-board.js`), lecture FEN (`fen.js`), état
  affiché (`game-state.js` : pendule, état le plus récent, textes de fin),
  navigation, tuiles de choix (`choice-tiles.js` : habillage d'un `<select>`
  masqué, qui reste la source de vérité), sons (`sound.js`), compte (`auth.js` :
  session, et tout ce qui en dépend à l'écran), présence et nombre de joueurs en
  ligne (`presence.js`),
  affichage des tournois, anneau de cartes des leçons (`lesson-ring.js` :
  placement et rotation, sans règle de leçon), petit échiquier en lecture seule
  de l'éditeur de leçons (`mini-board.js`), sujets de l'administration et
  lignes de leurs tuiles (`admin-topics.js`).
- `js/views/` : une vue par fichier, rangées en six sections : **Jouer**
  (`play.js` : accueil et parties en ligne à créer ou rejoindre ; `local.js` :
  contre l'ordinateur et à deux ; `online.js` : la page d'une partie),
  **Regarder** (`watch.js`), **Tournois** (`tournaments.js`), **Club**
  (`club.js` : sous-onglets et joueurs en ligne ; `salon.js`, `messages.js`),
  **Académie** (`academy.js`) et **Aide** (`help.js`), plus le menu du compte et la page « Mon profil »
  (`profile.js`) et l'administration, ouverte depuis ce menu (`admin.js`,
  `admin-rooms.js`, `admin-tournaments.js`, `admin-lessons.js` pour l'éditeur
  de leçons). L'aide est du contenu statique
  d'`index.html` ; `help.js` n'y ajoute que la recherche dans les questions
  fréquentes. Ses chiffres (limites de débit, cadences, longueur des
  messages…) recopient des règles du serveur : une règle qui change met aussi
  l'aide à jour.
- `js/main.js` : démarrage.

Chaque vue a son adresse dans le fragment de l'URL : `#/jouer` (l'accueil),
`#/jouer/ordinateur`, `#/jouer/a-deux`, `#/jouer/en-ligne`, `#/partie/<id>`,
`#/regarder`, `#/tournois`, `#/tournoi/<id>`, `#/club/salons`,
`#/club/messages/<pseudo>`, `#/club/joueurs`, `#/academie`,
`#/academie/<catégorie>` (`cours`, `partie`, `piege`), `#/lecon/<id>`,
`#/aide/<section>`, `#/admin`, `#/admin/<sujet>` (`comptes`, `parties`, `salons`, `tournois`,
`lecons`, `journal`), `#/admin/lecon/nouvelle`, `#/admin/lecon/<id>`.
Une vue déclare les siennes avec `defineRoute()` (`navigation.js`) ; `go()` y
mène en ajoutant une entrée à l'historique, si bien que Retour, Suivant, le
rechargement et un lien partagé ramènent à la même vue. Au démarrage, la vue de
l'adresse n'est affichée qu'une fois la session connue. Une partie n'a pas
d'onglet : elle est rangée sous Jouer quand on y joue, sous Regarder sinon, et
« ← Retour » revient à la page d'où l'on vient (`goBack()`). Sous 1000 px, les
six onglets passent dans une barre fixée en bas de l'écran : le même élément
`nav`, autrement mis en page par la feuille de style, sans doublon pour les
lecteurs d'écran. L'adresse ne porte que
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

Les pages à échiquier (partie locale, partie en ligne, leçon), l'accueil et
l'Académie tiennent dans la fenêtre sans défiler, de 900×700 à 1920×1080.
`--vh` est la hauteur utile de la fenêtre (moins la barre d'onglets du bas sous
1000 px de large). Sur grand écran (plus de 820 px), la case de l'échiquier
(`--cell`) se règle sur `--vh` moins ce qui l'entoure (`--board-chrome`, propre à
chaque page) et sur la largeur laissée par le panneau (`--board-side`), entre
36 et 80 px ; le panneau latéral défile en lui-même s'il dépasse ; l'invitation
de l'accueil rétrécit, perd son résumé sous 800 px de haut, son surtitre et les
icônes des tuiles sous 720 px. La carte de leçon et l'anneau suivent leurs
propres règles (voir `academie.md`). Sur téléphone, l'Académie et la leçon
tiennent dans l'écran ; une partie empile l'échiquier et ses réglages, et la
page défile.

Le thème « salon de nuit » tient dans `css/nocturne.css`, chargé après
`styles.css` : il redéfinit les jetons de couleur (`--lc-*`) et habille
l'accueil, les tuiles, l'échiquier, les pendules et la liste des tournois,
sans toucher au mouvement de `styles.css`. Il n'y ajoute que des décors (la
poussière dorée de l'accueil, la figure des tuiles, l'éclat doré du coup joué).
`js/nocturne.js`, chargé en dernier, pose la poussière et fait suivre la souris
à un halo sur l'accueil et les tuiles ; il ne touche à aucun gestionnaire de
clic ni à aucun état du jeu.

Le bandeau de l'accueil porte aussi un échiquier de découverte, « Le saut du
cavalier » (`#heroDemo`, style dans `css/club.css`) : `js/nocturne.js` y pose
un cavalier sur d4, les cases d'arrivée sont des boutons (clavier et lecteur
d'écran compris) et le bouton ↻ le replace. C'est une démonstration purement
locale : le saut du cavalier y est un simple décalage, sans partie, sans appel
d'API ni règle d'échecs ; le serveur reste seul juge des coups. Il est masqué
(`hidden`) tant que le script n'a pas tourné et passe sous le texte sur
téléphone (≤ 680 px).

Le thème clair, « salon de jour », est son jumeau dans `css/jour.css`, chargé
juste après : marbre ivoire, encre d'ébène, vert de tournoi pour les actions,
échiquier d'érable et de noyer, titres en Georgia, bandeau d'accueil
`img/salon-cavalier-jour.webp` (pièces et cases en noyer). Il redéfinit les
mêmes jetons et habille la barre du haut, l'accueil, les tuiles, l'échiquier, la
carte profil et les panneaux des tournois et de l'Académie, à plat : ni dégradé
(hors le voile du bandeau sur téléphone), ni halo, ni ombre au repos.

Le bouton lune/soleil de la barre du haut (`btnTheme`) passe du thème sombre,
par défaut, au thème clair. `js/theme.js` est le seul script chargé dans
`<head>`, juste après les deux feuilles : il lit le choix gardé dans le
`localStorage` de ce navigateur (`lecercle.theme`), active la feuille du thème
choisi et désactive l'autre avant le premier affichage, sans éclair de l'autre
thème ; la couleur de la barre du navigateur (`meta theme-color`) suit. Valeur
absente ou inconnue, ou `localStorage` refusé (navigation privée) : sombre. Le
test unitaire `tests/front/unit/theme.test.js` couvre ces cas et la bascule ; le
scénario navigateur (`tests/front/smoke.mjs`) clique le bouton, vérifie qu'une
seule des deux feuilles est active et recharge la page.
Les pages publiques (`pages-publiques.md`) chargent le même script et suivent
ce choix.

Les seules fonctions de calcul du navigateur (`fen.js`, `game-state.js`) sont
testées par `node tests/front/unit/run.mjs`.

---

← [Cas d'utilisation](cas-d-utilisation.md) · [Sommaire](README.md) · [Domaine échecs](echecs.md) →
