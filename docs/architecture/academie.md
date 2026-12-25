# Académie (`src/Academy/`)

[Architecture](README.md) › Académie

L'Académie propose des leçons pas à pas : cours, parties de maîtres commentées
et pièges expliqués. Tout le monde lit le catalogue ; suivre une leçon demande
un compte inscrit, qui garde la progression. Une leçon est une suite d'étapes.
Chaque étape montre une position et un texte, et peut faire jouer des coups sur
l'échiquier. Une étape « question » demande au membre de trouver le coup :
il le joue sur l'échiquier et le serveur le vérifie.

`AcademyService` porte les règles de progression ; il n'utilise que `Chess`,
`Shared` et son propre dossier. Il rejoue les coups avec `MoveGenerator` et
`SanFormatter`, sans passer par `Game\ChessRules`, que la règle de dépendance
lui interdit. `LessonEditor` porte l'écriture des leçons par les
administrateurs. Les deux lisent et écrivent par
`src/Infra/Academy/PdoLessons.php` (leçons) et
`src/Infra/Academy/PdoProgressRepository.php` (progression) ; le contrôleur
`src/Infra/Http/Api/AcademyController.php` est branché par `api/academy.php`.

## Leçons en base

Les leçons sont en base, seule copie : la migration `602-academie-contenu.sql`
y a versé les 31 leçons écrites d'abord en fichiers (`content/academy/`,
supprimé depuis), et `711-lecon-piege-elephant.sql` puis `713-lecons-corrections.sql` en ont corrigé des phrases. Le navigateur ne les reçoit jamais telles quelles : une étape
ne montre ni le coup attendu, ni l'indice, ni la réponse avant leur heure.

Une leçon a un `id` (minuscules, chiffres, tirets, 64 au plus, tiré du titre à
la création et jamais changé : la progression s'y rattache), un genre
(`kind` : `cours`, `partie` ou `piege`), un titre, un résumé, une position de
départ (`fen`), une orientation (`white` ou `black`, le camp affiché en bas),
un état (`draft` ou `published`), une place dans son genre (`position`), et
ses étapes. Chaque étape reprend où la précédente s'arrête :

| Champ | Rôle |
|-------|------|
| `body` | texte de l'étape |
| `play` | coups UCI joués en début d'étape ; l'étape montre la position d'après |
| `accept` | coups acceptés ; vide pour une explication. Le premier sert à la suite de la leçon |
| `hint` | indice, envoyé seulement si le membre le demande |
| `reply` | réponse de l'adversaire, jouée une fois la question résolue |

Les coups sont en UCI, séparés par une espace ; une promotion s'écrit avec sa
pièce (`e7e8q`). Dans les textes et les indices, les coups s'écrivent en
notation française (`Cxe5`, `Dh4#`, `Txf1`), comme dans le reste du site.

Les membres ne voient que les leçons publiées, par genre puis par place. Un
administrateur peut aussi ouvrir un brouillon, pour le tester comme un membre.
Seule la leçon demandée est rejouée coup par coup par `LessonFrames`. Le
catalogue, lu par tous, ne demande que la position qui présente chaque leçon :
`LessonFrames::shownFen` y va sans écrire les coups ni contrôler les réponses,
déjà vérifiés à l'enregistrement.
`tests/Unit/Infra/Academy/SeedLessonsTest` migre une base SQLite neuve et
rejoue les 31 leçons de la migration 602 : coups légaux, notation française
dans les textes, tous les mats en un coup acceptés quand la réponse mate. Chaque
coup cité dans un texte doit pouvoir se jouer dans une position de la leçon, ou
dans une des suites que le test énumère et rejoue. Le reste des phrases et les
faits historiques ne sont pas vérifiés.

**En anglais.** `LessonLibrary::in('en')` donne les mêmes leçons, textes traduits (`src/Infra/Academy/TranslatedLessons.php`,
`words/en.php`) ; `AcademyService::in()` en fait autant du service entier. Un texte modifié ou une leçon créée dans
l'éditeur reste en français jusqu'à sa traduction, dans le dépôt : voir [Langues](langues.md#leçons-de-lacadémie).

### Éditeur des leçons

La page **Administration** a une carte « Leçons de l'Académie » : les leçons
par genre, avec leur nombre d'étapes et leur état, ↑ et ↓ pour les ranger dans
leur genre, **Modifier**, et **Supprimer** pour un brouillon. **＋ Nouvelle
leçon** et **Modifier** ouvrent l'éditeur (`#/admin/lecon/nouvelle`,
`#/admin/lecon/<id>`, vue `public/js/views/admin-lessons.js`).

L'éditeur reprend les champs de la leçon et une carte par étape (type
Explication ou Question, texte, coups joués ; pour une question, coups
acceptés, indice et réponse). Les coups se saisissent en notation algébrique
anglaise, comme dans un PGN (`1.e4 e5 2.Nf3`, `O-O`, `e8=Q`, numéros de coups
permis), ou en UCI ; `MoveText` les convertit. Une pause de frappe de 600 ms
envoie la leçon à `preview`, qui renvoie la position de chaque étape : un petit
échiquier (`public/js/core/mini-board.js`) la dessine sous l'étape, et les
erreurs et avertissements s'affichent au-dessus des boutons **Enregistrer**,
**Publier** ou **Dépublier**, et **Tester la leçon**. « Leçon enregistrée. »,
« Leçon publiée. » et « Leçon repassée en brouillon. » restent en tête de ces
messages jusqu'à la modification suivante, même si un aperçu arrive après.

