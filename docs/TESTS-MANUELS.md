# Le Cercle — plan de test manuel

Vérifie l'application servie (Docker ou WampServer) dans un vrai navigateur.

Les tests automatiques couvrent déjà une partie de ce plan : tests PHP
(`composer test`, `composer test:integration`), contrôle HTTP
(`tests/http/smoke.sh`) et test de fumée navigateur (`tests/front/smoke.sh` :
inscription, invité, partie contre l'ordinateur avec annulation, partie entre
deux sessions avec nulle, message privé, report automatique d'un résultat de
tournoi). Ce plan sert pour le reste et avant une livraison.

## 0. Mise en place

1. Installer l'application comme l'indique le `README.md` (Docker :
   `http://localhost:8080/` ; WampServer : hôte virtuel dont la racine est
   `public/`).
2. Partir d'une base neuve, puis créer les tables :
   ```
   php bin/migrate.php
   ```
   Attendu : une ligne « Appliquée : … » par migration ; un second appel répond
   « Base à jour. ».
3. Prévoir deux navigateurs distincts (ou un normal et une fenêtre privée) :
   deux sessions PHP indépendantes, appelées **Alice** et **Bob** ci-dessous.

**Critère transverse.** Dans l'onglet réseau (F12), chaque appel est un
`POST api/<ressource>.php` (`auth`, `games`, `rooms`, `direct-messages`,
`game-comments`, `tournaments`, `admin`). Un refus montre le message du serveur
tel quel. Aucune réponse 500.

---

## 1. Comptes

1. **Connexion** (en haut à droite) → **Créer un compte** : créer le premier
   compte (Alice).
   - Attendu : connectée ; en haut à droite, son avatar (initiales) et son
     pseudo ; le menu du compte montre « ADMIN » et **Administration**.
   - Attendu : l'accueil dit « Bon retour, Alice ».
2. Recharger la page (F5).
   - Attendu : toujours connectée.
3. Menu du compte → **Déconnexion**, puis F5.
   - Attendu : déconnectée, retour à l'accueil ; le bouton **Connexion** et
     « Club d'échecs en ligne, gratuit » reviennent.
4. Créer Bob dans le second navigateur.
   - Attendu : utilisateur normal, pas d'**Administration** dans le menu du
     compte.
5. Recréer le pseudo `Alice` (casse quelconque).
   - Attendu : « Ce pseudo est déjà pris. »
6. Réutiliser l'e-mail d'Alice.
   - Attendu : « Un compte existe déjà avec cet e-mail. »
7. Se connecter avec un mauvais mot de passe.
   - Attendu : « Identifiant ou mot de passe incorrect. »
8. **Limitation des tentatives.** Cinq mauvais mots de passe sur le compte de
   Bob, puis le bon, par le pseudo ou par l'e-mail.
   - Attendu : « Trop de tentatives de connexion. Réessaie dans quelques
     minutes. » (HTTP 429), même avec le bon mot de passe.
   - Attendu : 15 minutes plus tard, la connexion réussit.
   - **Connexion** → **Mot de passe oublié ?**, avec le pseudo de Bob puis avec un
     pseudo inconnu : la même phrase dans les deux cas. Sans service d'envoi
     (WampServer), « Ce site n'envoie pas d'e-mail. » dans les deux cas.
   - Avec un service d'envoi, ouvrir le lien reçu : « Choisis un nouveau mot de
     passe. », puis Bob est connecté, et ses autres navigateurs ne le sont plus. Le
     même lien, rouvert : « Ce lien ne marche plus ».
9. Fenêtre privée : **Jouer maintenant**, sur l'accueil ; puis, dans une autre
   fenêtre privée, **Connexion** → **Continuer sans compte** sans pseudo.
   - Attendu : la première ouvre aussitôt une partie contre l'ordinateur (débutant,
     Blancs, sans pendule), sans aucune fenêtre ; de retour sur l'accueil, la
     position et **Reprendre la partie** remplacent **Jouer maintenant**.
   - Attendu : connecté sous `Invite_` suivi de 8 caractères hexadécimaux.
   - Attendu : F5 garde la session.
   - Attendu : le menu du compte dit « Invité » et propose **Créer un compte**.
   - Attendu : dans une fenêtre privée, **Rejoindre** un défi de la liste ouvre
     la connexion, qui nomme son auteur ; **Continuer sans compte** lance la
     partie. Résoudre le problème du jour puis **Garder ma série** : le compte
     créé, la série vaut 1 jour. Fermer la fenêtre avant de se connecter
     n'enchaîne rien ensuite.
   - Attendu : le lien d'un défi (**Copier le lien**) ouvert sans compte montre
     « … t'attend » et **Relever le défi**, qui lance la partie en un clic.
10. Dans l'onglet réseau, la réponse de `me` ou de `login` ne contient aucune
    empreinte de mot de passe (`$2y$…`).
11. Menu du compte : l'ouvrir à la souris, puis au clavier (Tab, Entrée).
    - Attendu : Échap le referme et rend le focus à l'avatar ; un clic
      ailleurs, un choix ou un changement de page le referment aussi.
12. Le nombre de joueurs en ligne, à côté du compte.
    - Attendu : il suit les connexions (25 s au plus) et mène à **Club** →
      **Joueurs en ligne**.

## 2. Jeu local et contre l'ordinateur

1. Fenêtre privée, sans compte : **Jouer** → **Contre l'ordinateur**.
   - Attendu : la partie est prête, « À toi : tu as les Blancs », et « Tu joues sans
     compte ». La ligne des réglages dit « Débutant · Blancs · sans pendule ».
   - Fenêtre privée neuve, à l'adresse `#/jouer/ordinateur` : **Commencer la partie**
     crée l'invité et lance la partie.
2. Téléphone (390 × 844) : même page.
   - Attendu : l'échiquier entier, les deux joueurs et la ligne des réglages sont
     visibles sans défiler ; **Réglages** ouvre une feuille en bas de l'écran, que
     Échap, la croix ou un appui au-dessus referment.
