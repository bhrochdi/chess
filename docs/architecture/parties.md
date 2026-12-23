# Parties (`src/Game/`)

[Architecture](README.md) › Parties

`GameService` porte toutes les règles d'une partie : création, rejoindre, coups,
réponse de l'ordinateur, pendule, abandon, nulle, annulation de coup et PGN. Le
navigateur n'envoie que des intentions. Le service n'utilise que `Chess`,
`Shared` et son propre dossier ; le dépôt PDO et le contrôleur sont dans `Infra`,
branchés par `api/games.php`.

| Classe | Rôle |
|--------|------|
| `GameService` | Cas d'usage ; chaque écriture verrouille la partie (`getForUpdate`) dans une transaction. |
| `Game` | Agrégat : sièges, coups joués, pendule, fin de partie. La position se déduit des coups. |
| `GameSnapshot`, `PlayedMove` | Ce que le dépôt stocke : la partie et ses coups (UCI, SAN, temps restants, instant). |
| `GameClock` | Pendule calculée sur l'heure du serveur. |
| `GameMode`, `GameStatus`, `FinishReason` | Valeurs stockées : mode, statut, motif de fin. |
| `ChessRules` | Façade du domaine échecs : coups légaux, SAN, fin de partie. |
| `ComputerPlayers`, `MinimaxComputerPlayers` | Adversaire ordinateur d'un niveau donné (le minimax de `src/Chess/Ai`). |
| `GameRepository` | Port de stockage, implémenté par `Infra\Game\PdoGameRepository`. |
| `GameFrame` | État après un demi-coup donné (FEN, échec, dernier coup, prises, temps), pour la relecture ; `Game::frames()` les calcule sur une copie de la partie. |
| `GamePulse` | État léger d'une partie, lu sans ses coups (`GameRepository::pulse()`) : sa `version` et la chute éventuelle du drapeau. |
| `ResultArchive` | Port : garde le résultat d'une partie en ligne purgée (`Infra\Game\PdoResultArchive`, table `archived_stats`). |
| `GameViews`, `GameSummary` | JSON d'une partie et des listes ; un seul `Members::findMany()` par réponse. |
| `PgnWriter` | Export PGN. |
| `GameAnalysisService`, `AnalysisRepository` | Analyse à la demande d'une partie terminée (voir « Analyse de partie ») ; stockage par `Infra\Analysis\PdoAnalysisRepository`, table `game_analysis`. |
| `Infra\Http\Api\GamesController` | Contrat HTTP : une action, une méthode du service. |

## États

```mermaid
stateDiagram-v2
    [*] --> open : create (en ligne)
    [*] --> playing : create (local, ordinateur)
    open --> playing : join
    open --> finished : adminClose
    open --> [*] : cancel (auteur du défi)
    playing --> finished : fin de partie, adminClose
    finished --> playing : undo (local, ordinateur)
    note right of finished
        Motifs : mat, pat, 50coups, repetition,
        materiel, abandon, accord, temps, admin
    end note
```

## Échiquier et feuille de partie

Le plateau présente les déplacements autorisés reçus du serveur. Au clavier,
Tab atteint le plateau, les flèches parcourent les cases et Entrée ou Espace
sélectionne la pièce puis sa destination. En relecture, les flèches gauche et
droite parcourent les coups de la partie.

L'échiquier est entre les deux joueurs : l'adversaire en haut, soi-même en bas,
chacun avec son temps (`.clockbar`, ordre donné par `flipped`). Sur téléphone,
il tient en entier au-dessus de la barre d'onglets, et la feuille de partie
devient une bande qui défile en largeur.

Une partie contre l'ordinateur ou à deux est prête dès l'arrivée. Une ligne dit ce
qui est réglé (`settingsText`) et ouvre les réglages (`#localSettings`, un
`<dialog>` : à la place du panneau sur grand écran, en feuille modale sur
téléphone). Ils valent pour la prochaine partie : rien ne change tant que le
joueur ne clique pas sur « Lancer une nouvelle partie ». Les échecs960 sont dans
« Plus de réglages ». Arriver sur la page par son adresse, sans compte, montre
« Commencer la partie », qui crée l'invité.

