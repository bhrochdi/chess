# Cas d'utilisation

[Architecture](README.md) › Cas d'utilisation

```mermaid
flowchart LR
    V(["Visiteur"])
    I(["Invité<br/>(+ ce que fait le visiteur)"])
    J(["Joueur inscrit<br/>(+ ce que fait l'invité)"])
    A(["Administrateur<br/>(+ ce que fait le joueur)"])
    V --> UC3["UC3 Regarder une partie"]
    V --> UC9["UC9 Entrer sur le site"]
    V --> UC13["UC13 Contacter l'équipe du club"]
    I --> UC1["UC1 Jouer contre l'ordinateur<br/>ou à deux sur un écran"]
    I --> UC2["UC2 Jouer en ligne"]
    I --> UC4["UC4 Discuter en salon"]
    I --> UC5["UC5 Échanger en privé"]
    I --> UC6["UC6 Commenter une partie"]
    J --> UC7["UC7 Participer à un tournoi"]
    J --> UC11["UC11 Suivre une leçon de l'Académie"]
    I --> UC14["UC14 Résoudre le problème du jour"]
    I --> UC15["UC15 Analyser une partie terminée"]
    I --> UC16["UC16 Jouer aux échecs960"]
    A --> UC8["UC8 Organiser un tournoi"]
    A --> UC10["UC10 Administrer le club"]
```

Chaque cas indique pourquoi la fonction existe, ce que le serveur garantit, et
le code qui la porte.

## UC1 — Jouer contre l'ordinateur ou à deux sur un écran

**Acteur :** invité ou joueur inscrit. **Vues :** « Jouer » → « Contre l'ordinateur »
(`#/jouer/ordinateur`) ou « À deux, sur cet écran » (`#/jouer/a-deux`).

Depuis l'accueil, « Jouer maintenant » ouvre en un clic une partie contre
l'ordinateur : niveau débutant, Blancs, sans pendule. Un visiteur devient invité
au passage, sans fenêtre ni pseudo à choisir. Une partie contre l'ordinateur déjà
en cours est reprise ; l'accueil la met d'ailleurs en avant, avec sa position, à
la place de « Jouer maintenant ». La fin d'un article du blog lance la même partie
(`#/jouer/ordinateur/debutant`).

