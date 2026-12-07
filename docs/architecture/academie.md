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
lui interdit. `LessonEditor` porte l'écriture des leçons par les
administrateurs. Les deux lisent et écrivent par
`src/Infra/Academy/PdoLessons.php` (leçons) et
`src/Infra/Academy/PdoProgressRepository.php` (progression) ; le contrôleur
`src/Infra/Http/Api/AcademyController.php` est branché par `api/academy.php`.

## Leçons en base

Les leçons sont en base, seule copie : la migration `602-academie-contenu.sql`
y a versé les 31 leçons écrites d'abord en fichiers (`content/academy/`,
supprimé depuis). Le navigateur ne les reçoit jamais telles quelles : une étape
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
Seule la leçon demandée est rejouée coup par coup par `LessonFrames`.
`tests/Unit/Infra/Academy/SeedLessonsTest` migre une base SQLite neuve et
rejoue les 31 leçons de la migration 602 : coups légaux, notation française
dans les textes, tous les mats en un coup acceptés quand la réponse mate. Les
textes et les faits historiques ne sont pas vérifiés.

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
**Publier** ou **Dépublier**, et **Tester la leçon**.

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
| Coup en notation anglaise dans un texte, un titre, un résumé ou un indice | refus, en nommant le coup |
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

La vue `public/js/views/academy.js` est la section **Académie** de la barre de
navigation. Elle s'ouvre sur trois tuiles (`#/academie`), une par
catégorie, dans l'ordre cours, parties de maîtres, pièges. Chaque tuile, comme celles de Jouer, donne
le nombre de leçons terminées, compté à partir de la réponse de `catalogue`.
Un clic ouvre les leçons de la catégorie (`#/academie/cours`,
`#/academie/partie` ou `#/academie/piege`), debout sur un anneau de cartes vu
de l'intérieur (`public/js/core/lesson-ring.js`), dans l'ordre choisi par
l'administration. La carte de devant fait face au membre ; les voisines
s'incurvent vers lui de chaque côté, plus sombres à mesure qu'elles
s'éloignent ; celles qui passent derrière disparaissent. L'écart entre cartes
ne dépend pas de leur nombre. Chaque carte montre l'échiquier de la première
question de la leçon (`fen` du catalogue, jamais la réponse), son titre, son
état, son résumé et un bouton **Commencer**, **Continuer** ou **Revoir**, qui
ouvre la leçon à son adresse (`#/lecon/<id>`) : un rechargement ou un lien la
rouvre à l'étape atteinte.

On tourne l'anneau par les deux chevrons posés sur les cartes de côté, par les
flèches ← → du clavier, en glissant (souris ou doigt, au-delà de 40 px : le
geste n'ouvre pas de leçon) ou en cliquant sur une carte de côté. Seul le
bouton de la carte de devant est accessible au clavier ; après chaque tour, le
titre et l'état de la leçon de devant sont annoncés aux lecteurs d'écran. Au
départ, la carte de devant est la dernière leçon ouverte dans l'onglet, sinon
la première en cours, sinon la première nouvelle. La scène est éclairée (halo,
ombres au sol, reflet sauf sous Firefox), choix du propriétaire ; la carte de
devant est à l'échelle 1 pour que son texte reste net pendant les tours. Une
catégorie sans leçon affiche « Aucune leçon pour l'instant. ».

Une catégorie ouverte cache le bandeau Académie (sauf pour un visiteur non
inscrit, qui y lit l'invitation à se connecter) : le nom de la catégorie sert de
titre au-dessus de l'anneau, et le bouton **← Retour aux catégories**, posé
sous la carte de devant, sur son reflet (l'anneau mesure la hauteur de cette
carte), ramène aux tuiles.

La leçon ouverte est une seule carte de proportions fixes : l'échiquier dessus,
le texte dessous (haut de 0,42 échiquier, il défile s'il est long). Toute la
carte suit une seule mesure, la case, prise sur la largeur ou la hauteur
disponible : elle tient toujours dans la fenêtre sans changer de forme. Elle
porte **← Retour aux leçons** et l'étape avec une barre de progression, puis le
titre, le texte, les coups, l'indice dans un encadré, le retour sur le coup joué
(vert s'il est bon, rouge sinon), les liens **Indice**, **Voir la solution** et
**Recommencer** quand ils servent, et en bas **Précédent** / **Suivant**. La
scène est éclairée comme l'anneau (halo, ombre au sol). Choisir une carte de
l'anneau la fait grandir jusqu'à la carte de leçon ; au retour, la carte de
leçon reste affichée jusqu'à ce que l'anneau soit prêt, puis rétrécit jusqu'à la
carte de devant (sans animation pour qui demande moins de mouvement). Dans une
fenêtre basse, tout l'anneau rétrécit pour que la carte de devant et son bouton
tiennent.

**← Retour aux
leçons** revient à la page précédente (l'anneau de sa catégorie, cette leçon
devant), ou aux tuiles pour une leçon ouverte par un lien. Une leçon inconnue ramène aux tuiles ; si l'ouverture
échoue pour une autre raison, le message du serveur s'affiche sous l'anneau.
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
| `catalogue` | | `{ lessons }` : `{ id, kind, title, summary, steps, status, stepReached, fen, orientation }`, `status` = `nouveau`, `en-cours` ou `termine` ; `fen` : la position de la première question (avant la réponse), ou de la dernière étape d'une leçon sans question, montrée sur la carte de la leçon |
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
les coups joués dans l'étape ; la vue les affiche en notation française
(`sanFr`). Les champs `fen`, `lastMove`, `inCheck` et
`legalMoves` sont ceux d'une partie : la vue réutilise l'échiquier des parties
(`ServerBoard`).

Messages : « Leçon introuvable. » (404), « Étape non disponible. »,
« Trouve d'abord le coup. », « La solution s'affiche après trois essais. »,
« Coup illégal. » (422).

## Tables

Migrations `600-academie.sql`, `601-academie-lecons.sql` et
`602-academie-contenu.sql`, et leurs jumelles SQLite, écrites en SQL commun à
MySQL, SQLite et PostgreSQL :

| Table | Contenu |
|-------|---------|
| `academy_lessons` | Une ligne par leçon : `id`, `kind`, `title`, `summary`, `fen`, `orientation`, `status`, `position`, `created_by`, `created_at`, `updated_at`. Index (`status`, `kind`, `position`) pour le catalogue. |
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
- Le profil montre une seule ligne (« Académie : N leçons terminées sur M »),
  sans page de profil détaillée.