Fin de partie : aucune fenêtre ne recouvre l'échiquier. La ligne d'état du
panneau devient le résultat (`endHeadline` : « Échec et mat. Tu gagnes ! », ou
le texte neutre pour un spectateur et à deux sur un écran), et les actions
suivent : « Nouvelle partie » et « Analyser la partie » contre l'ordinateur,
la revanche en ligne, l'analyse venant ensuite. `revealEnd` amène le panneau à l'écran sur un téléphone
et donne le focus au bouton principal, sans interrompre une saisie.

Revanche (`rematchWords`, `renderRematch`) : à proposer, proposée ou à accepter, sur la page de la partie finie que les
deux joueurs ont sous les yeux. L'auteur y attend et peut retirer sa proposition ; dès que l'autre accepte, il est mené à
la nouvelle partie, avec une notification si l'onglet est masqué et l'alerte active. L'adresse d'une revanche en attente
ramène ses joueurs à la partie finie.

Pendant la partie, la feuille suit les nouveaux coups tant que le joueur
n’est pas remonté dans l’historique. Les deux pendules indiquent le trait
même pour une partie sans limite de temps.

La vue en ligne partage la lecture en cours entre deux rafraîchissements
successifs. Lors du retrait d’un défi, elle attend la fin de cette lecture
avant de demander la suppression au serveur.

## Pendule

- L'heure de référence est celle du serveur. `clock` donne les temps restants à
  l'instant `serverNow` ; le front décompte localement jusqu'au prochain
  polling.
- La pendule part au `join` d'une partie en ligne, au premier coup d'une partie
  locale ou contre l'ordinateur.
- Après un coup, le joueur reçoit l'incrément si sa pendule tournait ; celle de
  l'adversaire part de l'instant du coup.
- La chute du drapeau est constatée à la lecture ou à l'écriture suivante :
  `get` l'enregistre (sous verrou), et un coup joué après la chute n'est pas
  joué, la partie revient terminée (`temps`).
- Contre l'ordinateur, son temps de réflexion est décompté de sa pendule.

### Sans cadence : chrono ascendant

Une partie sans cadence (`tc` à `null`) n'est pas sans pendule : `GameClock`
tient alors un **chrono ascendant** (`countUp`), qui compte le temps de
réflexion déjà utilisé par chaque camp au lieu de le décompter. Mêmes règles de
départ et de trait que la pendule normale (arrêté jusqu'au premier coup ou au
`join`, incrément toujours nul) ; seules deux choses changent :

