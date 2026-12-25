<?php

declare(strict_types=1);

/*
 * Pages publiques et e-mails en anglais (britannique). Clé : le texte français, tel qu'il est écrit dans
 * Language::tx('…') ; les {0} se retrouvent dans la traduction. Ni guillemet droit, ni « & », ni balise : le texte
 * entre dans du HTML.
 * LanguageTest vérifie que rien ne manque et que rien ne reste sans usage (docs/architecture/langues.md).
 */

return [
    // Gabarit
    'Le Cercle, club d’échecs en ligne. Un cavalier d’ivoire devant un grand triangle bleu cobalt.'
        => 'Le Cercle, an online chess club. An ivory knight in front of a large cobalt blue triangle.',
    'Tournois' => 'Tournaments',
    'Blog' => 'Blog',
    'Aide' => 'Help',
    'Problème<1> du jour</1>' => 'Puzzle<1> of the day</1>',
    'Retour à l’accueil' => 'Back to the home page',
    'Navigation principale' => 'Main navigation',
    'Jouer' => 'Play',
    'Apprendre' => 'Learn',
    'Club' => 'Club',
    'Plus : tournois, blog et aide' => 'More: tournaments, blog and help',
    'Le Cercle, club d’échecs en ligne : jouer contre l’ordinateur, à deux ou en ligne, tournois et leçons. Sans inscription pour jouer.'
        => 'Le Cercle, an online chess club: play the computer, a friend beside you or someone online, join tournaments and take lessons. No sign-up needed to play.',

    // Accueil
    'Club d’échecs en ligne, gratuit' => 'A free online chess club',
    'Joue aux échecs, tout de suite.' => 'Play chess right now.',
    'Contre l’ordinateur, un ami ou le club' => 'Against the computer, a friend or the club',
    'Joue aux échecs en ligne gratuitement : contre l’ordinateur sans compte, avec un ami par un simple lien, ou en tournoi avec le club. Un problème chaque jour.'
        => 'Play chess online for free: against the computer with no account, with a friend through a simple link, or in the club’s tournaments. A new puzzle every day.',
    'Jouer aux échecs en ligne, gratuitement' => 'Play chess online for free',
    'Une partie contre l’ordinateur en un clic, sans compte. Puis un problème chaque jour et des amis à défier.'
        => 'A game against the computer in one click, no account needed. Then a daily puzzle and friends to challenge.',
    'Jouer maintenant' => 'Play now',
    'ou défier un ami' => 'or challenge a friend',
    'Rien à installer : le site se joue dans le navigateur, sur ordinateur comme sur téléphone.'
        => 'Nothing to install: you play in the browser, on a computer or a phone.',
    'Choisis ta partie' => 'Choose your game',
    'Contre l’ordinateur' => 'Against the computer',
    'Trois niveaux, Débutant, Club et Maître, avec ou sans pendule. Tu peux reprendre un coup.'
        => 'Three levels, Beginner, Club and Master, with or without a clock. You can take a move back.',
    'En ligne avec un ami' => 'Online with a friend',
    'Crée un défi et envoie son lien : ton ami joue même sans compte.' => 'Create a challenge and send its link: your friend can play without an account.',
    'À deux sur un écran' => 'Two players, one screen',
    'Un échiquier partagé pour jouer côte à côte, sur une tablette ou un ordinateur.' => 'A shared board to play side by side, on a tablet or a computer.',
    'Problème du jour' => 'Puzzle of the day',
    'Un mat en deux coups, le même pour tous, renouvelé chaque nuit.' => 'A new mate in two every night, the same for everyone.',
    'Toutes rondes, élimination directe ou système suisse, avec un compte gratuit.' => 'Round-robin, knockout or Swiss system, with a free account.',
    'Compte, pendule, règles et notation : les réponses aux questions fréquentes.' => 'Accounts, clock, rules and notation: answers to frequently asked questions.',
    'Apprendre avec le blog' => 'Learn with the blog',

    // Page introuvable
    'Page introuvable' => 'Page not found',
    'Cette page n’existe pas ou n’existe plus.' => 'This page doesn’t exist, or no longer does.',

    // Tournois
    'Tournoi' => 'Tournament',
    'Échecs' => 'Chess',
    'Aucun tournoi pour le moment. Reviens bientôt : le club en organise régulièrement.' => 'No tournaments right now. Come back soon: the club runs them regularly.',
    'Tournois d’échecs en ligne' => 'Online chess tournaments',
    'Les tournois d’échecs du Cercle : toutes rondes, élimination directe ou système suisse. Inscris-toi et joue en ligne, gratuitement.'
        => 'Chess tournaments at Le Cercle: round-robin, knockout or Swiss system. Sign up and play online, for free.',
    'Le Cercle organise des tournois ouverts à tous les comptes inscrits : toutes rondes, élimination directe ou système suisse.'
        => 'Le Cercle runs tournaments open to every registered account: round-robin, knockout or Swiss system.',
    'Problème d’échecs du jour : mat en {0} coups' => 'Chess puzzle of the day: mate in {0}',
    'Les Blancs jouent et matent en {0} coups, quelle que soit la défense des Noirs.' => 'White to play and mate in {0}, whatever Black does.',
    'Les Noirs jouent et matent en {0} coups, quelle que soit la défense des Blancs.' => 'Black to play and mate in {0}, whatever White does.',
    'Un nouveau problème d’échecs chaque jour, le même pour tous : trouve le mat en {0} coups sans compte. Avec la solution de la veille et une méthode.'
        => 'A new chess puzzle every day, the same for everyone: find the mate in {0}, no account needed. With yesterday’s solution and a method.',
    'Problème du {0}' => 'Puzzle for {0}',
    'Un seul premier coup force le mat. Joue-le sur l’échiquier : l’adversaire répond, et tu conclus.'
        => 'Only one first move forces mate. Play it on the board: your opponent replies, and you finish the job.',
    'Chercher le mat' => 'Find the mate',
    'Sans compte. Le problème change à minuit (UTC) ; la solution de celui-ci paraîtra alors sur cette page.'
        => 'No account needed. The puzzle changes at midnight (UTC); the solution to this one will then appear on this page.',
    'Comment chercher un mat en 2 coups' => 'How to look for a mate in 2',
    'Commence par les échecs : ils laissent peu de réponses à l’adversaire, donc peu de suites à calculer.'
        => 'Start with the checks: they leave your opponent few replies, so there are few lines to work out.',
    'Repère les cases où le roi peut fuir, et cherche quelle pièce peut les contrôler ou les boucher.'
        => 'Find the squares the king can escape to, and look for a piece that can cover or block them.',
    'Pour chaque coup, imagine la réponse la plus gênante, pas celle qui t’arrange : le mat doit venir contre toutes.'
        => 'For each move, imagine the most awkward reply, not the one that suits you: mate has to follow against them all.',
    'Si aucun échec ne suffit, cherche un coup tranquille : il ne donne pas échec, mais il menace un mat que l’adversaire ne peut plus éviter.'
        => 'If no check is enough, look for a quiet move: it doesn’t give check, but it threatens a mate your opponent can no longer avoid.',
    'Avant de jouer, vérifie qu’une prise, une pièce interposée ou une case oubliée ne sauve pas le roi.'
        => 'Before you play, make sure that a capture, a piece in between or a forgotten square doesn’t save the king.',
    'Dix autres mats en 2 coups' => 'Ten more mates in 2',
    'Pour t’entraîner sans attendre demain : dix positions de la plus facile à la plus difficile, avec leurs solutions commentées.'
        => 'To practise without waiting for tomorrow: ten positions from the easiest to the hardest, with their solutions explained.',
    'Des mats à reconnaître' => 'Mates worth recognising',
    'Connaître le dessin final aide à trouver le premier coup. Ces leçons en montrent un chacune.'
        => 'Knowing the final pattern helps you find the first move. Each of these lessons shows one.',
    'Après le premier coup, l’adversaire n’a qu’une réponse, et elle mène au mat au coup suivant.'
        => 'After the first move, the opponent has only one reply, and it leads to mate next move.',
    'Après le premier coup, l’adversaire a {n} réponses possibles, et toutes mènent au mat au coup suivant.'
        => 'After the first move, the opponent has {n} possible replies, and all of them lead to mate next move.',
    'La solution du problème d’hier' => 'The solution to yesterday’s puzzle',
    'Le {0}, les Blancs matent en {1} coups. La solution :' => 'On {0}, White mates in {1}. The solution:',
    'Le {0}, les Noirs matent en {1} coups. La solution :' => 'On {0}, Black mates in {1}. The solution:',
    'La position de départ.' => 'The starting position.',
    'Le mat, après {0}.' => 'Checkmate, after {0}.',
    'Trois formats' => 'Three formats',
    'chacun rencontre tous les autres, une fois. Avec un nombre impair de joueurs, l’un d’eux se repose à chaque ronde, à tour de rôle.'
        => 'everyone meets everyone else, once. With an odd number of players, they take turns to sit out a round.',
    'le vainqueur passe à la ronde suivante, le perdant quitte le tournoi. Les premiers inscrits sont têtes de série et ne se croisent pas d’entrée. Une nulle se départage avant la ronde suivante.'
        => 'the winner goes through to the next round and the loser is out. The first players to join are seeded, so they don’t meet straight away. A draw has to be settled before the next round.',
    'le nombre de rondes est fixé d’avance et personne n’est éliminé. À chaque ronde, tu affrontes le joueur le mieux classé que tu n’as pas encore rencontré.'
        => 'the number of rounds is set in advance and nobody is knocked out. In each round, you face the highest-placed player you haven’t met yet.',
    'Les points' => 'Points',
    'Une victoire vaut 1 point, une nulle un demi-point, une défaite 0. À égalité de points, celui qui a le plus de victoires passe devant. Au système suisse, un joueur sans adversaire pour une ronde marque 1 point ; cela n’arrive qu’une fois à chacun tant que d’autres n’en ont pas eu.'
        => 'A win is worth 1 point, a draw half a point and a loss 0. When players are level on points, the one with more wins is placed higher. In a Swiss tournament, a player left without an opponent for a round scores 1 point; nobody gets a second free round while others are still waiting for a first.',
    'S’inscrire et jouer' => 'Joining and playing',
    'Il faut un compte gratuit dont l’adresse e-mail est confirmée : un compte invité ne suffit pas. Ouvre la fiche d’un tournoi et inscris-toi ; tant que les inscriptions sont ouvertes, tu peux changer d’avis.'
        => 'You need a free account with a confirmed email address: a guest account isn’t enough. Open a tournament’s page and join; as long as registration is open, you can change your mind.',
    'Au lancement, chaque rencontre devient une partie en ligne, à la cadence du tournoi. La pendule ne part qu’au premier coup des Blancs. Le résultat s’inscrit au classement dès la fin de la partie.'
        => 'When the tournament starts, each pairing becomes an online game at the tournament’s time control. The clock only starts with White’s first move. The result goes into the standings as soon as the game ends.',
    'Format' => 'Format',
    'Cadence' => 'Time control',
    'État' => 'Status',
    'Joueurs' => 'Players',
    'Début' => 'Started',
    'Classement' => 'Standings',
    '{n} pt' => '{n} pt',
    '{n} pts' => '{n} pts',
    'Je m’inscris au tournoi' => 'Join the tournament',
    'Voir le tournoi dans l’application' => 'Open the tournament in the app',
    'Un compte gratuit est nécessaire pour s’inscrire ; on joue ensuite sans rien installer.' => 'You need a free account to join; after that, there’s nothing to install.',
    'Rejoins le tournoi « {0} » sur Le Cercle' => 'Join the tournament “{0}” on Le Cercle',
    'Partager ce tournoi' => 'Share this tournament',
    'Débuté le {0}.' => 'Started on {0}.',
    '{0} — tournoi d’échecs' => '{0} — chess tournament',
    'Tournoi d’échecs en ligne « {0} » : {1}, {2}, {3}.' => 'Online chess tournament “{0}”: {1}, {2}, {3}.',
    'Inscris-toi et joue gratuitement sur Le Cercle.' => 'Sign up and play for free on Le Cercle.',
    'Toutes rondes' => 'Round-robin',
    'Élimination directe' => 'Knockout',
    'Système suisse' => 'Swiss system',
    'Inscriptions ouvertes' => 'Registration open',
    'En cours' => 'In progress',
    'Terminé' => 'Finished',
    '{n} joueur' => '{n} player',
    '{n} joueurs' => '{n} players',
    'Sans pendule' => 'No clock',

    // Blog
    'Le blog du Cercle' => 'Le Cercle’s chess blog',
    'Échecs : guides et conseils' => 'Chess: guides and tips',
    'Blog d’échecs : règles, ouvertures, finales et progression' => 'Chess blog: rules, openings, endgames and improvement',
    'Le blog du Cercle : règles des échecs, ouvertures pour débutants, mat du berger, finales de base et conseils pour progresser.'
        => 'Le Cercle’s chess blog: the rules of chess, openings for beginners, the scholar’s mate, basic endgames and advice on getting better.',
    'Des guides clairs pour débuter aux échecs, comprendre les ouvertures et progresser, avec des liens vers les leçons et les parties.'
        => 'Clear guides to help you start playing chess, understand openings and improve, with links to the lessons and games.',
    'À toi de jouer' => 'Your turn',
    'Mets ces idées en pratique contre l’ordinateur, au niveau Débutant : la partie commence tout de suite, sans compte ni inscription.'
        => 'Put these ideas into practice against the computer, at Beginner level: the game starts right away, with no account and no sign-up.',
    'Jouer au niveau Débutant' => 'Play at Beginner level',
    'Voir les leçons' => 'See the lessons',
    'Publié le {0}' => 'Published on {0}',
    'Mis à jour le {0}' => 'Updated on {0}',
    'Partager cet article' => 'Share this article',
    'Leçon liée' => 'Related lesson',
    'Ouvrir la leçon' => 'Open the lesson',

    // Leçons (leurs propres textes sont dans src/Infra/Academy/words/)
    'Académie d’échecs : leçons, parties de maîtres et pièges' => 'Chess Academy: lessons, master games and traps',
    'L’Académie du Cercle : des leçons d’échecs pas à pas, des parties de maîtres commentées et des pièges d’ouverture à connaître.'
        => 'The Academy at Le Cercle: step-by-step chess lessons, annotated master games and opening traps worth knowing.',
    'L’Académie d’échecs' => 'The Chess Academy',
    'Chaque leçon se lit ici en entier, échiquiers compris, sans compte. Avec un compte gratuit, tu la joues : tu trouves les coups toi-même sur l’échiquier, des indices t’aident et ta progression est gardée.'
        => 'You can read every lesson here in full, boards included, without an account. With a free account you play it: you find the moves yourself on the board, hints help you and your progress is saved.',
    'Un motif ou une règle par leçon : mater, gagner une pièce, mener un pion à dame.' => 'One pattern or one rule per lesson: giving mate, winning a piece, taking a pawn to the last rank.',
    'Parties de maîtres' => 'Master games',
    'Des parties célèbres rejouées coup par coup, avec les moments décisifs à trouver toi-même.' => 'Famous games replayed move by move, with the decisive moments for you to find.',
    'Pièges d’ouverture' => 'Opening traps',
    'Des erreurs des premiers coups : comment elles se punissent, et comment ne pas les commettre.' => 'Mistakes in the first moves: how they are punished, and how not to make them.',
    'Académie' => 'Academy',
    'Cours' => 'Lesson',
    'Partie de maître' => 'Master game',
    'Piège d’ouverture' => 'Opening trap',
    'Leçon' => 'Lesson',
    '{0} {1} sur {2}' => '{0} {1} of {2}',
    '{0} — leçon d’échecs' => '{0} — chess lesson',
    '{n} étape' => '{n} step',
    '{n} étapes' => '{n} steps',
    ', dont {n} coup à trouver toi-même' => ', including {n} move to find yourself',
    ', dont {n} coups à trouver toi-même' => ', including {n} moves to find yourself',
    'Étape {0}' => 'Step {0}',
    'Voir la réponse' => 'Show the answer',
    'Convient aussi : {0}.' => 'Also works: {0}.',
    'Jouer cette leçon' => 'Play this lesson',
    'Joue cette leçon dans l’Académie : tu trouves les coups toi-même sur l’échiquier, des indices t’aident et un compte gratuit garde ta progression.'
        => 'Play this lesson in the Academy: you find the moves yourself on the board, hints help you and a free account saves your progress.',
    'Leçon précédente' => 'Previous lesson',
    'Leçon suivante' => 'Next lesson',
    'Autres leçons' => 'More lessons',
    'À lire sur le blog' => 'On the blog',
    'Toutes les leçons' => 'All lessons',

    // Parties
    'Victoire des Blancs' => 'White wins',
    'Victoire des Noirs' => 'Black wins',
    'Partie nulle' => 'Draw',
    'Partie terminée' => 'Game over',
    'Défi d’échecs en ligne' => 'Online chess challenge',
    'Partie en direct' => 'Live game',
    '{0} cherche un adversaire' => '{0} is looking for an opponent',
    'Un joueur' => 'A player',
    '{0} contre {1}' => '{0} vs {1}',
    '(compte supprimé)' => '(deleted account)',
    '{0} sur Le Cercle ({1}). Relève le défi en un clic, sans rien installer.' => '{0} on Le Cercle ({1}). Accept the challenge in one click, with nothing to install.',
    'Partie en direct sur Le Cercle : {0} ({1}). Suis-la coup par coup.' => 'Live game on Le Cercle: {0} ({1}). Follow it move by move.',
    '{0} ({1}) : {2}. Revois la partie coup par coup sur Le Cercle.' => '{0} ({1}): {2}. Replay the game move by move on Le Cercle.',
    'Relever le défi' => 'Accept the challenge',
    'Suivre la partie en direct' => 'Watch the game live',
    'Revoir la partie' => 'Replay the game',
    'Pas de compte ? Joue en invité : un clic suffit.' => 'No account? Play as a guest: one click is enough.',
    'Aucune inscription n’est nécessaire pour regarder.' => 'No sign-up needed to watch.',
    'Je te défie aux échecs sur Le Cercle !' => 'I challenge you to a game of chess on Le Cercle!',
    '{0} — partie d’échecs sur Le Cercle' => '{0} — a game of chess on Le Cercle',
    'Inviter un ami' => 'Invite a friend',
    'Partager la partie' => 'Share the game',
    'En attente d’un adversaire' => 'Waiting for an opponent',
    '{0} — partie d’échecs' => '{0} — chess game',
    'Coups joués' => 'Moves played',

    // Aide
    'Aide et questions fréquentes' => 'Help and frequently asked questions',
    'Comment jouer sur Le Cercle : compte ou invité, parties en ligne, pendule, tournois, règles. Les réponses aux questions fréquentes.'
        => 'How to play on Le Cercle: account or guest, online games, clock, tournaments, rules. Answers to frequently asked questions.',
    'Le Cercle se joue dans le navigateur, sans rien installer, et sans inscription pour jouer. Voici les réponses aux questions les plus posées.'
        => 'You play on Le Cercle in your browser, with nothing to install and no need to sign up. Here are the answers to the most common questions.',
    'Ouvrir l’aide complète' => 'Open the full help page',

    // Confidentialité et conditions d'utilisation
    'Confidentialité' => 'Privacy',
    'Politique de confidentialité' => 'Privacy policy',
    'Conditions d’utilisation' => 'Terms of use',
    'Dernière mise à jour : {0}' => 'Last updated: {0}',
    'Quelles données Le Cercle garde, à quoi elles servent, pendant combien de temps, et comment les consulter ou les faire effacer.'
        => 'What data Le Cercle keeps, what it is used for, for how long, and how to see it or have it erased.',
    'Les règles du Cercle, club d’échecs en ligne gratuit : compte, fair-play, messages, modération, contact et hébergeur.'
        => 'The rules of Le Cercle, a free online chess club: account, fair play, messages, moderation, contact and host.',

    // Partage
    'Partager sur {0}' => 'Share on {0}',
    'Lien copié' => 'Link copied',
    'Copie impossible' => 'Couldn’t copy',
    'Copier le lien' => 'Copy the link',

    // Échiquier décrit à un lecteur d'écran
    'Échiquier.' => 'Chessboard.',
    'Blancs : {0}.' => 'White: {0}.',
    'Noirs : {0}.' => 'Black: {0}.',
    ' ; ' => '; ',
    'Trait aux Blancs.' => 'White to move.',
    'Trait aux Noirs.' => 'Black to move.',
    'roi' => 'king',
    'rois' => 'kings',
    'dame' => 'queen',
    'dames' => 'queens',
    'tour' => 'rook',
    'tours' => 'rooks',
    'fou' => 'bishop',
    'fous' => 'bishops',
    'cavalier' => 'knight',
    'cavaliers' => 'knights',
    'pion' => 'pawn',
    'pions' => 'pawns',

    // E-mails (src/Infra/Mail/)
    'Bonjour {0},' => 'Hello {0},',
    'Confirme ton adresse e-mail · Le Cercle' => 'Confirm your email address · Le Cercle',
    'Bienvenue au Cercle ! Pour confirmer ton adresse e-mail et ouvrir les messages privés et les tournois, ouvre ce lien (valable 48 heures) :'
        => 'Welcome to Le Cercle! To confirm your email address and unlock private messages and tournaments, follow this link (valid for 48 hours):',
    'Si tu n\'as pas créé de compte sur {0}, ignore simplement ce message.'
        => 'If you haven’t created an account on {0}, simply ignore this message.',
    'Choisis un nouveau mot de passe · Le Cercle' => 'Choose a new password · Le Cercle',
    'Pour choisir un nouveau mot de passe, ouvre ce lien (valable une heure, une seule fois) :'
        => 'To choose a new password, follow this link (valid for one hour, for one use only):',
    'Si tu n\'as rien demandé, ignore ce message : ton mot de passe ne change pas.'
        => 'If you didn’t ask for this, ignore this message: your password stays the same.',
];
