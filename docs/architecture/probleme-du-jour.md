# Problème du jour (`src/Puzzle/`)

[Architecture](README.md) › Problème du jour

Un mat en 2 identique pour tous, qui change chaque jour à minuit UTC (1 h à Tunis). Le module n'utilise que `Chess`,
`Shared` et son propre dossier (`tests/Unit/ArchitectureTest`). Les ports sont `PuzzleCatalogue` (la liste ordonnée des
problèmes, lue par `Infra\Puzzle\JsonPuzzleCatalogue`), `SolveRepository` (les jours résolus, par
`Infra\Puzzle\PdoSolveRepository`) et `SolutionMemo` (la solution de la veille, gardée par `Infra\Puzzle\FileSolutionMemo`) ; le contrôleur est `Infra\Http\Api\PuzzlesController`, branché par `api/puzzles.php`.

## Catalogue

`content/puzzles/catalogue.json` : une liste `{ id, fen, mateIn }`. **La solution n'y est pas** : `MateSolver` la déduit
par force brute (mat en 1 ou 2 contre toute défense, un pat n'est pas un mat). Le jour `J` prend l'entrée
`jours depuis 1970 mod nombre de problèmes` : le catalogue tourne et reprend au début.

`bin/generate-puzzles.php [nombre] [graine]` fabrique le catalogue : l'ordinateur (niveau Débutant, huit premiers
demi-coups au hasard) joue des parties ; une position devient un problème si elle a au moins 12 pièces, aucun mat en 1
et **un seul** coup clé en 2. `CatalogueIntegrityTest` (groupe `slow`) rejoue ce contrôle sur tout le fichier. Le fichier
actuel compte 90 problèmes, soit trois mois ; relancer l'outil avec une autre graine et fusionner en ajoute.

## Protocole de résolution

Sans état entre deux requêtes : le navigateur envoie **tous** les coups du joueur depuis la position de départ.

| Action | Paramètres | Accès | Réponse |
|--------|-----------|-------|---------|
| `today` | | tous | `{ puzzle: { day, fen, side, mateIn, board, registered, solved, streak } }` ; `streak` (`{ current, best }`) et `solved` ne valent que pour un compte inscrit |
| `attempt` | `day`, `moves` (UCI) | tous | `{ status: wrong }`, ou `{ status: continue, reply, shown: [board, board] }` (le coup, puis la réponse), ou `{ status: solved, shown: [board], registered, streak }` |
| `solution` | `day` | tous | `{ line }` : coup clé, défense, mat en notation algébrique ; ne compte pas comme une résolution |

`board` a la forme des étapes de l'Académie (`fen`, `legalMoves`, `inCheck`, `lastMove`, `moves`) : l'échiquier du
navigateur le dessine tel quel. Erreurs : 409 « Le problème a changé : recharge la page. » si `day` n'est plus le jour
courant ; 422 « Coup illégal. » / « Trop de coups pour ce problème. ».

Un coup est juste s'il **force** le mat dans le nombre de coups restants. Le serveur répond alors par la défense la plus
tenace (celle qui laisse le moins de façons de mater, puis la première par ordre UCI) : elle est déterministe, donc la
rejouer à chaque requête redonne la même réponse. Chercher ne coûte que quelques dizaines de millisecondes ; aucune
limite de débit n'est posée, un visiteur n'ayant pas d'identité à limiter.

## Page publique

`/probleme` (`/en/puzzle`) montre l'énoncé du jour et le problème de la veille résolu, et mène à l'article des dix mats en 2, dont aucune position n'est au catalogue ([Pages publiques](pages-publiques.md)).
`PuzzleService::published()` lit les deux en une fois, sans paramètre de jour : `solution` garde son refus (409) pour tout
autre jour que le jour courant, et la page ne reçoit jamais la solution en cours. Si le problème d'hier est encore celui du
jour (catalogue d'une seule entrée), il n'y a pas de veille.

## Série

`puzzle_solves(user_id, day, solved_at)` (migration `707-probleme-du-jour.sql` et sa jumelle SQLite, supprimée avec le
compte) garde un jour par compte inscrit. `Streak::of` calcule la série courante (jours consécutifs jusqu'à aujourd'hui,
ou jusqu'à hier tant qu'aujourd'hui n'est pas joué) et la meilleure sur les 400 derniers jours. Un invité, un visiteur
ou un compte suspendu peut résoudre mais n'enregistre rien. Problème résolu sans compte, « Garder ma série » ouvre la
création de compte, puis renvoie les mêmes coups à `attempt` : le serveur les juge de nouveau et compte le jour.

## À l'écran

`public/js/views/puzzle.js` tient un seul état pour deux emplacements : la section de l'accueil et la page `#/probleme`.
Leurs éléments portent les mêmes repères `data-pz`, et seul l'échiquier de la vue affichée est dessiné. Le problème est relu
à chaque arrivée (le jour ou le compte a pu changer) sans perdre les coups déjà joués aujourd'hui.

- Coup faux : la position de départ revient, une croix marque la case d'arrivée et le texte le dit.
- Résolu : la page propose « Garder ma série » sans compte ; puis « Jouer une partie » ou « Suivre une leçon ».
- Aucun problème reçu : l'échiquier et l'avis laissent la place à un lien vers `/probleme`.
- La semaine (`public/js/core/streak.js`) se déduit de `streak.current` et de `solved` : elle montre la série en cours, pas
  les jours isolés résolus avant une interruption.