- `remainingMs` **ajoute** le temps écoulé depuis `since` au lieu de le
  soustraire ; le total n'est jamais plafonné, et `flagged()` ne tombe jamais
  (rien ne force la fin d'une partie sans cadence).
- Le front (`fmtElapsed`, `js/core/util.js`) l'affiche comme un chronomètre qui
  monte, sans les signaux de pendule basse (`low`, `flag`) réservés à un vrai
  compte à rebours.

Une partie déjà en cours avant l'ajout de ce chrono (pendule absente en base)
continue sans lui : `clock` reste `null` pour elle jusqu'à sa prochaine
annulation de coup, qui lui donne un chrono ascendant remis à zéro.

## API (`api/games.php`)

Toutes les actions sont des `POST` JSON `{ "action": "…", … }`. Une autre action
répond 400 « Action inconnue. » ; un paramètre absent ou mal typé, 422
« Paramètre « x » manquant ou invalide. ».

| Action | Paramètres | Accès | Réponse | Erreurs |
|--------|------------|-------|---------|---------|
| `create` | `mode`, `level` (ordinateur), `tc` (`{ base, inc }` en secondes ou `null`), `color` (en ligne ou contre l'ordinateur : `w`, `b`, `random` ; contre l'ordinateur, absente = les blancs), `variant?` (`standard` par défaut, ou `chess960`, refusé en partie à deux sur un écran) | compte | `{ game }` : `playing` (local, ordinateur) ou `open` (en ligne) | 403 ; 422 mode, niveau, couleur, variante ou cadence ; 429 au-delà du débit de création |
| `join` | `id` | compte | `{ game }` `playing` ; un joueur de la partie la reçoit telle quelle | 404 ; 409 « Cette partie a déjà commencé. » |
| `rematch` | `id` (partie en ligne terminée) | un des deux joueurs | `{ game }` : défi `open` aux couleurs inversées, même cadence, réservé à l'adversaire (`join` refusé aux autres : 403) | 404 ; 403 « Tu ne joues pas cette partie. » ; 409 « La revanche se propose à la fin d’une partie en ligne. », « Une revanche est déjà proposée. » ; 429 comme `create` |
| `cancel` | `id` | auteur du défi | `{}` ; le défi et ses commentaires sont supprimés, rien n'est compté | 404 ; 403 « Seul l’auteur du défi peut l’annuler. » ; 409 « Seul un défi qui attend encore un adversaire peut être annulé. » |
| `get` | `id`, `known?` (la `version` affichée) | tous (local, ordinateur : propriétaire seulement) | `{ game }` ; `{ unchanged: true }` si `known` est la version courante | 404 « Partie introuvable. » |
| `move` | `id`, `uci`, `ply` (nombre de coups connus du client) | joueur au trait | `{ game }`, réponse de l'ordinateur comprise | 404 ; 403 ; 409 pas en cours, pas ton tour, « La partie a avancé : recharge-la. » ; 422 « Coup illégal. » |
| `resign` | `id` | joueur en ligne, ou propriétaire d'une partie contre l'ordinateur (jamais à deux sur un écran) | `{ game }` terminée, `abandon` | 404 ; 403 ; 409 |
| `offerDraw` | `id` | joueur en ligne | `{ game }` avec `drawOffer` | 404 ; 403 ; 409 |
| `acceptDraw` | `id` | joueur en ligne face à une offre | `{ game }` terminée `1/2-1/2`, `accord` | 404 ; 403 ; 409 |
| `history` | `offset?` (0 par défaut, 0 à 10 000) | compte | `{ games, more }` : parties en ligne terminées du visiteur (tournois compris), 20 par page, les plus récentes d'abord ; `more` dit s'il en reste | 403 ; 422 « Page d’historique invalide. » |
| `playerHistory` | `id` (joueur) | tous | `{ games }` : ses dernières parties en ligne terminées (tournois compris), 10 au plus, les plus récentes d'abord | 404 « Utilisateur introuvable. » |
| `replay` | `id` | comme `get` | `{ replay: { id, frames } }` : une entrée par demi-coup, la position de départ en tête | 404 |
| `undo` | `id` | propriétaire (local, ordinateur) | `{ game }` un demi-coup en arrière (ordinateur : jusqu'au trait du propriétaire), même après la fin | 404 ; 409 |
| `list` | | tous | `{ games }` : parties en ligne ouvertes ou en cours, et terminées depuis 2 h ; 30 au plus, les plus récentes d'abord | |
| `mine` | | compte | `{ games }` : parties non terminées du visiteur, 10 au plus | 403 |
| `pgn` | `id` | comme `get` | `{ filename, pgn }` | 404 |

Une partie locale ou contre l'ordinateur n'existe que pour son propriétaire :
tout autre visiteur reçoit 404.

Annulation d'un défi : `cancel` verrouille la partie, vérifie qu'elle attend
encore un adversaire et que le demandeur en est l'auteur
(`Game::assertCancellableBy()`), puis la supprime avec ses commentaires. Un
adversaire qui rejoint au même instant passe avant ou après, jamais les deux :
si `join` gagne, l'annulation répond 409 et la partie continue. L'annulation
n'est pas journalisée (ce n'est pas une action d'administration) et ne rend
pas de place dans la limite de 5 défis par 10 minutes, qui compte les
créations.

Historique et relecture : `history` liste les parties en ligne terminées du
compte connecté, les parties de tournoi comprises (les parties locales et
contre l'ordinateur n'y figurent pas). Le service en demande une de plus que
la page pour savoir s'il en reste, sans requête de comptage. `playerHistory`
sert le profil d'un autre joueur : la même liste, limitée aux dix dernières et
ouverte à tous, puisque chaque partie en ligne se lit déjà sans compte. `replay` renvoie
une entrée par demi-coup, `frames[0]` étant la position de départ :
`{ fen, inCheck, lastMove, captured, clock }`, avec `clock` à
`{ whiteMs, blackMs }` (temps restants après le coup, ou chrono ascendant écoulé
sans cadence) ; `null` seulement pour une partie sans cadence jouée avant
l'ajout du chrono ascendant.
Les positions sont calculées par le serveur en rejouant les coups stockés :
le navigateur n'applique aucune règle, même pour revenir en arrière. La
relecture d'une partie en cours est permise (mêmes droits que `get`), mais
le front ne la propose que pour une partie terminée.

Relecture périodique : le front relit une partie en ligne toutes les 2,5 s en
envoyant dans `known` la `version` qu'il affiche. `GameService::getIfChanged()`
lit alors seulement le `GamePulse` (une ligne de `games` et le nombre de coups)
et répond `unchanged` si la version est la même : la partie n'est ni rechargée
ni rejouée. Deux cas forcent la lecture entière : une version différente, et un
drapeau tombé depuis la dernière écriture, pour que la fin au temps soit
enregistrée. La version réunit l'instant de dernière écriture, le nombre de
coups, le statut et la proposition de nulle ; elle ne dépend pas du visiteur,
donc le front ne la renvoie que pour le compte qui a reçu l'état affiché.

Débit de création, par compte et par tranche de 10 minutes : 5 défis en ligne
(429 « Tu as créé trop de défis. Patiente quelques minutes. ») et, comptées à
part, 30 parties locales ou contre l'ordinateur (429 « Tu crées des parties
trop vite. Patiente quelques minutes. »). Une demande invalide ne compte pas ;
les parties de tournoi ne sont pas limitées. Le décompte passe par le port
`Shared\Throttle` ([Infrastructure](infrastructure.md)).

Administration, réservée aux administrateurs et journalisée dans la
même transaction :

| Action | Paramètres | Réponse | Phrase du journal |
|--------|------------|---------|-------------------|
| `adminList` | | `{ games }` : toutes les parties, tous modes, 200 au plus | |
| `adminClose` | `id`, `result?` (`1/2-1/2` par défaut) | `{ game }` terminée, `reason: "admin"` ; 409 si déjà terminée | `Clôture administrative de la partie <id>` |
| `adminDelete` | `id` | `{}` ; coups et commentaires supprimés, l'appariement de tournoi garde son résultat et perd son lien ; la partie ne compte plus dans les statistiques | `Suppression de la partie <id>` |
| `purge` | | `{ deleted }` : parties terminées supprimées ; les statistiques des joueurs sont conservées | `Purge de <n> partie(s) terminée(s)` |

La purge sert à garder la base petite, pas à annuler des parties : dans la même
transaction, elle verrouille les parties terminées, confie le résultat de
chaque partie en ligne à `ResultArchive`, puis les supprime. `adminDelete`
n'archive rien : supprimer une partie précise la retire aussi des statistiques.

Partie de tournoi : `GameService::createForPairing()` crée une partie en ligne
déjà en cours, les deux sièges pris ; la pendule ne part qu'au premier coup des
Blancs. Toute écriture qui termine une partie (coup, abandon, nulle acceptée,
chute du drapeau, clôture administrative) prévient `GameEndListener` dans la
même transaction ; `Infra\Link\GameTournamentServices` relaie vers le tournoi.

Champs de `game` :

| Champ | Sens |
|-------|------|
| `id`, `mode`, `status`, `level` | Identifiant (`g` + 12 hexadécimaux), `local`/`ai`/`online`, `open`/`playing`/`finished`, `ai-2` à `ai-4` ou `null`. |
| `white`, `black` | `{ id, pseudo }` ; local : le propriétaire des deux côtés ; ordinateur : `black` à `null` ; en ligne : `null` pour un siège libre. |
| `tc` | `{ base, inc }` en secondes, ou `null`. |
| `fen`, `turn` | Position et trait. |
| `moves`, `lastMove` | Coups en SAN (lettres anglaises, le front traduit) ; dernier coup `{ from, to }`. |
| `legalMoves` | Coups UCI du camp au trait, seulement si le visiteur peut le jouer ; sinon `[]`. |
| `inCheck`, `captured` | Échec au roi ; pièces prises par chaque camp (lettres FEN). |
| `clock` | `{ whiteMs, blackMs, running, countUp, serverNow }` ; `countUp` vrai sans cadence (`whiteMs`/`blackMs` montent, chrono ascendant) ; `null` seulement pour une partie sans cadence jouée avant l'ajout du chrono ascendant. |
| `drawOffer` | Couleur qui propose la nulle, ou `null`. |
| `result`, `reason` | `1-0`, `0-1`, `1/2-1/2` ; `mat`, `pat`, `50coups`, `repetition`, `materiel`, `abandon`, `accord`, `temps`. |
| `yourColor` | Ce que le visiteur peut jouer : `w`, `b`, `both` (local) ou `null`. |
| `createdAt`, `updatedAt` | Instants en millisecondes. |
| `rematch` | `{ id, mine, status }` : revanche proposée à partir de cette partie terminée (`mine` : le visiteur en est l'auteur ; `status` : `open` tant que l'adversaire n'a pas accepté), sinon `null`. |
| `rematchOf` | Partie dont celle-ci est la revanche, sinon `null`. |
| `version` | Jeton d'état, opaque pour le navigateur : il change à chaque écriture de la partie. À renvoyer dans `known` à la relecture suivante. |

Les listes renvoient des résumés `{ id, mode, status, white, black, level, tc,
result, reason, updatedAt }`.

## Analyse de partie (`api/analysis.php`)

Une partie terminée peut être analysée : l'ordinateur juge chaque coup. Le calcul est lourd (PHP, hébergement mutualisé),
donc **à la demande**, **une seule fois par partie** et **limité** :

- seule une partie terminée de 1 à 80 demi-coups s'analyse (409 sinon) ;
- lancer le calcul demande un compte actif (la page ne le propose qu'aux comptes inscrits : un invité ou un visiteur voit la
  création de compte, et l'analyse d'une partie en ligne démarre ensuite) ; **6 calculs par compte en 10 minutes** (429 au-delà). Relire une analyse déjà
  faite ne compte pas ;
- la visibilité est celle de la partie : une partie en ligne se lit par tous, une partie contre l'ordinateur par son seul
  propriétaire (404 pour les autres) ;
- le résultat est gardé (`game_analysis`, migration `708-analyse-partie.sql` et sa jumelle SQLite, supprimé avec la partie) :
  deux demandes simultanées donnent la même analyse, la première écrite l'emporte.

| Action | Paramètres | Accès | Réponse | Erreurs |
|--------|-----------|-------|---------|---------|
| `get` | `id` | comme la partie | `{ analysis }`, `null` tant qu'elle n'a pas été demandée | 404 |
| `run` | `id` | compte actif | `{ analysis }` : celle qui est gardée, sinon calculée | 403 ; 404 ; 409 « L’analyse est possible une fois la partie terminée. », « Aucun coup à analyser. », « Partie trop longue pour l’analyse (80 demi-coups au plus). » ; 429 « Tu as demandé trop d’analyses. Patiente quelques minutes. » |

`analysis` : `{ depth, startEval, plies, summary }`. `plies` a une entrée par demi-coup : `uci`, `san`, `eval` (centipions
vus des Blancs, entre −1000 et 1000, après le coup), `loss` (perte par rapport au meilleur coup) et, si le coup est annoté,
`mark` (`?!`, `?`, `??`) et `best` (`{ uci, san }` : le meilleur coup trouvé). `summary.w` et `summary.b` : `acpl` (perte moyenne, `null` sans coup), `inaccuracies`, `mistakes`,
`blunders`.

Méthode : `GameAnalyzer` cherche, pour chaque position, le meilleur coup à 3 demi-coups (`PositionSearch`, sans bruit) et
note le coup joué à 2 demi-coups sous lui ; l'écart est la perte. Un seul prolongement, `MateByChecks` : les mats forcés en
deux échecs, que ces 3 demi-coups ne voient pas. Un sacrifice qui mate n'est donc plus une gaffe, et c'est la prise du
sacrifice qui en devient une (piège de Légal). Pas de prolongement des captures : c'est un avis rapide,
que le front présente comme une indication. Compter 3 à 5 secondes de calcul pour 80 demi-coups (davantage sur un hébergement mutualisé lent) : c’est la raison de la limite de débit.

À l'écran, la feuille de partie, la courbe et l'échiquier montrent toujours le même demi-coup, celui de la relecture
(`public/js/core/analysis.js` pour les calculs, `renderAnalysisResult` d'`online.js` pour la page) :

- la courbe passe par `advantage`, une échelle qui écrase les grands écarts (un pion se voit, dix pions ne l'aplatissent
  pas) ; un trait marque le coup affiché, et un appui n'importe où dessus mène au coup le plus proche ;
- l'échiquier porte le signe du coup joué (`?!`, `?`, `??`) sur sa case d'arrivée et une flèche verte pour le meilleur coup ;
  comme ce coup se jouait avant la faute, la flèche part de la case que la pièce occupait alors ;
- la note donne la perte en pions et le meilleur coup ; deux boutons passent d'un coup annoté à l'autre ;
- sur un téléphone, la courbe se place au-dessus de l'échiquier, la note et ces boutons juste dessous.

## Échecs960

`create` avec `variant: "chess960"` tire une position de départ parmi les 960 (`RandomSource`, jamais l'horloge ni `random_int()`) et la
garde dans `games.start_fen` (migration `709-echecs960.sql` et sa jumelle SQLite ; `NULL` aux échecs classiques). La partie
se rejoue depuis cette position. Tout le reste est commun : pendule, abandon, nulle, ordinateur (qui joue les échecs960
avec ses trois niveaux), tournoi exclu (les appariements restent classiques).

- La vue d'une partie porte `variant` (`standard` ou `chess960`) ; les listes de parties aussi.
- Les coups sont enregistrés en UCI « roi sur sa tour » ; la SAN reste `O-O` / `O-O-O`. `lastMove` (et la relecture) montre le roi
  qui va en `g` ou `c`, pour le surlignage et l'animation.
- Revanche : mêmes pièces, mêmes cases, couleurs inversées.
- PGN : en-têtes `[Variant "Chess960"]`, `[SetUp "1"]` et `[FEN "…"]` de la position de départ.
- Analyse : la recherche part de la position de départ de la partie.

## Stockage

Migration `705-revanche.sql` : `games.rematch_of` (partie d'origine) et `games.invited_id`
(seul membre qui peut rejoindre ce défi). Un défi de revanche encore ouvert n'apparaît pas dans `list`.
La version d'une partie terminée inclut l'identifiant et l'état de sa revanche : la proposer, la retirer ou l'accepter ne
réécrit pas la partie, mais la relecture périodique le voit.

Migration `100-parties.sql` : `games` (une ligne par partie, pendule comprise)
et `game_moves` (un coup par ligne, avec ses temps restants ; clé étrangère
`ON DELETE CASCADE` vers `games`). Le dépôt recharge une partie en rejouant ses
coups ; `save()` n'écrit que les coups nouveaux et efface ceux qu'une annulation
a retirés. Chaque écriture verrouille la ligne de la partie (`SELECT … FOR
UPDATE`) jusqu'à la fin de la transaction.

---

← [Infrastructure et contrats d'API](infrastructure.md) · [Sommaire](README.md) · [Discussions](discussions.md) →