Les coups se jouent aussi à la souris ou au clavier sur l'échiquier de
l'étape. Il joue pour le dernier champ de coups touché dans cette étape, que
nomme la légende sous l'échiquier : un coup joué s'ajoute aux coups de l'étape,
s'ajoute aux coups acceptés comme réponse de plus, ou remplace la réponse de
l'adversaire, jouée depuis la position d'après le premier coup accepté. Le
texte, l'indice ou le type remettent l'échiquier en lecture seule. Le coup
s'écrit avec la notation que le serveur envoie dans l'aperçu ; l'échiquier
attend l'aperçu suivant avant d'accepter un autre coup. Une leçon encore
incomplète (titre, texte ou indice vides, question sans coup accepté) donne
quand même ses positions, avec l'erreur à corriger ; un coup illégal laisse
les échiquiers grisés, sans coup à jouer.

| Contrôle à l'enregistrement | Effet |
|-----------------------------|-------|
| Coup illégal ou inconnu | refus : « Étape N : coup « Xx » illégal ou inconnu. » |
| Texte, titre ou résumé vide ; question sans coup accepté ou sans indice ; FEN invalide | refus |
| Coup en notation anglaise dans un texte, un titre, un résumé ou un indice | refus, en nommant le coup ; une ligne par texte fautif |
| Question dont la réponse mate, sans tous les mats en un coup dans `accept` | avertissement nommant le mat oublié |

Tout enregistrement est contrôlé, brouillon compris : un brouillon reste
toujours jouable. Une leçon naît en brouillon, à la fin de son genre ; un
titre déjà pris donne un identifiant suivi de `-2`, `-3`… Une leçon publiée
se repasse en brouillon avant d'être supprimée. Création, modification,
publication, retour en brouillon et suppression vont au journal
d'administration, dans la même transaction que la leçon.

Modifier une leçon publiée garde la progression des membres : un membre en
cours au-delà de la nouvelle dernière étape y est ramené et peut finir ; une
leçon terminée le reste.

## Écran

La vue `public/js/views/academy.js` est la section **Apprendre** de la barre de
navigation. `public/js/core/lessons.js` tient ce qui se déduit du catalogue :
les genres, la leçon à proposer, la place d'une leçon et la suivante.

**Catalogue** (`#/academie`), ouvert à tous. En tête, une phrase dit ce qu'on y
fait ; un encadré dit qu'un compte gratuit garde la progression, ou, pour un
membre, combien de leçons il a terminées. Une leçon est mise en avant avec son
échiquier (`fen` du catalogue, jamais la réponse) et son résumé : celle en
cours, sinon « Le coup du berger » pour qui n'a rien commencé, sinon la première
à découvrir ; rien quand tout est terminé. Suivent trois listes, cours, parties
de maîtres et pièges, dans l'ordre choisi par l'administration, chacune avec son
compte (« 1 / 10 terminée », ou « 10 leçons » sans compte inscrit). Une ligne
porte le titre et, s'il y a lieu, « Terminée » ou « Étape 3 sur 5 ». Un genre
sans leçon affiche « Aucune leçon pour l'instant. ».

