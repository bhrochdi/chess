# Académie (`src/Academy/`)

[Architecture](README.md) › Académie

L'Académie propose aux comptes inscrits des leçons pas à pas : cours, parties
de maîtres commentées et pièges expliqués. Une leçon est une suite d'étapes.
Chaque étape montre une position et un texte, et peut faire jouer des coups sur
l'échiquier. Une étape « question » demande au membre de trouver le coup :
il le joue sur l'échiquier et le serveur le vérifie.

`AcademyService` porte les règles de progression ; il n'utilise que `Chess`,
`Shared` et son propre dossier. Il rejoue les coups avec `MoveGenerator` et
`SanFormatter`, sans passer par `Game\ChessRules`, que la règle de dépendance
lui interdit. Les leçons sont lues par
`src/Infra/Academy/JsonLessonLibrary.php`, la progression est enregistrée par
`src/Infra/Academy/PdoProgressRepository.php`, et le contrôleur
`src/Infra/Http/Api/AcademyController.php` est branché par `api/academy.php`.

## Leçons en fichiers

Les leçons sont des fichiers JSON dans `content/academy/`, hors de la racine
web : un navigateur ne peut pas les télécharger, donc pas y lire les réponses.
`catalogue.json` donne l'ordre d'affichage (`{ "lessons": ["mat-du-couloir", …] }`),
et chaque leçon est dans `<id>.json` :

```json
{
  "id": "piege-de-legal",
  "kind": "piege",
  "title": "Le piège de Légal",
  "summary": "Un faux clouage, une dame offerte et un mat en trois coups.",
  "fen": "rnbqkbnr/pppppppp/8/8/8/8/PPPPPPPP/RNBQKBNR w KQkq - 0 1",
  "orientation": "white",
  "steps": [
    { "text": "…", "play": ["e2e4", "e7e5"] },
    { "text": "À toi : …",
      "find": { "accept": ["f3e5"], "hint": "…", "then": ["g4d1"] } }
  ]
}
```

| Champ | Rôle |
|-------|------|
| `id` | nom du fichier sans `.json` : minuscules, chiffres, tirets, 64 au plus |
| `kind` | `cours`, `partie` ou `piege` : la catégorie. La page de l'Académie s'ouvre sur une tuile par catégorie, avec le nombre de leçons terminées ; chaque tuile mène à la liste de ses leçons |
| `fen` | position de départ ; chaque étape reprend où la précédente s'arrête |
| `orientation` | `white` (défaut) ou `black` : le camp affiché en bas |
| `play` | coups UCI joués en début d'étape ; l'étape montre la position d'après |
| `find.accept` | coups acceptés ; le premier sert à la suite de la leçon |
| `find.hint` | indice, envoyé seulement si le membre le demande |
| `find.then` | réponse de l'adversaire, jouée une fois la question résolue |

Une promotion s'écrit avec sa pièce (`e7e8q`). Dans les textes et les
indices, les coups s'écrivent en notation française (`Cxe5`, `Dh4#`, `Txf1`),
comme dans le reste du site.

À chaque requête, `JsonLessonLibrary` lit les fichiers et vérifie leur forme ;
seule la leçon demandée est rejouée coup par coup par `LessonFrames`, qui
refuse un coup illégal en nommant la leçon, l'étape et le coup. Le catalogue
reste ainsi léger, quel que soit le nombre de leçons.
`tests/Unit/Academy/ContentTest` rejoue toutes les vraies leçons : un fichier
fautif fait échouer `composer test`. Le même test exige au moins dix leçons
par genre, refuse un coup en notation anglaise dans les textes, et vérifie
qu'une question dont la réponse mate accepte tous les mats en un coup de la
position. Pour les autres questions,
un second bon coup n'est pas détecté : c'est à l'auteur de l'ajouter à
`accept`.

### Écrire une leçon

Les coups d'une leçon sont en UCI, peu lisibles à la main. On écrit donc la
leçon dans une source, `content/academy/sources/<id>.json` : même forme, mais
les coups (`play`, `find.accept`, `find.then`) se notent en notation
algébrique anglaise, comme dans un PGN, sous forme de chaîne (`"1.e4 e5
2.Nf3 Nc6"`, numéros de coups permis) ou de liste. Une question peut ajouter
`"mate": n` pour faire lister les mats en n coups de la position ; un mat en
un coup est toujours vérifié.

```
php bin/academy-lesson.php content/academy/sources/<id>.json
```

L'outil rejoue les coups, écrit `content/academy/<id>.json` et affiche chaque
étape en notation SAN, avec la position finale. Il signale par « ATTENTION »
un mat que `accept` oublierait, et s'arrête sur un coup illégal en nommant le
coup et la position. Il accepte aussi l'UCI : les trois premières leçons, écrites
directement en UCI, servent telles quelles de sources.

Ajouter une leçon : écrire sa source, lancer l'outil, ajouter `<id>` à
`catalogue.json`, puis `composer test`. Corriger une leçon : modifier sa
source et relancer l'outil, sans retoucher le fichier produit. Les textes
restent en notation française (voir plus haut).

Le contenu actuel : dix cours (mats types, tactiques, règles particulières,
finales de pions), onze parties de maîtres (de l'Immortelle en 1851 à Kasparov en
1999) et dix pièges d'ouverture. Les coups sont vérifiés par les tests ; les
textes et les faits historiques ne le sont pas.