3. Connecté : **Jouer** → **À deux, sur cet écran**, **Réglages**, cadence **3+2**
   (blitz), puis **Lancer une nouvelle partie**.
   - Attendu : seuls les coups légaux sont proposés (pastilles) ; le roque, la
     prise en passant et la promotion (choix de la pièce) fonctionnent.
   - Attendu : la pendule du camp au trait décompte.
   - **Annuler le coup** : le dernier coup disparaît.
   - **Réglages** → **Plus de réglages** → **Retourner l'échiquier** : l'échiquier, les
     coordonnées et les deux joueurs s'inversent.
4. Contre l'ordinateur, partie commencée : **Réglages** → **Club**, puis **Continuer celle-ci**.
   - Attendu : la partie continue, au niveau d'avant.
   - **Réglages** → **Lancer une nouvelle partie** : elle commence au niveau Club.
5. Jouer un coup.
   - Attendu : « L'ordinateur réfléchit… », puis l'ordinateur répond.
   - Attendu : **Annuler mon coup** retire le coup de l'ordinateur et le tien.
   - **Abandonner**, puis confirmer.
   - Attendu : la partie se termine « par abandon », défaite du joueur ; le
     bouton n'existe pas **À deux** ; le classement ne bouge pas.
   - **Réglages** → **Ta couleur** → **Noirs**, puis lancer la partie.
   - Attendu : l'ordinateur joue le premier coup, l'échiquier est retourné (Noirs
     en bas), « Ordinateur » est en haut ; **Annuler mon coup** retire ton coup et la
     réponse, jamais l'ouverture. **Au hasard** tire une couleur.
6. Recharger la page ; puis **Jouer** → **À deux, sur cet écran**, et retour à
   **Contre l'ordinateur**.
   - Attendu : chaque page reprend sa dernière partie, là où elle en était.
   - Attendu : sur **Jouer**, l'une est mise en avant, l'autre est dans « Tes autres
     parties en cours ».
7. **Réglages** → **Plus de réglages** → **Exporter le PGN**.
   - Attendu : un fichier `.pgn` se télécharge, avec les coups en notation
     algébrique.
8. Partie en **3+2** : jouer un coup, puis laisser tomber la pendule.
   - Attendu : à 0, la partie se termine au temps.
9. **Au clavier** : ouvrir **Réglages**, puis Tab jusqu'au niveau et à la cadence.
   - Attendu : un anneau entoure les tuiles ; les flèches changent la valeur et
     la tuile active suit ; Échap referme et rend le focus à **Réglages**.
   - Attendu : après un rechargement (étape 6), les tuiles actives sont celles
     de la partie reprise.
10. Contre l'ordinateur, finir une partie (abandon impossible : laisser tomber
    la pendule en **5**, ou se faire mater).
    - Attendu : aucune fenêtre ne recouvre l'échiquier. Le panneau dit « Partie
      terminée » et « … Tu gagnes ! » ou « … L'ordinateur gagne. » ; **Nouvelle
      partie** (bouton principal, qui a le focus : Entrée relance) et **Analyser
      la partie** suivent. Sur un téléphone, ces boutons sont à l'écran sans
      défiler.
    - Attendu : **Nouvelle partie** lance une partie avec les réglages choisis.
    - Attendu, en invité : « L'analyse demande un compte gratuit : tu verras
      d'abord un aperçu. » ; **Analyser la partie** ouvre la page de la partie
      sur un exemple, dit que cette partie reste au compte invité et propose
      **Créer mon compte gratuit**, **J'ai déjà un compte** et **Rejouer sans
      compte**. Le compte créé, une partie neuve commence.
    - Attendu, avec un compte : **Analyser la partie** lance l'analyse aussitôt.

## 3. Partie en ligne

1. **Alice** : **Jouer** → **Avec un ami, à distance** → cadence **5 min** (blitz) →
   **Créer le défi**.
   - Attendu : « En attente de ton ami… », « Envoie le lien à ton ami. », le lien, **WhatsApp** (ouvre une
     conversation avec le lien) et **Copier le lien** (« Lien copié ») ; « La pendule part dès que ton ami
     rejoint la partie. » ; l'interrupteur **Me prévenir quand il joue**, le même que dans le menu **Plus**.
   - Attendu : à 390 px, tout cela est au-dessus de l'échiquier.
   - **Annuler le défi** puis confirmer : retour à **Jouer en ligne**, le défi
     a disparu des « Défis ouverts ». Recréer un défi pour la suite.
   - Dans « Défis ouverts », son propre défi porte aussi **✕ Annuler** ; celui
     des autres porte seulement **Rejoindre**.
   - En haut de **Jouer** : « Ton défi attend un adversaire. », avec **Ouvrir le défi**.
2. **Bob** : **Jouer** → **Avec un ami, à distance** : la partie apparaît dans « Défis
   ouverts » → **Rejoindre**.
   - Attendu : les deux écrans passent en partie en cours en quelques secondes
     (rafraîchissement toutes les 2,5 s).
3. Jouer quelques coups chacun son tour.
   - Attendu : chaque coup apparaît chez l'adversaire en 3 s au plus ; seul le
     joueur au trait peut jouer (« à toi ! »).
   - Attendu : les pendules des deux écrans concordent à une seconde près.
4. **Alice** : **½ Proposer nulle**.
   - Attendu chez Alice : « Proposition de nulle envoyée… ».
   - Attendu chez Bob : bouton **Accepter ½-½**.
   - Attendu après acceptation : « Partie nulle », résultat ½-½ des deux côtés.
5. Nouvelle partie, puis **⚐ Abandonner** (confirmation).
   - Attendu : la partie est perdue pour celui qui abandonne, chez les deux
     joueurs.
6. Un troisième compte : **Club** → **Parties en cours** → **Regarder**.
   - Attendu : l'échiquier suit la partie ; « mode spectateur » ; aucun coup
     possible.
7. **Commentaires en direct** : chacun écrit un message sous la partie.
   - Attendu : les autres le voient en 3 s au plus.
8. Partie en 3+2 : laisser tomber la pendule d'un joueur.
   - Attendu : fin au temps, des deux côtés, sans action de l'adversaire.