Pour un visiteur ou un invité, chaque ligne mène à la page publique de la leçon (`/lecon/<id>`, ou `/en/lesson/<slug>` en
anglais), qui la donne à lire en entier ([Pages publiques](pages-publiques.md)). La leçon mise en avant propose **Lire la leçon** ; arrivé par
`#/lecon/<id>`, elle propose d'abord **Commencer avec un compte gratuit**.

Sur grand écran, les trois listes sont côte à côte. Sur téléphone, trois liens
(`#/academie/cours`, `#/academie/partie`, `#/academie/piege`) en montrent une à
la fois ; un genre inconnu ramène à `#/academie`. Le catalogue déjà reçu
s'affiche tout de suite, puis le serveur le remet à jour.

**Leçon** (`#/lecon/<id>`) : un rechargement ou un lien la rouvre à l'étape
atteinte. Sans compte inscrit, l'adresse montre le catalogue, cette leçon mise
en avant, et **Commencer avec un compte gratuit** ouvre la fenêtre de connexion
(intention `lesson`) ; le compte ouvert, l'adresse est relue et la leçon
s'ouvre. `#/lecon/<id>/compte`, où mène la page publique, ouvre cette
fenêtre d'emblée. Avec un compte, l'échiquier est à gauche et l'étape à droite ; sur
téléphone, le titre et l'étape passent au-dessus de l'échiquier, le texte
dessous. L'étape porte la place de la leçon (« Cours · leçon 1 sur 10 »), son
titre, une barre d'autant de segments que d'étapes, le texte (dans un encadré
quand c'est une question), les coups joués, l'indice et le retour sur le coup
joué.

Un seul bouton principal : **Étape suivante**, **Terminer la leçon** à la
dernière, puis **Leçon suivante** une fois terminée. Il est absent tant qu'une
question attend sa réponse. **Indice**, **Voir la solution**, **Étape
précédente** et **Recommencer** ne paraissent que quand ils servent. **Toutes les
leçons** ramène à la liste du genre, à la hauteur où elle a été quittée.

Une leçon inconnue ramène au catalogue ; si l'ouverture échoue pour une autre
raison, le message du serveur s'affiche au-dessus du catalogue. Une réponse
arrivée après un changement d'adresse est ignorée. Après un changement de compte
dans le même onglet, la vue oublie la leçon et le catalogue, et relit son adresse
pour le nouveau compte.

## Progression

| Règle | Détail |
|-------|--------|
| Accès | le catalogue et le texte entier de chaque leçon (page publique) sont ouverts à tous ; jouer les coups, demander un indice et garder sa progression, aux comptes inscrits : un invité reçoit « Crée un compte pour suivre l'Académie. » |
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
comptes inscrits, sauf `catalogue`, ouvert à tous ; les erreurs suivent le
[tableau des contrats communs](infrastructure.md#contrats-communs-des-api).
Celles qui renvoient des textes de leçon acceptent `lang`, la langue de la page (`fr`, `en`) ; sans lui, ou pour un code
inconnu, les textes sont en français. Les messages d'erreur le sont toujours.

| Action | Paramètres | Réponse |
|--------|------------|---------|
| `catalogue` | | `{ lessons }` : `{ id, slug, kind, title, summary, steps, status, stepReached, fen, orientation }`, `status` = `nouveau`, `en-cours` ou `termine` (toujours `nouveau` pour un visiteur ou un invité) ; `slug` : le nom de la page de la leçon dans la langue demandée, `null` en français (c'est `id`) et sans traduction ; `fen` : la position de la première question (avant la réponse), ou de la dernière étape d'une leçon sans question, montrée quand la leçon est mise en avant |
| `summary` | | `{ summary }` : `{ finished, total }` |
| `open` | `lessonId` | `{ step }` à l'étape la plus avancée |
| `step` | `lessonId`, `index` | `{ step }` d'une étape débloquée |
| `advance` | `lessonId`, `index` | `{ step }` suivante ; à la dernière, la leçon est terminée |
| `answer` | `lessonId`, `index`, `uci` | `{ correct, step }` |
| `hint` | `lessonId`, `index` | `{ hint }` |
| `solution` | `lessonId`, `index` | `{ step }` résolue |
| `restart` | `lessonId` | `{ step }` de la première étape |

Actions réservées aux administrateurs (`LessonEditor`) ; une leçon (`lesson`)
voyage sous la forme `{ kind, title, summary, fen, orientation, steps: [{ type,
text, play, accept, hint, reply }] }`, `type` valant `explication` ou
`question`, les coups en notation algébrique anglaise :

| Action | Paramètres | Réponse |
|--------|------------|---------|
| `adminList` | | `{ lessons }` : `{ id, kind, title, status, position, steps }`, brouillons compris |
| `adminGet` | `lessonId` | `{ lesson }` : la leçon au format de l'éditeur, avec `id`, `status`, `position` |
| `preview` | `lesson` | `{ preview }` : `{ steps: [{ fen, lastMove, moves, legal, replyFen, replyLegal }], errors, warnings }`, sans rien enregistrer ; `legal` : `{ uci: san }`, coups légaux de la position `fen` ; `replyFen` et `replyLegal`, pour une question seulement : position et coups légaux après le premier coup accepté |
| `create` | `lesson` | `{ lesson, warnings }`, en brouillon |
| `update` | `lessonId`, `lesson` | `{ lesson, warnings }` |
| `setStatus` | `lessonId`, `status` (`draft`, `published`) | `{ lesson }` |
| `move` | `lessonId`, `direction` (`up`, `down`) | `{ lessons }` |
| `delete` | `lessonId` | `{}` ; « Dépublie la leçon avant de la supprimer. » (409) pour une leçon publiée |

Une étape est `{ lessonId, title, index, count, kind, text, fen, orientation,
lastMove, inCheck, legalMoves, moves, solved, wrongAnswers, solutionAvailable,
canAdvance, finished }`. `kind` vaut `explication` ou `question` ; `legalMoves`
n'est rempli que pour une question ouverte ; `moves` donne en notation SAN anglaise
les coups joués dans l'étape ; la vue les affiche dans la notation de la langue
(`sanText`). Les champs `fen`, `lastMove`, `inCheck` et
`legalMoves` sont ceux d'une partie : la vue réutilise l'échiquier des parties
(`ServerBoard`).

Messages : « Leçon introuvable. » (404), « Étape non disponible. »,
« Trouve d'abord le coup. », « La solution s'affiche après trois essais. »,
« Coup illégal. » (422).

## Tables

Migrations `600-academie.sql`, `601-academie-lecons.sql`,
`602-academie-contenu.sql`, `711-lecon-piege-elephant.sql` et `713-lecons-corrections.sql`, et leurs jumelles SQLite, écrites en SQL commun à
MySQL, SQLite et PostgreSQL :

| Table | Contenu |
|-------|---------|
| `academy_lessons` | Une ligne par leçon : `id`, `kind`, `title`, `summary`, `fen`, `orientation`, `status`, `position`, `created_by`, `created_at`, `updated_at`. Index (`status`, `kind`, `position`) pour le catalogue. `updated_at` date aussi la leçon dans le [plan du site](pages-publiques.md#dates-et-données-structurées). |
| `academy_steps` | Une ligne par étape : (`lesson_id`, `idx`) en clé primaire, `body`, `play`, `accept`, `hint`, `reply` ; clé étrangère `ON DELETE CASCADE` vers `academy_lessons`. |
| `academy_progress` | Une ligne par membre et par leçon : `step_reached` (plus haute étape débloquée, égale au nombre d'étapes une fois la leçon finie), `wrong_answers` (sur l'étape en cours), `solutions_shown`, `started_at`, `updated_at`, `finished_at`. |

Clé primaire (`user_id`, `lesson_id`) ; clé étrangère `ON DELETE CASCADE` vers
`users`. `lesson_id` est l'identifiant de la leçon, sans clé étrangère : une
ligne dont la leçon n'existe plus, ou n'est plus publiée, est ignorée, et
revient si la leçon est republiée.

## Limites actuelles

- Pas d'historique des modifications d'une leçon, ni de versions : un membre
  en cours voit la leçon telle qu'elle est.
- Pas de puzzles, d'ouvertures guidées, de coaching par l'IA ni de badges :
  ce sont les étapes suivantes de l'Académie.
- Le profil montre le nombre de leçons terminées, sans le détail par leçon.