## Écran

La vue `public/js/views/academy.js` est la section **Académie** de la barre de
navigation. Elle s'ouvre sur trois tuiles (`#/academie`), une par
catégorie, dans l'ordre cours, parties de maîtres, pièges. Chaque tuile, comme celles de Jouer, donne
le nombre de leçons terminées, compté à partir de la réponse de `catalogue`.
Un clic ouvre la liste des leçons de la catégorie (`#/academie/cours`,
`#/academie/partie` ou `#/academie/piege`), dans l'ordre de
`catalogue.json`, avec leur état et un bouton **Commencer**, **Continuer** ou
**Revoir**, qui ouvre la leçon à son adresse (`#/lecon/<id>`) : un
rechargement ou un lien la rouvre à l'étape atteinte. **← Toutes les
catégories** ramène aux tuiles ; dans une leçon, **← Retour aux leçons** revient
à la page précédente (la liste de sa catégorie), ou aux tuiles pour une leçon
ouverte par un lien. Une leçon inconnue ramène aux tuiles ; si l'ouverture
échoue pour une autre raison, le message du serveur s'affiche sous la liste.
Après un changement de compte dans le même onglet, la vue oublie la leçon et la
catégorie ouvertes et relit son adresse pour le nouveau compte.

## Progression

| Règle | Détail |
|-------|--------|
| Accès | compte inscrit ; un invité reçoit « Crée un compte pour suivre l'Académie. » |
| Avancer | une étape d'explication se passe par `advance` ; une question, en jouant un coup de `accept` |
| Revenir | toute étape déjà débloquée se relit ; aucune étape au-delà ne s'ouvre |
| Mauvaise réponse | « Ce n'est pas le coup attendu. », essais illimités ; un coup illégal est refusé (422) sans compter comme essai |
| Solution | disponible après trois mauvaises réponses sur la question en cours ; elle débloque la suite et est comptée (`solutions_shown`) |
| Fin | atteindre la fin de la dernière étape termine la leçon ; une leçon terminée le reste, même reprise au début |

Tant qu'une question n'est pas résolue, la vue de l'étape ne contient ni le coup
attendu, ni l'indice, ni la réponse de l'adversaire. Seule la liste des coups
légaux, nécessaire à l'échiquier, contient forcément le bon coup parmi les
autres.

## API (`api/academy.php`)

Toutes les actions sont des `POST` JSON `{ "action": "…", … }`, réservées aux
comptes inscrits ; les erreurs suivent le
[tableau des contrats communs](infrastructure.md#contrats-communs-des-api).

| Action | Paramètres | Réponse |
|--------|------------|---------|
| `catalogue` | | `{ lessons }` : `{ id, kind, title, summary, steps, status, stepReached }`, `status` = `nouveau`, `en-cours` ou `termine` |
| `summary` | | `{ summary }` : `{ finished, total }` |
| `open` | `lessonId` | `{ step }` à l'étape la plus avancée |
| `step` | `lessonId`, `index` | `{ step }` d'une étape débloquée |
| `advance` | `lessonId`, `index` | `{ step }` suivante ; à la dernière, la leçon est terminée |
| `answer` | `lessonId`, `index`, `uci` | `{ correct, step }` |
| `hint` | `lessonId`, `index` | `{ hint }` |
| `solution` | `lessonId`, `index` | `{ step }` résolue |
| `restart` | `lessonId` | `{ step }` de la première étape |

Une étape est `{ lessonId, title, index, count, kind, text, fen, orientation,
lastMove, inCheck, legalMoves, moves, solved, wrongAnswers, solutionAvailable,
canAdvance, finished }`. `kind` vaut `explication` ou `question` ; `legalMoves`
n'est rempli que pour une question ouverte ; `moves` donne en notation SAN anglaise
les coups joués dans l'étape ; la vue les affiche en notation française
(`sanFr`). Les champs `fen`, `lastMove`, `inCheck` et
`legalMoves` sont ceux d'une partie : la vue réutilise l'échiquier des parties
(`ServerBoard`).

Messages : « Leçon introuvable. » (404), « Étape non disponible. »,
« Trouve d'abord le coup. », « La solution s'affiche après trois essais. »,
« Coup illégal. » (422).

## Table

Migration `600-academie.sql` (et sa jumelle SQLite) :

| Table | Contenu |
|-------|---------|
| `academy_progress` | Une ligne par membre et par leçon : `step_reached` (plus haute étape débloquée, égale au nombre d'étapes une fois la leçon finie), `wrong_answers` (sur l'étape en cours), `solutions_shown`, `started_at`, `updated_at`, `finished_at`. |

Clé primaire (`user_id`, `lesson_id`) ; clé étrangère `ON DELETE CASCADE` vers
`users`. `lesson_id` est le nom du fichier de la leçon : une ligne dont la leçon
n'existe plus est ignorée.

## Limites actuelles

- Les leçons s'écrivent à la main, en fichiers ; aucun écran d'administration
  ne les édite encore.
- Pas de puzzles, d'ouvertures guidées, de coaching par l'IA ni de badges :
  ce sont les étapes suivantes de l'Académie.
- Le profil montre une seule ligne (« Académie : N leçons terminées sur M »),
  sans page de profil détaillée.