9. Après quelques parties terminées, menu du compte → **Mon profil**.
   - Attendu : victoires, défaites et nulles comptent les parties en ligne
     terminées seulement (pas les parties locales ni contre l'ordinateur).
   - Attendu : la barre empilée a des segments proportionnels aux trois
     compteurs ; elle n'apparaît pas pour un invité ni sans connexion.
   - Attendu : « Dernières parties » liste les dix dernières, avec un lien vers chacune et vers le profil de l'adversaire.
10. Partie terminée : utiliser ⏮ ◀ ▶ ⏭, les flèches ← → du clavier, puis
    cliquer sur un coup de la feuille de partie.
    - Attendu : l'échiquier, les pièces prises et les pendules montrent la
      position après le coup choisi ; « Coup n (Blancs/Noirs) · k/N » suit.
11. **Club** → **Parties en cours** → **Mes parties terminées** (connecté) : une ligne par partie
    en ligne terminée, la plus récente en haut ; **↺ Revoir** ouvre la
    relecture. Au-delà de 20 parties, **Parties plus anciennes** ajoute la
    page suivante.
    - Attendu : Victoire, Défaite ou Nulle vu du joueur connecté ; la carte
      n'apparaît pas sans connexion.
12. Pendant une partie en ligne, ouvrir l'onglet **Réseau** des outils du
    navigateur et attendre sans jouer.
    - Attendu : les relectures de `games.php` et `game-comments.php` répondent
      `{"ok":true,"unchanged":true}` ; dès qu'un coup est joué ou un
      commentaire envoyé, la réponse suivante est entière et l'affichage suit.
13. Se connecter ou se déconnecter en regardant une partie.
    - Attendu : le « mode spectateur » ou la couleur jouée se met à jour à la
      relecture suivante, sans attendre un coup.

## 3 bis. Revanche

1. Deux comptes jouent une partie en ligne ; l'un abandonne.
   - Attendu : les deux joueurs voient **Proposer une revanche**, bouton principal, avec la cadence et la couleur à
     venir (pas les spectateurs). **Analyser la partie** vient ensuite, sans couleur pleine.
2. **Alice** clique **Proposer une revanche**.
   - Attendu : elle reste sur la partie finie, « Revanche proposée à Bob. » et **Retirer la proposition**. La revanche
     n'est pas dans la liste « Défis ouverts ».
3. **Bob**, sur la partie terminée (3 s au plus) : « Alice te propose une revanche. », **Accepter la revanche**.
   - Attendu : un clic lance la partie, couleurs inversées, et mène aussi Alice à la nouvelle partie (3 s au plus) ; un
     troisième compte ne peut pas la rejoindre.
   - Alice retire sa proposition avant l'accord : l'encadré disparaît des deux côtés.

### 3 ter. Courbe Elo

1. Deux comptes **inscrits** (pas invités), sans partie classée : **Mon profil**.
   - Attendu : « 1200 Elo de départ », « Ta courbe commence avec ta première partie en ligne contre un inscrit. » et
     le bouton **Défier un ami**.
2. Jouer trois parties en ligne entre eux (abandon suffit), en alternant le gagnant ; rouvrir **Mon profil**.
   - Attendu : l'Elo en grand, « +14 à la dernière partie » (ou « −14 »), une courbe de 4 points (départ + 3 parties) ;
     survoler un point : « 1216 (+16) · date ».
3. Une partie contre l'ordinateur ou avec un invité ne change pas la courbe.
4. **Club** → **Classement**, puis cliquer sur l'autre joueur (sans compte aussi).
   - Attendu : son profil (`#/joueur/<id>`) : Elo, courbe, bilan, dernières parties ; ni son e-mail, ni sa série.
   - **Le défier** → « Défie X. » → **Créer le défi** → **L'envoyer à X en message privé** : X reçoit le lien, qui
     ouvre le défi dans l'application.

### 3 quater. Problème du jour

1. Sans compte, ouvrir l'accueil et descendre au **Problème du jour**.
   - Attendu : « Les Blancs (ou Noirs) jouent et font mat en 2. », échiquier orienté pour le camp qui joue, semaine vide
     avec aujourd'hui encadré ; « Avec un compte gratuit, chaque jour résolu s'ajoute à ta série. »
2. Jouer un coup qui ne force pas le mat, sur l'accueil même.
   - Attendu : « Pas tout à fait… », une croix sur la case d'arrivée et retour à la position de départ.
   - Jouer le coup clé puis **Ouvrir le problème en grand** : la page reprend là où l'accueil en était.
3. **Voir la solution**, puis jouer le coup clé.
   - Attendu : la solution s'affiche en notation française (Cf3, Dxh7#) ; le coup clé est suivi de la réponse de
     l'adversaire, puis le mat affiche « Résolu ! Mat en 2. » et **Garder ma série**.
4. **Garder ma série**, créer un compte : « Ta série commence. », « 1 jour de série », aujourd'hui coché. Recharger :
   « Tu l'as déjà résolu aujourd'hui. » L'accueil dit la même chose.
5. Le lendemain (ou en avançant l'horloge), un autre problème s'affiche ; le résoudre donne 2 jours. Sauter un jour
   remet la série en cours à 0 mais garde la meilleure.
6. Ouvrir `/probleme`, puis `/en/puzzle`, déconnecté.
   - Attendu : la position du jour sans la solution, celle de la veille résolue (coups dans la notation de la langue, position
     du mat), puis **Chercher le mat** ouvre le problème dans l'application. Sous la méthode, un lien mène à l'article des
     dix mats en 2 coups : ceux où les Noirs jouent ont l'échiquier de leur côté, et aucune solution n'est visible avant la fin.
7. Bloquer `/api/` dans les outils du navigateur et recharger l'accueil.
   - Attendu : ni échiquier vide ni message d'erreur au problème du jour ; un lien mène à `/probleme`.

### 3 quinquies. Analyse de partie

1. Terminer une partie (en ligne, ou contre l'ordinateur puis **Analyser la partie**) : la page de la partie montre une
   carte « Analyse ».
   - Sans compte : un aperçu sur un exemple et la création de compte. Plus de 80 demi-coups : « Analyse indisponible… ».
2. **Analyser la partie** : « Analyse en cours… » et une barre de progression, puis la courbe, le bilan par camp et les
   annotations (`?!`, `?`, `??`) de la feuille de partie.
3. Cliquer n'importe où sur la courbe : la relecture saute au coup le plus proche. Sur un coup annoté, l'échiquier porte le
   signe sur la case d'arrivée et une flèche verte vers le meilleur coup ; la note dit « Perte de n pions ».
   **Coup annoté précédent** et **Suivant** passent d'une faute à l'autre et se désactivent aux extrémités.
   - Sur un téléphone : la courbe est au-dessus de l'échiquier, la note et les deux boutons dessous, sans faire défiler.
4. Recharger la page, ou l'ouvrir avec un autre compte : l'analyse est là sans nouveau calcul.
5. Demander sept analyses de parties différentes en dix minutes : la septième est refusée (« trop d'analyses »).

### 3 sexies. Échecs960

1. Jouer › Contre l'ordinateur : **Réglages** → **Plus de réglages** → **Échecs960**, puis lancer la partie. La première rangée est mélangée ; les deux camps sont identiques.
2. Défier en ligne avec la même variante : le défi s'affiche avec « Échecs960 » dans la liste ; la revanche garde la position.
3. Quand c'est possible, sélectionner le roi : la tour et la case d'arrivée du roque sont marquées ; cliquer l'une ou l'autre roque.
4. Export PGN : les en-têtes `Variant`, `SetUp` et `FEN` sont présents. Relecture et analyse partent de la bonne position.
5. À deux sur un écran : pas de choix de variante.

## 4. Salons

0. Sans compte, base vide : ouvrir les six rubriques du **Club** (joueurs en ligne, parties en cours, classement,
   salons, messages, tournois).
   - Attendu : la même barre partout, la rubrique affichée marquée ; chaque liste vide dit pourquoi et propose une
     action (créer un défi, se connecter…). `#/regarder`, `#/classement` et `#/tournois` s'ouvrent aussi directement.
   - Quitter le Club puis y revenir : la rubrique quittée en dernier se rouvre.
1. **Alice** et **Bob** : **Club** → **Salons**, salon « Général ».
   - Attendu : un message d'Alice apparaît chez Bob en 3 s au plus.
2. Bob sur **Jouer** pendant qu'Alice écrit.
   - Attendu : un badge de non-lus apparaît sur l'onglet **Club** ; dans le
     Club, sur la rubrique **Salons**. Il disparaît à l'ouverture des Salons.
3. Changer de salon dans la liste.
   - Attendu : le titre, la description et le fil suivent le salon choisi ; les
     messages d'un salon n'apparaissent pas dans un autre.
4. Un message vide ou trop long est refusé (« Message vide. » ou « Message trop
   long (… caractères maximum). »).
5. Envoyer neuf messages courts coup sur coup.
   - Attendu : le neuvième est refusé (« Tu envoies des messages trop vite.
     Patiente quelques secondes. ») et son texte reste dans le champ de saisie ;
     vingt secondes plus tard, l'envoi repasse.

## 5. Messages privés

1. **Alice** : **Club** → **Messages** → saisir `Bob` → **Ouvrir**, écrire un message.
   - Variante : **Club** → **Joueurs en ligne**, **Écrire** en face de Bob ; **Défier** mène à la création d'un défi à son nom.
   - Attendu : l'adresse devient `#/club/messages/Bob`.
2. **Bob** : **Club** → **Messages**.
   - Attendu : la conversation avec Alice, avec un badge de non-lus ; l'ouvrir
     fait disparaître le badge.
3. Bob répond.
   - Attendu : Alice voit la réponse en 3 s au plus.
4. Un troisième compte ne voit pas la conversation Alice–Bob.
5. S'écrire à soi-même.
   - Attendu : « Tu ne peux pas t’écrire à toi-même. »
6. Bob suspendu par l'administration (section 7).
   - Attendu : Bob ne peut plus ni lire ni envoyer de messages privés.
7. Alice, la conversation avec Bob ouverte, se déconnecte ; puis **Club** →
   **Messages**.
   - Attendu : ni la conversation ni la liste des conversations d'Alice ne
     restent à l'écran ; aucune fenêtre de connexion ne s'ouvre d'elle-même.

## 6. Tournois

### 6.1 Cycle de vie (Alice, administratrice)

1. Menu du compte → **Administration** → tuile **Tournois** : créer « Open du
   Cercle » (round-robin, Blitz — 5 min).
   - Attendu : statut « Inscriptions ouvertes ».
   - Attendu : recréer le même nom donne « Ce nom de tournoi est déjà pris. »
2. **Gérer** → **Lancer le tournoi** avec un seul inscrit.
   - Attendu : « Au moins 2 joueurs inscrits sont nécessaires. »
3. Faire inscrire au moins deux joueurs (6.2), puis **Lancer le tournoi**.
   - Attendu : statut en cours, ronde 1 appariée, une partie en ligne créée par
     match (visible dans la carte **Parties**).
   - Attendu : lancer un second tournoi donne « Un autre tournoi est déjà en
     cours (un seul à la fois). »
4. Saisir un résultat à la main (`1-0`, `½`, `0-1`, `✕` pour effacer).
   - Attendu : le classement se met à jour (1, ½, 0 ; tri par points puis par
     victoires).
5. **Ronde suivante** avec des résultats manquants.
   - Attendu : « Complète tous les résultats de la ronde avant de générer la
     suivante. »
6. Modifier un résultat d'une ronde passée.
   - Attendu : « Seuls les résultats de la ronde en cours peuvent être
     modifiés. »
7. **Clore le tournoi**.
   - Attendu : statut terminé, classement figé.
8. Le journal d'administration (section 7) trace chaque action.

### 6.2 Joueurs

1. **Alice** et **Bob** : **Tournois** → ouvrir le tournoi → s'inscrire.
   - Attendu : le nombre d'inscrits augmente ; **Me désinscrire** fonctionne
     tant que les inscriptions sont ouvertes.
2. Un invité tente de s'inscrire.
   - Attendu : « Un compte invité ne peut pas s'inscrire à un tournoi. »
3. Après le lancement, chaque joueur voit **Jouer ma partie (ronde N)**.
   - Attendu : le bouton ouvre la partie en ligne.
   - Attendu : la pendule ne démarre qu'au premier coup des Blancs.
4. Terminer la partie (mat, abandon, nulle ou temps).
   - Attendu : le résultat apparaît dans la grille et le classement en 6 s au
     plus, sans action de l'administration.
5. Un non-participant peut **👁 Suivre** une partie du tournoi.

### 6.3 Élimination directe

1. Format « Élimination directe », 5 inscrits, lancer.
   - Attendu : tableau de 8, soit 1 match réel et 3 exempts. Un exempt compte
     comme une victoire et n'a pas de partie.
2. Un match nul bloque **Ronde suivante** (« Élimination : un match est nul.
   Saisis un résultat décisif (départage) avant de continuer. »).
3. Jusqu'à la finale.
   - Attendu : ensuite, « Il ne reste qu’un joueur : clôture le tournoi. »

### 6.4 Système suisse

1. Format « Système suisse », 3 rondes, 5 inscrits, lancer.
   - Attendu : le joueur sans adversaire est exempt (1 point).
2. Rondes suivantes.
   - Attendu : appariement par score, sans rejouer une paire.
   - Attendu : après la 3ᵉ ronde, « Nombre de rondes du suisse atteint : clôture
     le tournoi. »

## 7. Administration (Alice)

Menu du compte → **Administration** (adresse `#/admin`). Chaque étape
commence par la tuile du sujet nommé en gras ; « ← Administration » ramène
aux tuiles.

1. **Tableau de bord** et tuiles.
   - Attendu : les compteurs (comptes, en ligne, défis ouverts, parties en
     cours, terminées, messages de salons) correspondent à ce qui a été fait ;
     six tuiles (Comptes, Parties, Salons, Tournois, Leçons de l'Académie,
     Journal et maintenance), chacune avec sa ligne chiffrée.
   - Recharger sur `#/admin/salons` : le sujet Salons reste seul affiché.
     `#/admin/inconnu` ramène aux tuiles.
2. **Comptes** : **Suspendre** Bob, puis **Réactiver**.
   - Attendu : Bob suspendu ne peut plus se connecter (« Compte suspendu par
     l’administration. »).
3. **Promouvoir** Bob, puis **Rétrograder**.
   - Attendu : rétrograder le dernier administrateur donne « Impossible de
     rétrograder le dernier administrateur. »
   - Attendu : **Promouvoir** n'apparaît pas pour un invité.
4. **Supprimer** un compte.
   - Attendu : ses parties restent, sous « (compte supprimé) ».
5. **Parties** : **Voir** ouvre une partie en ligne ; **Clore** termine une
   partie en cours (décision administrative, nulle) ; **Suppr.** l'efface avec
   ses coups et ses commentaires.
6. **Salons** :
   - Créer « Débutants » ; recréer « débutants » donne « Ce nom de salon est
     déjà pris. »
   - **Renommer**, réordonner (↑ ↓), archiver.
   - Attendu : un salon archivé disparaît du sélecteur de la vue **Salon**, mais
     reste dans la modération.
   - « Général » n'a ni archivage ni suppression.
   - **Supprimer** un autre salon efface aussi ses messages.
7. **Salons**, carte **Modération des salons** : choisir un salon, **✕** sur un message, puis
   **Vider**.
   - Attendu : seul le salon choisi est touché.
8. **Journal et maintenance**, carte **Maintenance** :
   - **Purger les parties terminées** : les parties terminées disparaissent de la
     carte **Parties** ; les victoires, défaites et nulles affichées dans la
     carte **Comptes** ne changent pas.
   - **Purger les invités inactifs** : supprime les comptes invités sans activité
     depuis 30 jours et affiche leur nombre.
9. **Journal et maintenance**, carte **Journal d'administration** : chaque
   action ci-dessus y figure, avec son auteur et sa date.
10. Bob (inscrit, non administrateur) : adresse `#/admin` → **Devenir
    administrateur**.
    - Attendu : « Un administrateur existe déjà. », puis le bouton disparaît
      pour la session. Il n'accorde le rôle que s'il n'existe aucun
      administrateur.
    - Attendu : un invité n'a pas ce bouton.
    - Adresse `#/admin/comptes` pour Bob, puis pour un invité.
    - Attendu : la carte de refus ou d'initialisation seule, ni tuiles ni
      liste des comptes.

## 8. Sons

Haut-parleurs ou casque branchés, volume audible.

1. Charger la page sans cliquer, pendant qu'une partie que l'on regarde avance.
   - Attendu : aucun son tant que la page n'a reçu aucun clic ni aucune touche.
2. **Jouer** → **Contre l'ordinateur**, adversaire **Club** : jouer quelques coups.
   - Attendu : un claquement pour son coup et un pour la réponse de l'ordinateur ;
     plus appuyé pour une prise ; une note en plus pour un échec, un roque ou une
     promotion.
   - Attendu : **↶ Annuler** ne fait aucun son.
3. Partie en ligne (section 3) : **Alice** crée un défi, **Bob** le rejoint.
   - Attendu chez Alice : un carillon à l'arrivée de Bob ; chez les deux, un
     claquement à chaque coup, le sien comme celui de l'adversaire.
4. **Bob** propose la nulle.
   - Attendu : une notification chez Alice, rien chez Bob.
5. Fin de partie (mat, abandon, nulle ou temps).
   - Attendu : arpège montant chez le gagnant, descendant chez le perdant, deux
     notes égales pour une nulle ; deux notes neutres chez un spectateur.
6. Partie en 3+2 : laisser la pendule de son camp passer sous 10 secondes.
   - Attendu : un double bip, une seule fois ; rien quand c'est la pendule de
     l'adversaire ou celle de l'ordinateur.
7. Relecture d'une partie terminée (◀ ▶, flèches du clavier).
   - Attendu : le son du coup à chaque pas.
8. **Bob** écrit un message privé à Alice.
   - Attendu : une notification chez Alice, qu'elle ait la conversation ouverte
     ou non ; rien chez Bob pour son propre message.
9. Menu **Plus**, **Sons** : couper, puis recharger la page.
   - Attendu : interrupteur éteint, plus aucun son, et le choix survit au rechargement.
   - Attendu : le réactiver joue un claquement de confirmation.

### 8 bis. Installation et alerte « à ton tour »

Chrome ou Edge, site en HTTPS (ou `localhost`).

1. Ouvrir le site, connecté : l'alerte apparaît dans le menu **Plus** ; le menu du navigateur propose
   **Installer Le Cercle**.
   - Attendu : l'application s'ouvre dans sa fenêtre, icône du Cercle.
   - Sans l'installer, arriver sur le site : aucune proposition. Finir une partie contre l'ordinateur, ou résoudre le
     problème du jour : un lien « installer l'application » ouvre une fenêtre avec **Installer** et **Plus tard**.
     **Plus tard** retire le lien, même après un rechargement. Sur iPhone (Safari), la fenêtre montre le menu Partager.
2. Menu **Plus**, **Alerte « à ton tour »** : l'allumer, accepter la permission.
   - Attendu : l'interrupteur est allumé ; un message confirme l'alerte. Refuser la permission : l'alerte disparaît du menu.
3. **Alice** (noirs) ouvre sa partie en ligne puis passe sur un autre onglet ; **Bob** joue.
   - Attendu : une notification « À toi de jouer » avec le pseudo de Bob ; cliquer ramène sur la partie.
   - Attendu : aucune notification pour le coup d'Alice, ni quand l'onglet est visible.
4. Éteindre l'alerte : plus de notification.

## 9. Aide

1. Onglet **Aide**, ou lien « Le guide et les questions fréquentes » en bas de
   **Jouer**.
   - Attendu : le sommaire à gauche reste visible en faisant défiler ; chaque
     lien amène sa section sous la barre supérieure, sans la masquer.
2. Recherche des questions fréquentes : « mot de passe », puis « pendule
   ferme » (plusieurs mots, sans accents), puis « zzz », puis champ vidé.
   - Attendu : seules les questions qui contiennent tous les mots restent ; trois
     résultats ou moins s'ouvrent d'eux-mêmes ; « Aucune question ne
     correspond. » pour « zzz » ; toutes les questions reviennent.
   - « analyser la partie », « revanche », « echecs960 », « alerte » et « installer »
     trouvent chacun leur question.
3. Au clavier : Tab jusqu'à une question, Entrée.
   - Attendu : la réponse s'ouvre et se referme.
4. Largeur de téléphone (390 px).
   - Attendu : une colonne, le sommaire en rangée de pastilles, aucun défilement
     horizontal ; le tableau des cadences reste lisible.
5. Comparer les chiffres de l'aide aux règles du serveur (limites de débit,
   longueur des messages, cadences, pendule) : ils doivent concorder.

## 10. Adresses et bouton Retour

1. Passer d'un onglet à l'autre, puis **Retour** et **Suivant** du navigateur.
   - Attendu : chaque page a son adresse (`#/jouer`, `#/jouer/en-ligne`,
     `#/regarder`, `#/club/salons`…) ; Retour et Suivant repassent par les
     mêmes vues, sans quitter le site ; l'onglet du navigateur porte le titre de
     la page.
   - Attendu : l'onglet de la section est marqué, sous-pages comprises (une
     partie qu'on joue sous **Jouer**, une partie regardée sous **Club**).
2. Recharger la page sur **Tournois**, puis sur une partie en ligne.
   - Attendu : la même vue revient, la partie aussi (`#/partie/g…`).
3. **Alice** ouvre un tournoi (**Voir**) et copie l'adresse ; **Bob** la colle
   dans son navigateur.
   - Attendu : `#/tournoi/t…` ouvre la page du tournoi ; « ← Tous les
     tournois » et Retour ramènent à la liste.
4. **Alice** envoie à **Bob** l'adresse de sa partie en cours.
   - Attendu : Bob arrive sur la partie, en spectateur.
5. Adresses fausses : `#/partie/g000000000000`, `#/tournoi/t000000000000`,
   `#/club/messages/PersonneIci`, `#/nimporte`.
   - Attendu : « Partie introuvable » ; la liste des tournois ; le message
     « Joueur introuvable. » puis `#/club/messages` ; l'accueil (`#/jouer`).
6. Sommaire de l'**Aide**, puis Retour.
   - Attendu : chaque lien a son adresse (`#/aide/faq`…) ; Retour remonte à la
     section précédente.
7. **Alice** ouvre une partie depuis **Jouer en ligne**, puis **← Retour**.
   - Attendu : retour à **Jouer en ligne**. Arrivée directement sur la partie
     (adresse collée), **← Retour** mène à **Jouer**.
8. **Club**, rubrique **Messages** avec une conversation ouverte, puis
   **Jouer**, puis l'onglet **Club**.
   - Attendu : le Club rouvre la même conversation.

## 11. Téléphone

Outils du navigateur en mode appareil (390 × 844, puis 360 × 740), ou un vrai
téléphone.

1. Ouvrir le site, déconnecté puis connecté.
   - Attendu : en haut, la marque, **Connexion** ou le nombre de joueurs en ligne et
     l'avatar, puis les trois points du menu **Plus** ; en bas, une barre fixe à quatre
     entrées (Jouer, Problème, Apprendre, Club), icône et libellé.
   - Attendu : déconnecté, ni nombre de joueurs ni alerte dans le menu **Plus**.
   - Attendu : aucun défilement horizontal.
2. Passer d'une section à l'autre par la barre du bas.
   - Attendu : l'onglet actif porte un trait cobalt ; la pastille du Club reste lisible.
3. Faire défiler jusqu'en bas de l'**Aide**, puis d'une partie.
   - Attendu : rien n'est caché derrière la barre du bas.
4. Ouvrir le menu du compte, puis le menu **Plus**.
   - Attendu : il tient dans l'écran.
5. Élargir la fenêtre au-delà de 1000 px.
   - Attendu : les onglets remontent dans la barre du haut.

## 12. Contrôles hors navigateur

Avec `curl` sur l'application servie (`http://localhost:8080` sous Docker) :

| Cas | Requête | Attendu |
|-----|---------|---------|
| Méthode | `GET /api/games.php` | 405 |
| Action inconnue | `POST /api/games.php` `{"action":"boom"}` | 400 « Action inconnue. » |
| Sans session | `POST /api/admin.php` `{"action":"journal"}` | 403 « Connexion requise. » |
| Non administrateur | `adminUpdate` avec la session de Bob | 403 « Action réservée aux administrateurs. » |
| Configuration | `GET /api/config.php` | 404 |
| Hors racine web | `GET /src/…`, `/vendor/autoload.php`, `/sql/…`, `/composer.json` | 404 |
| Ancien stockage | `GET /api/storage.php` | 404 |

`tests/http/smoke.sh <url>` rejoue ces contrôles et d'autres.

## 13. Vérifications en base

```
SELECT name FROM schema_migrations ORDER BY name;
SHOW TABLES;
SELECT pseudo, provider, role, LEFT(pass_hash, 4) AS empreinte, banned FROM users;
SELECT attempt_key, COUNT(*) FROM login_attempts GROUP BY attempt_key;
SELECT actor_id, action FROM admin_log ORDER BY id DESC LIMIT 10;
```

- Attendu : ni `kv_store` ni `stat_records` ; `users` n'a plus de colonnes
  `stats`, `legacy_salt` ou `legacy_hash`.
- Attendu : `pass_hash` commence par `$2y$` ; un invité n'en a pas.
- Attendu : `login_attempts` ne contient que des empreintes (`id:` ou `ip:` suivi
  de 64 caractères hexadécimaux), jamais un pseudo ni une adresse en clair.

## 14. Académie

1. Sans session, ouvrir **Apprendre**.
   - Attendu : « L'Académie : 31 leçons pas à pas. », « Le coup du berger » mis
     en avant avec son échiquier, puis trois listes (Cours, Parties de maîtres,
     Pièges d'ouverture) avec leur nombre de leçons.
   - Cliquer une leçon : sa page publique (`/lecon/<id>`) la montre en entier,
     étapes, échiquiers et coups ; chaque réponse attend un clic sur **Voir la
     réponse**. **Jouer cette leçon** ouvre la fenêtre « Continue la leçon. »,
     sans bouton d'invité ; la fermer laisse le catalogue, cette leçon mise en
     avant.
   - Ouvrir `/blog/mat-du-berger-et-comment-se-defendre` : des échiquiers dans le
     texte, la leçon liée à côté (dessous sur téléphone). **Jouer au niveau
     Débutant** lance la partie sans autre clic.
2. En invité, ouvrir **Apprendre**.
   - Attendu : les mêmes listes, et « Un compte invité ne la garderait pas. »
3. Avec le compte de Bob : chaque liste dit « 0 / n terminée ». Réduire la fenêtre
   à 390 px.
   - Attendu : trois liens (Cours, Parties, Pièges) avec leur nombre, une seule
     liste à la fois ; changer de liste ne fait pas remonter la page.
4. Pièges d'ouverture → **Le piège de Légal** : l'échiquier à gauche, l'étape à
   droite, sans défilement à 1280×800. Passer les deux premières étapes avec
   **Étape suivante**.
   - Attendu : à l'étape 3, **Étape suivante** disparaît, la question est dans un
     encadré et l'échiquier accepte un coup.
5. Jouer un autre coup que Cxe5 trois fois.
   - Attendu : « Ce n'est pas le coup attendu. » ; **Voir la solution**
     n'apparaît qu'après le troisième essai.
6. **Indice**, puis **Voir la solution**.
   - Attendu : l'indice s'affiche sous le texte ; la solution joue Cxe5 Fxd1 et
     débloque l'étape suivante.
7. Finir la leçon (Fxf7+, Cd5#, puis **Terminer la leçon**).
   - Attendu : « Étape 6 sur 6 · leçon terminée », **Leçon suivante** et
     **Recommencer** visibles ; **Toutes les leçons** ramène à la liste, à la même
     hauteur, où la leçon est « Terminée » et le genre à « 1 / n terminée ».
8. Commencer **La partie de l'Opéra**, avancer de deux étapes, puis recharger la
   page.
   - Attendu : l'adresse est `#/lecon/partie-de-l-opera` ; la leçon reprend à
     l'étape 3. **Toutes les leçons** : elle est mise en avant, « À reprendre »,
     et sa ligne dit « Étape 3 sur n ».
9. Menu du compte → **Mon profil**.
   - Attendu : sous « Académie », « 1 leçon terminée sur N », N étant le
     nombre total de leçons.
10. En base : `SELECT lesson_id, step_reached, solutions_shown, finished_at FROM academy_progress;`
    - Attendu : une ligne par leçon ouverte ; `solutions_shown` = 1 pour le
      piège de Légal.
11. `SELECT COUNT(*) FROM academy_lessons WHERE status = 'published';`
    - Attendu : 31 après une installation neuve (migration 602).

## 15. Leçons de l'Académie (Alice)

1. **Administration** → tuile **Leçons de l'Académie**.
   - Attendu : les 31 leçons rangées par genre, avec leur nombre d'étapes et
     « Publiée ».
2. **＋ Nouvelle leçon** : titre « Essai », genre Cours, un résumé, la position
   initiale (`rnbqkbnr/pppppppp/8/8/8/8/PPPPPPPP/RNBQKBNR w KQkq - 0 1`), puis une
   étape Explication avec `1.e4 e5` dans les coups joués.
   - Attendu : après une pause de frappe, un petit échiquier sous l'étape
     montre la position après 1.e4 e5.
3. Effacer les coups, cliquer dans « Coups joués », puis jouer e2-e4 et e7-e5
   sur l'échiquier de l'étape. Ajouter une étape Question : dans « Coups
   acceptés », jouer Dd1-h5 puis Ff1-c4 ; dans « Réponse », jouer Cb8-c6, puis
   Cg8-f6. Cliquer enfin dans « Texte ».
   - Attendu : la légende nomme le champ rempli ; les champs valent `e4 e5`,
     `Qh5 Bc4` puis `Nf6` (la réponse est remplacée) ; l'échiquier de la
     réponse part de la position d'après Dh5 ; dans « Texte », plus de légende
     et plus de coup à jouer. Retirer l'étape 2.
4. Remplacer les coups par `1.e5`, puis **Enregistrer**.
   - Attendu : « Étape 1 : coup « e5 » illégal ou inconnu. », rien n'est
     enregistré.
5. Remettre `1.e4 e5`, écrire « Nf3 » dans le texte, **Enregistrer**.
   - Attendu : « Étape 1 : coup en notation anglaise (« Nf3 ») ; écris-le à
     la française (R, D, T, F, C). »
6. Écrire « Cf3 » à la place, ajouter une étape Question (coup accepté `Nf3`,
   un indice), **Enregistrer**.
   - Attendu : la leçon est enregistrée en brouillon ; **Publier** et
     **Tester la leçon** apparaissent. « Leçon enregistrée. » reste affiché
     jusqu'à la modification suivante.
7. **Tester la leçon**.
   - Attendu : la leçon s'ouvre comme pour un membre ; Bob ne la voit pas dans
     la liste des cours.
8. **Publier**, puis ↑ sur « Essai » dans la liste.
   - Attendu : Bob voit « Essai » dans la liste des cours, à la place choisie.
9. Dans la liste, « Essai » publiée.
   - Attendu : pas de bouton **Supprimer** ; après **Dépublier** dans
     l'éditeur, il apparaît et la suppression réussit.
10. Tuile **Journal et maintenance**, carte **Journal d'administration**.
   - Attendu : création, modification, publication, retour en brouillon et
     suppression d'« Essai », chacune avec Alice pour auteur.

## 16. Thème clair ou sombre

Navigateur neuf (fenêtre privée), connecté avec un compte qui a des tournois et
des parties.

1. Ouvrir le site.
   - Attendu : thème clair, fond ivoire, actions cobalt, **Thème nuit** éteint dans le
     menu **Plus**.
2. Allumer **Thème nuit**.
   - Attendu : thème nuit, sans reste du clair : fond presque noir, boutons cobalt
     à texte blanc, liens bleu clair ; ni doré, ni prune, ni violet.
3. **Jouer** → **À deux, sur cet écran**, jouer quelques coups en 3+2.
   - Attendu : les deux cases du dernier coup en jaune, pièces nettes sur toutes
     les cases, pendule en cours sur fond cobalt, case choisie cerclée de sombre.
4. Parcourir **Tournois**, **Club**, **Académie**, **Profil** et l'**Aide**.
   - Attendu : aucun texte sombre sur fond sombre, contour des champs visible.
5. Recharger la page, puis ouvrir une page publique (`/blog`).
   - Attendu : le thème nuit est gardé, sans éclair du clair ; la page publique
     est sombre aussi.
6. Téléphone (390 × 844).
   - Attendu : texte du bandeau d'accueil lisible ; barre du navigateur de la
     couleur du fond (Chrome Android).
7. Éteindre **Thème nuit**, puis refaire les étapes 3 et 4.
   - Attendu : retour au thème clair, comme à l'étape 1 ; aucun texte clair sur
     fond clair.
8. Dans les deux thèmes, parcourir au clavier (Tab, Maj+Tab) l'accueil, la fenêtre de
   connexion, **Contre l'ordinateur** et **Contact**.
   - Attendu : le même anneau cobalt (bleu clair la nuit) sur chaque lien, bouton,
     champ et groupe de choix ; sur l'échiquier, un double cadre dans la case, qui
     reste visible sur le dernier coup et ne se confond pas avec la case choisie.

## 17. Langues

1. Dans un navigateur réglé en anglais (ou une fenêtre privée), ouvrir le site.
   - Attendu : la page est en français ; un bandeau propose « Le Cercle is also available
     in English ». **Stay in French** le ferme et il ne revient pas.
2. Menu **Plus** → **English**.
   - Attendu : la page se recharge à la même adresse, en anglais, sans passer par le
     français ; le titre de l'onglet aussi.
3. Jouer trois coups contre l'ordinateur, dont un cavalier, puis abandonner.
   - Attendu : textes en anglais ; le coup s'écrit « Nf3 » et non « Cf3 ».
4. **Sign in** avec un mauvais mot de passe.
   - Attendu : « Wrong username or password. »
5. Parcourir **Help**, **Learn** et **Club**, sur ordinateur puis sur téléphone (390 × 844).
   - Attendu : aucun texte français hors du nom des salons et de ce
     qu'écrivent les joueurs ; aucun texte coupé ni débordement.
6. Fermer et rouvrir le navigateur, puis revenir au **Français**.
   - Attendu : l'anglais était gardé ; le site revient au français et le reste.
7. Ouvrir `/tournoi`, puis **English** en bas de page ; de là, le logo, puis **Play now**.
   - Attendu : `/en/tournament`, puis l'accueil `/en`, puis une partie dans l'application en
     anglais. Dates du type « 9 December 2026 », aucun texte français.
8. Sur une leçon (`/lecon/mat-du-couloir`), choisir **English**, puis **Play this lesson** et se connecter.
   - Attendu : `/en/lesson/back-rank-mate`, puis la leçon dans l'application : textes, indice et
     solution en anglais, coup écrit « Rb8# ». De retour au **Français**, la leçon est à la même étape.
9. Sur un site qui envoie des e-mails, en anglais : créer un compte, puis **Sign in** → **Forgotten your
   password?**. Ouvrir chaque lien reçu dans un autre navigateur.
   - Attendu : deux messages en anglais ; le site s'ouvre en anglais, l'adresse est confirmée, puis le
     nouveau mot de passe connecte. En français, les deux messages et leurs liens sont en français.
10. En administrateur et en anglais : ouvrir chaque tuile de **Administration**, renommer un salon, puis lire
    **Log and maintenance**. Dans **Academy lessons**, ouvrir **＋ New lesson** et écrire « Nf3 » dans le texte.
    - Attendu : aucun texte français hors des noms de salons, de tournois et de leçons ; le journal dit
      « Room “…” renamed “…” », anciennes lignes comprises ; l'éditeur répond en anglais. De retour au
      **Français**, le journal est en français.