La partie d'abord, les réglages ensuite : ils sont repliés derrière une ligne
(« Débutant · Blancs · sans pendule ») et valent pour la prochaine partie. Contre
l'ordinateur, le joueur y choisit le niveau (débutant, club ou maître), sa couleur
(blancs, noirs ou au hasard ; avec les noirs, l'ordinateur joue le premier coup) et
la variante ; dans les deux cas, la cadence (sans pendule, 3 min + 2 s, 10 min ou
15 min + 10 s). « Lancer une nouvelle partie » les applique. Il peut annuler
son dernier coup, retourner
l'échiquier et exporter la partie en PGN. En rouvrant la vue, même après un
rechargement, il retrouve la partie en cours. À la fin de la partie, la fenêtre
de résultat et la carte du statut proposent chacune « Nouvelle partie », qui
relance avec les réglages choisis.

**Pourquoi :** c'est l'entraînement sans adversaire disponible, et la porte
d'entrée du site. Le faire passer par le même `GameService` que les parties en
ligne évite deux moteurs de règles qui divergent.

**Garanties du serveur :** seuls les coups légaux passent (roque, prise en
passant, promotion compris) ; la fin de partie (mat, pat, 50 coups, triple
répétition, matériel insuffisant, temps) est constatée par le serveur ;
l'annulation est réservée aux parties locales, et contre l'ordinateur elle
retire aussi sa réponse. L'ordinateur joue dans la même requête que le coup du
joueur ; le niveau maître reste sous 10 s par coup.

**Code :** `src/Game/` (`GameService`, `Game`, `ComputerPlayers`), `src/Chess/`
(règles, IA), `api/games.php` ; `public/js/views/local.js` (`playNow` pour « Jouer
maintenant »), `public/js/views/play.js` (accueil).

**Détail :** [Parties](parties.md).

## UC2 — Jouer en ligne

**Acteur :** invité ou joueur inscrit. **Vues :** « Jouer » → « Avec un ami, à distance »
(`#/jouer/en-ligne`), puis la page de la partie (`#/partie/<id>`).

Un joueur crée un défi (cadence, couleur ou tirage au sort ; la variante sous
« Plus de réglages ») et envoie son lien, par WhatsApp ou en le copiant. L'attente
dit quand la pendule partira et propose l'alerte « à ton tour ». Le défi apparaît
aussi dans « Défis ouverts ». Tant que personne ne l'a rejoint, son auteur peut
l'annuler. Un autre le rejoint et la partie commence. Chacun joue à
son tour, peut proposer la nulle, l'accepter ou abandonner. La pendule tourne
pour le camp au trait ; à zéro, la partie est perdue au temps. La partie finie,
chacun peut proposer une revanche aux couleurs inversées, retirer sa proposition
ou accepter celle de l'autre, sans quitter la page.

**Pourquoi :** c'est la fonction centrale d'un club en ligne. Deux personnes
sur deux machines doivent voir la même partie et ne pas pouvoir tricher.

**Garanties du serveur :** un coup n'est accepté que du joueur au trait et
seulement s'il porte sur la position attendue (`ply`) : une requête en retard
reçoit 409 « La partie a avancé : recharge-la. » au lieu d'écraser l'état.
Chaque écriture verrouille la partie en base, donc deux coups simultanés ne se
mélangent pas. La pendule est calculée à partir de l'heure du serveur ; la chute
du drapeau est constatée à la première lecture qui suit, même si le joueur fautif
a fermé sa page.

**Application installable et alerte « à ton tour » :** le site se propose à
l'installation (`manifest.webmanifest`, `sw.js`) après une partie finie ou un problème résolu, jamais à
l'arrivée. L'alerte du menu
« Plus », proposée aussi pendant l'attente d'un défi (compte ou invité), active une notification quand l'adversaire a
joué, ou rejoint le défi, et que l'onglet est masqué ; elle ne prévient que pour la partie ouverte, tant que l'onglet ou
l'application reste ouvert (pas de serveur de notifications). Détail :
[Pages publiques](pages-publiques.md#application-installable).

**Code :** `src/Game/`, `api/games.php` ; `public/js/views/play.js` (salon
d'attente), `public/js/views/online.js`, `public/js/core/pwa.js`,
`public/js/core/install.js`.

**Détail :** [Parties](parties.md).

## UC3 — Regarder une partie

**Acteur :** tout le monde, même sans compte. **Vue :** « Club » → « Parties en
cours » (`#/regarder`), puis la page de la partie.

**Pourquoi :** suivre les parties des autres fait vivre le club et sert
d'apprentissage. La lecture est publique ; seules les écritures demandent un
compte.

Une partie terminée se revoit coup par coup (⏮ ◀ ▶ ⏭, flèches du clavier ou
clic sur un coup de la feuille). Un joueur connecté retrouve ses parties en
ligne terminées dans « Mes parties terminées », sous les parties en cours.

**Garanties du serveur :** le spectateur reçoit le même état que les joueurs,
sans coups légaux à jouer (`yourColor` vide) : il ne peut pas jouer. Les
positions de la relecture sont calculées par le serveur. L'historique complet
n'est servi qu'à son joueur ; le profil d'un joueur montre à tous ses dix
dernières parties en ligne terminées, chacune déjà publique.

**Le profil d'un joueur** (`#/joueur/<id>`) s'ouvre depuis le classement ou
depuis le nom d'un adversaire : Elo, courbe, bilan, dernières parties, sans
compte. « Le défier » mène à la création d'un défi au nom du joueur, puis
propose de lui envoyer le lien en message privé ; le défi lui-même reste
ouvert à tous, comme les autres. « Lui écrire » ouvre la conversation.

**Détail :** [Parties](parties.md).

## UC4 — Discuter en salon

**Acteur :** invité ou joueur inscrit (lecture ouverte à tous). **Vue :**
« Club » → « Salons » (`#/club/salons`).

Plusieurs salons thématiques (« Général », « Débutants », « Analyses »…), leur
liste, un badge de messages non lus sur la rubrique et sur l'onglet Club.

**Pourquoi :** un fil unique mélange tous les sujets ; des salons par thème
gardent les échanges lisibles et permettent d'en archiver un sans perdre son
historique.

**Garanties du serveur :** message de 1 à 500 caractères ; pas d'écriture dans
un salon archivé ; « Général » ne peut être ni archivé ni supprimé ; les 80
derniers messages sont servis ; un compte envoie au plus 8 messages en 20
secondes, salons, messages privés et commentaires confondus.

**Code :** `src/Chat/RoomService`, `api/rooms.php` ; `public/js/views/salon.js`.

**Détail :** [Discussions](discussions.md).

## UC5 — Échanger en privé

**Acteur :** invité ou joueur inscrit. **Vue :** « Club » → « Messages »
(`#/club/messages/<pseudo>`).

**Pourquoi :** fixer une partie, discuter d'une analyse ou d'un tournoi avec une
seule personne, sans encombrer les salons.

**Garanties du serveur :** une conversation n'est lisible que par ses deux
participants ; on ne s'écrit pas à soi-même ; un compte suspendu ne lit ni
n'envoie de message privé ; le serveur tient les non-lus. Les messages ne sont
pas chiffrés, et la vue le dit.

**Code :** `src/Chat/DirectMessageService`, `api/direct-messages.php` ;
`public/js/views/messages.js`.

**Détail :** [Discussions](discussions.md).

## UC6 — Commenter une partie

**Acteur :** invité ou joueur inscrit (lecture ouverte à tous). **Vue :**
page de la partie → « Commentaires en direct ».

**Pourquoi :** joueurs et spectateurs réagissent à la partie à côté de
l'échiquier, sans aller dans un salon.

**Garanties du serveur :** on ne commente qu'une partie en ligne qui existe (404
sinon) ; les commentaires disparaissent avec la partie.

**Code :** `src/Chat/GameCommentService`, `api/game-comments.php`.

**Détail :** [Discussions](discussions.md).

## UC7 — Participer à un tournoi

**Acteur :** joueur inscrit. **Vue :** « Tournois ».

Le joueur s'inscrit (ou se désinscrit) tant que les inscriptions sont ouvertes.
Une fois le tournoi lancé, il voit la grille, le classement et un bouton « Jouer
ma partie (ronde N) » qui ouvre sa partie en ligne. À la fin de la partie, le
résultat apparaît dans le classement sans intervention de l'administrateur.

**Pourquoi :** le tournoi est l'activité principale d'un club. Le report automatique
supprime la saisie manuelle des résultats, source d'oublis et d'erreurs.

**Garanties du serveur :** un invité ne s'inscrit pas (un tournoi a besoin
d'identités durables) ; chaque rencontre a sa propre partie en ligne, dont la
pendule ne part qu'au premier coup des Blancs, car les joueurs ne sont pas
forcément en ligne au lancement de la ronde ; le résultat d'une partie terminée
s'inscrit sur l'appariement dans la même transaction que la fin de partie.

**Code :** `src/Tournament/`, lien avec les parties par
`src/Infra/Link/GameTournamentServices`, `api/tournaments.php` ;
`public/js/views/tournaments.js`.

**Détail :** [Tournois](tournois.md).

## UC8 — Organiser un tournoi

**Acteur :** administrateur. **Vue :** menu du compte → « Administration »
(`#/admin`) → « Tournois ».

Créer un tournoi (nom, description, format, cadence, nombre de rondes en suisse),
ouvrir ou fermer les inscriptions, lancer, saisir ou corriger un résultat de la
ronde en cours, passer à la ronde suivante, clore, supprimer.

**Pourquoi :** trois formats couvrent les besoins d'un club. Le round-robin
(toutes rondes) convient à un petit groupe où chacun rencontre tout le monde.
L'élimination directe départage vite un grand nombre de joueurs. Le système
suisse classe beaucoup de joueurs en peu de rondes, sans éliminer personne.

**Garanties du serveur :** pas de lancement sans deux inscrits ; un seul tournoi
en cours à la fois ; pas de ronde suivante tant que des résultats manquent ; en
élimination, un nul doit être départagé ; en suisse, deux joueurs ne se
rencontrent qu'une fois ; seuls les résultats de la ronde en cours se corrigent
à la main. Chaque action est journalisée.

**Code :** `src/Tournament/` (`RoundRobin`, `Elimination`, `Swiss`,
`Standings`, `TournamentService`) ; `public/js/views/admin-tournaments.js`.

**Détail :** [Tournois](tournois.md).

## UC9 — Entrer sur le site

**Acteur :** visiteur. **Fenêtre :** connexion et inscription (bouton
« Connexion » de la barre), ou « Jouer maintenant » sur l'accueil, qui crée un
compte d'invité et lance une partie. Connecté, son
avatar ouvre le menu du compte : « Mon profil » (`#/profil` : Elo et courbe,
bilan, série du problème du jour, leçons, dernières parties, présentation),
« Créer un compte » pour un invité, « Déconnexion ». La fenêtre s'ouvre aussi quand une
action demande un compte (relever un défi, garder sa série, ouvrir une leçon) :
elle dit pourquoi, et l'action reprend une fois le compte ouvert.

S'inscrire (pseudo, e-mail, mot de passe), se connecter par pseudo ou e-mail,
continuer avec Google (un pseudo suffit alors pour créer le compte), continuer
sans compte (en invité), se déconnecter. Un mot de passe oublié se
remplace par un lien reçu par e-mail. La session survit au rechargement de la
page. Le nombre de joueurs en ligne, dans la barre, mène à la liste « Club »
→ « Joueurs en ligne ».

**Pourquoi :** le compte porte l'identité de jeu, les statistiques et les droits.
L'invité permet de jouer tout de suite, sans formulaire.

**Garanties du serveur :** mots de passe hachés (`password_hash`), jamais
renvoyés ; même réponse pour un compte inconnu et un mauvais mot de passe, avec
le même temps de calcul ; après 5 échecs sur un compte ou 20 depuis une adresse
en 15 minutes, la connexion est refusée (429) même avec le bon mot de passe,
pour arrêter les essais en série ; l'identifiant de session change à la
connexion. Le lien « mot de passe oublié » sert une fois, pendant une heure, et ne
dit jamais si un compte existe ; le changement ferme les autres sessions. Les
statistiques (victoires, défaites, nulles) se calculent à partir
des parties en ligne terminées : elles ne peuvent pas être falsifiées, et la
purge des parties terminées les conserve.

**Code :** `src/User/` (`AuthService`, `PasswordResetService`, `PresenceService`), `api/auth.php` ;
`public/js/core/auth.js`, `public/js/core/intent.js`,
`public/js/core/presence.js`.

**Détail :** [Utilisateurs](utilisateurs.md).

## UC10 — Administrer le club

**Acteur :** administrateur. **Vue :** menu du compte → « Administration »
(`#/admin`).

- Tableau de bord : comptes, joueurs en ligne, défis ouverts, parties en cours
  et terminées, messages de salons.
- Comptes : suspendre, réactiver, promouvoir, rétrograder, supprimer.
- Parties : voir, clore (décision administrative), supprimer.
- Salons : créer, renommer, réordonner, archiver, supprimer ; modérer les
  messages d'un salon ou le vider.
- Maintenance : purger les parties terminées (les statistiques des joueurs
  sont conservées), purger les invités inactifs depuis 30 jours.
- Journal : chaque action ci-dessus, avec son auteur et sa date.
- Premier administrateur : le premier compte inscrit l'est d'office ; « Devenir
  administrateur » ne fonctionne que s'il n'en existe aucun.

**Pourquoi :** un club ouvert attire des abus ; l'administrateur doit pouvoir
agir vite, et le club doit pouvoir savoir qui a fait quoi. Les purges gardent la
base à une taille raisonnable sur un hébergement modeste.

**Garanties du serveur :** chaque action vérifie le rôle côté serveur
(`Access::admin()`) et s'écrit au journal dans la même transaction que la
modification : une action sans trace est impossible. On ne peut ni se suspendre,
ni se supprimer soi-même, ni rétrograder le dernier administrateur, ni
promouvoir un invité.

**Code :** les écritures restent dans leur module (`Game`, `Chat`,
`Tournament`, `User`) ; `src/Admin/` lit le journal et les compteurs
(`api/admin.php`) ; `public/js/views/admin*.js`.

**Détail :** [Administration](administration.md).

---

← [Sommaire](README.md) · [Sommaire](README.md) · [Organisation du code](organisation-du-code.md) →

## UC11 — Suivre une leçon de l'Académie

**Acteur :** joueur inscrit ; un visiteur lit le catalogue et la première étape. **Vue :** « Apprendre ».

La page présente une leçon à commencer ou à reprendre, puis trois listes (cours,
parties de maîtres, pièges d'ouverture), avec le nombre de leçons terminées. Le
joueur choisit une leçon et la suit étape par étape. Un visiteur voit les mêmes
listes et lit la première étape de chaque leçon ; la suite lui demande un compte
gratuit, puis la leçon s'ouvre.
Aux questions, le joueur joue le coup qu'il pense être le bon ; il peut
demander un indice, puis la solution après trois essais. Il reprend une leçon
là où il l'a laissée, et son profil indique combien de leçons il a
terminées.

**Pourquoi :** jouer seul ne montre pas à un débutant ce qu'il a manqué. Une
leçon guidée lui fait trouver les coups clés lui-même, et la progression
enregistrée dit ce qu'il a déjà vu.

**Garanties du serveur :** les leçons restent en base, jamais servies telles
quelles ; la réponse attendue n'est jamais envoyée avant d'être trouvée ou
demandée ; on ne saute pas une question sans y répondre ou sans avoir épuisé
trois essais ; la progression est liée au compte et disparaît avec lui. Un
invité lit le catalogue et la première étape mais ne suit pas de leçon, faute d'identité durable.

**Code :** `src/Academy/`, `api/academy.php` ; `public/js/views/academy.js`.

**Détail :** [Académie](academie.md).

## UC12 — Écrire une leçon de l'Académie

**Acteur :** administrateur. **Vue :** menu du compte → « Administration »
(`#/admin`) → « Leçons de l'Académie ».

L'administrateur crée une leçon, lui donne un titre, un genre, un résumé et
une position de départ, puis écrit ses étapes : un texte, les coups joués au
début de l'étape et, pour une question, les coups acceptés, un indice et la
réponse de l'adversaire. Un petit échiquier sous chaque étape montre la
position atteinte. La leçon naît en brouillon : il la teste comme un membre,
puis la publie. Il range les leçons d'un genre avec ↑ et ↓, repasse une leçon
en brouillon pour la retirer de l'Académie, et ne supprime qu'un brouillon.

**Pourquoi :** le nombre de leçons va beaucoup grandir ; les ranger toutes en
base et les écrire sur le site évite de passer par des fichiers et un outil en
ligne de commande.

**Garanties du serveur :** chaque enregistrement rejoue la leçon coup par
coup, brouillon compris : un coup illégal ou un coup noté à l'anglaise dans un
texte est refusé en nommant l'étape ; un mat oublié dans les coups acceptés est
signalé. Un brouillon n'est visible que des administrateurs. Modifier une
leçon publiée garde la progression des membres, ramenée au besoin à la
dernière étape. Chaque création, modification, publication et suppression va
au journal d'administration.

**Code :** `src/Academy/` (`LessonEditor`, `LessonForm`, `LessonCheck`,
`MoveText`), `src/Infra/Academy/PdoLessons.php`, `api/academy.php` ;
`public/js/views/admin-lessons.js`.

**Détail :** [Académie](academie.md#éditeur-des-leçons).

## UC13 — Contacter l'équipe du club

**Acteur :** tout visiteur, avec ou sans compte. **Vue :** lien « Contact » du
pied de page, ou de la fin de la FAQ (`#/contact`).

Le visiteur indique son nom, son adresse e-mail, un sujet et son message. Un
membre inscrit trouve son pseudo et son adresse déjà remplis. Le message part
par e-mail vers `contact@le-cercle.space` ; la réponse de l'équipe arrive à
l'adresse indiquée.

**Pourquoi :** donner un moyen d'écrire au club sans créer de compte ni
chercher une adresse.

**Garanties du serveur :** champs validés et ramenés à des en-têtes sûrs ;
5 messages par heure et par connexion, 60 pour tout le site ; un robot qui
remplit le champ piège reçoit une réponse normale sans que rien ne parte. Rien
n'est gardé en base.

**Code :** `src/Contact/`, `src/Infra/Mail/MailContactSender.php`,
`api/contact.php` ; `public/js/views/contact.js`.

**Détail :** [Contact](contact.md).

## UC14 — Résoudre le problème du jour

**Acteur :** tout visiteur ; la série est réservée aux comptes inscrits. **Vue :** l'accueil, où
l'échiquier du problème se joue directement, et `#/probleme`, en grand.

Chaque jour (UTC) un problème est proposé : une position où le camp au trait mate en 2 coups. Le joueur joue son coup ;
si le mat est forcé, l'adversaire répond et il cherche le mat, sinon il recommence. « Voir la solution » affiche la
ligne sans compter comme une résolution. Un problème commencé sur l'accueil se finit sur sa page. La semaine montre les
jours résolus de la série en cours ; un compte inscrit lit aussi sa longueur et sa meilleure série, et l'accueil lui
rappelle la série à garder. Sans compte, « Garder ma série » ouvre l'inscription, puis le jour compte.

**Pourquoi :** une raison de revenir chaque jour, utile aussi à celui qui n'a personne contre qui jouer.

**Garanties du serveur :** la solution n'est stockée nulle part : le solveur la déduit des règles, et le catalogue
vérifié ne contient que des positions à coup clé unique. La position du jour ne contient pas la solution. Une
résolution compte une fois par jour ; un invité, un visiteur ou un compte suspendu peut chercher mais n'enregistre rien.

**Code :** `src/Puzzle/`, `src/Infra/Puzzle/`, `api/puzzles.php` ; `public/js/views/puzzle.js`,
`public/js/core/streak.js`.

Hors de l'application, `/probleme` montre la même position à tout visiteur, avec la solution de la veille ; celle du jour
n'y paraît que le lendemain.

**Détail :** [Problème du jour](probleme-du-jour.md).

## UC15 — Analyser une partie terminée

**Acteur :** tout visiteur lit une analyse déjà faite ; un compte actif la demande. **Vue :** page de la partie
(`#/partie/<id>`), carte « Analyse » ; bouton « Analyser la partie » à la fin d'une partie contre l'ordinateur, qui
lance l'analyse d'un compte inscrit. Un invité ou un visiteur voit d'abord un aperçu sur un exemple, puis la création de
compte ; sa partie contre l'ordinateur reste au compte invité, et la page le dit.

Le bouton lance le calcul. La feuille de partie montre alors les coups annotés `?!`, `?` et `??`, et la courbe de
l'avantage mène à n'importe quel coup. Coup, courbe et échiquier se lisent ensemble : le coup choisi porte son signe sur
l'échiquier, une flèche verte montre le meilleur coup, la note dit ce qu'il a coûté. « Coup annoté précédent » et
« Suivant » parcourent les fautes ; le bilan de chaque camp ferme la carte.

**Pourquoi :** comprendre où une partie a basculé sans quitter le club ni sortir la partie.

**Garanties du serveur :** parties terminées de 80 demi-coups au plus ; calcul réservé aux comptes actifs, 6 par 10 minutes ;
un seul calcul par partie, relu ensuite sans coût ; une partie contre l'ordinateur ne s'analyse que par son propriétaire.

**Code :** `src/Chess/Ai/GameAnalyzer.php`, `src/Game/GameAnalysisService.php`, `src/Infra/Analysis/`, `api/analysis.php` ;
`public/js/core/analysis.js`, `public/js/core/curve.js`, `public/js/core/server-board.js`, `public/js/views/online.js`.

**Détail :** [Parties](parties.md#analyse-de-partie-apianalysisphp).

## UC16 — Jouer aux échecs960

**Acteur :** un compte actif. **Vue :** « Jouer » : sélecteur « Variante » du défi en ligne et des options contre l'ordinateur.

Les pièces de la première rangée sont placées au hasard (960 positions possibles), les deux camps pareils ; on roque avec
le roi vers sa tour (ou vers sa case d'arrivée). Les défis et les listes indiquent « Échecs960 ».

**Pourquoi :** renouveler le jeu sans théorie d'ouverture à connaître.

**Garanties du serveur :** position tirée et gardée par le serveur ; roque jugé par le moteur (perft de référence) ;
l'ordinateur joue la variante ; PGN avec position de départ ; refusée en partie à deux sur un écran.

**Code :** `src/Chess/Position.php`, `src/Chess/MoveGenerator.php`, `src/Game/GameService.php`, `sql/migrations/709-echecs960.sql` ;
`public/js/views/play.js`, `public/js/views/local.js`.

**Détail :** [Échecs](echecs.md#échecs960-fischer), [Parties](parties.md#échecs960).
