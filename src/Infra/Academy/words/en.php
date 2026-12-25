<?php

declare(strict_types=1);

// Leçons de l'Académie en anglais (docs/architecture/langues.md). Une leçon : son nom dans l'adresse de sa page publique, puis
// ses textes, le français de la base servant de clé : un texte modifié par l'administration reste français jusqu'à sa traduction.
// Règles : pièces en notation anglaise (K, Q, R, B, N), mêmes cases et mêmes coups que le texte français, apostrophe ’.
return [
    'mat-du-couloir' => [
        'slug' => 'back-rank-mate',
        'texts' => [
            'Le mat du couloir' => 'The back-rank mate',
            'Un roi enfermé derrière ses propres pions peut être maté sur sa dernière rangée.' =>
                'A king shut in behind its own pawns can be mated on its back rank.',
            'Les deux rois se sont abrités derrière trois pions intacts. C\'est un bon abri contre les attaques de face, mais il a un défaut : le roi n\'a aucune case de fuite vers l\'avant.' =>
                'Both kings have taken shelter behind three intact pawns. It is a good shelter against frontal attacks, but it has one flaw: the king has no escape square in front of it.',
            'Chez les Noirs, seule la tour a8 surveille la huitième rangée. Si elle s\'en va, le roi g8 ne peut compter que sur lui-même.' =>
                'For Black, only the rook on a8 guards the eighth rank. If it leaves, the king on g8 is on its own.',
            'Les Noirs, gourmands, prennent le pion a2. Leur tour quitte la dernière rangée.' =>
                'Black gets greedy and takes the a2 pawn. The rook leaves the back rank.',
            'À toi : les Blancs matent en un coup. Trouve-le.' => 'Your turn: White mates in one move. Find it.',
            'Le roi noir ne peut pas avancer : ses propres pions lui barrent la route.' =>
                'The black king cannot move forward: its own pawns are in the way.',
            'Échec et mat : les pions f7, g7 et h7 enferment le roi, et rien ne peut s\'interposer. Pour s\'en prémunir, on ménage une case de fuite au bon moment (h6 ou g6 pour les Noirs) ou on garde une pièce sur la dernière rangée.' =>
                'Checkmate: the pawns on f7, g7 and h7 shut the king in, and nothing can block the check. To guard against it, make an escape square at the right moment (h6 or g6 for Black) or keep a piece on the back rank.',
        ],
    ],
    'la-fourchette' => [
        'slug' => 'fork',
        'texts' => [
            'La fourchette' => 'The fork',
            'Une pièce qui en attaque deux à la fois gagne souvent du matériel. Le cavalier y excelle.' =>
                'A piece that attacks two others at once often wins material. The knight excels at it.',
            'Une fourchette est une attaque simultanée contre deux pièces adverses. L\'adversaire ne peut en sauver qu\'une. Le cavalier est la pièce qui fait le plus souvent des fourchettes : ses attaques en L sont difficiles à voir venir.' =>
                'A fork is an attack on two enemy pieces at the same time. Your opponent can only save one of them. The knight is the piece that forks most often: its L-shaped attacks are hard to see coming.',
            'Le cavalier b5 est à un saut de c7, case vide du camp noir. Depuis c7, il attaquerait le roi e8 et la tour a8.' =>
                'The knight on b5 is one jump away from c7, an empty square in Black’s camp. From c7, it would attack the king on e8 and the rook on a8.',
            'À toi : joue la fourchette.' => 'Your turn: play the fork.',
            'Cherche la case qui attaque à la fois le roi et la tour a8.' =>
                'Look for the square that attacks both the king and the rook on a8.',
            'Le roi est en échec : les Noirs doivent le sauver, et la tour reste en prise. À toi : prends-la.' =>
                'The king is in check: Black has to save it, and the rook is still hanging. Your turn: take it.',
            'La tour a8 est à portée du cavalier.' => 'The rook on a8 is within the knight’s reach.',
            'Les Blancs gagnent une tour. La fourchette la plus forte est celle qui donne échec : l\'adversaire n\'a pas le temps de protéger son autre pièce. À retenir : repère les cases d\'où ton cavalier attaquerait deux cibles à la fois, et protège tes pièces des cases où le sien pourrait sauter.' =>
                'White wins a rook. The strongest fork is the one that gives check: your opponent has no time to protect the other piece. Remember: look for the squares where your knight would attack two targets at once, and keep your own pieces off the squares where an enemy knight could fork them.',
        ],
    ],
    'le-clouage' => [
        'slug' => 'pin',
        'texts' => [
            'Le clouage' => 'The pin',
            'Une pièce clouée devant son roi ne peut plus bouger : on en profite pour la gagner.' =>
                'A piece pinned to its king can no longer move freely: use that to win it.',
            'Un clouage immobilise une pièce : si elle bougeait, elle exposerait une pièce plus précieuse placée derrière elle. Quand cette pièce est le roi, le clouage est absolu : la pièce clouée n\'a plus le droit de bouger du tout.' =>
                'A pin holds a piece in place: if it moved, it would expose a more valuable piece standing behind it. When that piece is the king, the pin is absolute: the pinned piece is not allowed to leave the line at all.',
            'Regarde la dame noire en d7 et le roi en e8 : ils sont sur la même diagonale, celle qui va de a4 à e8.' =>
                'Look at the black queen on d7 and the king on e8: they stand on the same diagonal, the one that runs from a4 to e8.',
            'À toi : cloue la dame sur le roi.' => 'Your turn: pin the queen to the king.',
            'Ton fou f1 peut rejoindre cette diagonale.' => 'Your bishop on f1 can reach that diagonal.',
            'La dame ne peut plus quitter la diagonale. Les Noirs n\'ont rien de mieux que de prendre le fou. À toi : reprends la dame.' =>
                'The queen can no longer leave the diagonal. Black has nothing better than to take the bishop. Your turn: take the queen back.',
            'Ton pion a4 protège le fou depuis le début.' =>
                'Your pawn on a4 has been protecting the bishop from the start.',
            'Les Blancs ont gagné la dame contre un fou. Le clouage marchait parce que la case b5 était défendue deux fois, par le pion a4 et le cavalier c3. À retenir : avant de clouer, vérifie que la pièce qui cloue est protégée.' =>
                'White has won the queen for a bishop. The pin worked because the b5 square was defended twice, by the pawn on a4 and the knight on c3. Remember: before you pin, check that the pinning piece is protected.',
        ],
    ],
    'l-enfilade' => [
        'slug' => 'skewer',
        'texts' => [
            'L\'enfilade' => 'The skewer',
            'Une attaque contre le roi oblige celui-ci à s\'écarter et livre la pièce cachée derrière lui.' =>
                'An attack on the king forces it to step aside and gives up the piece hidden behind it.',
            'L\'enfilade est un clouage à l\'envers : la pièce de devant est la plus précieuse. Quand le roi est attaqué, il doit s\'écarter, et la pièce placée derrière lui sur la même ligne est perdue.' =>
                'A skewer is a pin in reverse: the piece in front is the more valuable one. When the king is attacked, it has to step aside, and the piece behind it on the same line is lost.',
            'Le roi d5 et la dame a8 sont sur la grande diagonale, qui va de a8 à h1. Ton fou e2 est à un pas de cette diagonale.' =>
                'The king on d5 and the queen on a8 are on the long diagonal, which runs from a8 to h1. Your bishop on e2 is one step away from that diagonal.',
            'À toi : joue l\'enfilade.' => 'Your turn: play the skewer.',
            'Donne échec au roi sur la grande diagonale.' => 'Check the king along the long diagonal.',
            'Le roi a dû quitter la diagonale. À toi : prends la dame.' =>
                'The king had to leave the diagonal. Your turn: take the queen.',
            'La diagonale est libre jusqu\'en a8.' => 'The diagonal is clear all the way to a8.',
            'Les Blancs gagnent la dame. L\'enfilade fonctionne avec le fou, la tour et la dame, sur une ligne, une colonne ou une diagonale. À retenir : évite d\'aligner ton roi et ta dame sur une ligne qu\'une pièce adverse peut atteindre.' =>
                'White wins the queen. The skewer works with a bishop, a rook or a queen, along a rank, a file or a diagonal. Remember: avoid lining up your king and queen on a line that an enemy piece can reach.',
        ],
    ],
    'l-attaque-a-la-decouverte' => [
        'slug' => 'discovered-attack',
        'texts' => [
            'L\'attaque à la découverte' => 'The discovered attack',
            'Une pièce s\'écarte et démasque l\'attaque d\'une autre : deux menaces pour le prix d\'une.' =>
                'One piece steps aside and uncovers the attack of another: two threats for the price of one.',
            'Ta tour e1 vise le roi e8 sur la colonne e, mais ton propre cavalier e5 lui barre la route. Si le cavalier s\'en va, le roi sera en échec : c\'est un échec à la découverte.' =>
                'Your rook on e1 is aiming at the king on e8 down the e-file, but your own knight on e5 is in the way. If the knight leaves, the king will be in check: that is a discovered check.',
            'Le cavalier peut donc aller où il veut, puisque les Noirs devront d\'abord parer l\'échec. Cherche une case où il attaque une grosse pièce sans pouvoir être pris tout de suite.' =>
                'So the knight can go wherever it likes, since Black will have to deal with the check first. Look for a square where it attacks a major piece and cannot be taken straight away.',
            'À toi : joue l\'échec à la découverte qui gagne la dame.' =>
                'Your turn: play the discovered check that wins the queen.',
            'Depuis c6, le cavalier attaque d8.' => 'From c6, the knight attacks d8.',
            'Les Noirs ont paré l\'échec en interposant leur fou. À toi : prends la dame.' =>
                'Black has blocked the check with the bishop. Your turn: take the queen.',
            'La dame d8 est toujours attaquée.' => 'The queen on d8 is still under attack.',
            'Les Blancs gagnent la dame. Attention : 1.Cxf7+ attaquait aussi la dame, mais le roi aurait repris le cavalier en sortant de la colonne e. Quand la pièce qui part donne elle aussi échec, on parle d\'échec double : seul le roi peut alors bouger. À retenir : quand une de tes pièces en masque une autre, regarde ce qu\'elle découvrirait en bougeant.' =>
                'White wins the queen. Be careful: 1.Nxf7+ also attacked the queen, but the king would have taken the knight as it left the e-file. When the piece that moves away gives check too, it is called a double check: then only the king can move. Remember: when one of your pieces stands in front of another, look at what it would uncover by moving.',
        ],
    ],
    'le-mat-a-l-etouffee' => [
        'slug' => 'smothered-mate',
        'texts' => [
            'Le mat à l\'étouffée' => 'The smothered mate',
            'Un cavalier mate un roi entouré de ses propres pièces, après un sacrifice de dame.' =>
                'A knight mates a king surrounded by its own pieces, after a queen sacrifice.',
            'Le roi noir est dans le coin, derrière ses pions g7 et h7. Un roi aussi bien entouré n\'a pas de case de fuite : un cavalier peut suffire à le mater. La dame c4 et le cavalier g5 vont travailler ensemble.' =>
                'The black king is in the corner, behind its pawns on g7 and h7. A king this well surrounded has no escape square: a knight may be enough to mate it. The queen on c4 and the knight on g5 are going to work together.',
            'À toi : commence par un échec de cavalier.' => 'Your turn: start with a knight check.',
            'Cherche la case d\'où le cavalier attaque h8.' =>
                'Look for the square from which the knight attacks h8.',
            'Le roi a dû aller en g8. À toi : un échec double, du cavalier et de la dame à la fois.' =>
                'The king had to go to g8. Your turn: a double check, from the knight and the queen at once.',
            'En s\'écartant, le cavalier découvre la diagonale de la dame c4 vers g8.' =>
                'By stepping aside, the knight opens the diagonal from the queen on c4 to g8.',
            'Contre un échec double, seul le roi peut bouger. Il revient en h8 (en f8, Df7 serait mat). À toi : sacrifie ta dame.' =>
                'Against a double check, only the king can move. It goes back to h8 (on f8, Qf7 would be mate). Your turn: sacrifice your queen.',
            'Donne échec sur la seule case libre à côté du roi.' =>
                'Give check on the only free square next to the king.',
            'La tour a pris la dame, et le roi s\'est enfermé tout seul. À toi : mate en un coup.' =>
                'The rook took the queen, and the king has shut itself in. Your turn: mate in one move.',
            'Le cavalier retourne sur une case d\'où il attaque h8.' =>
                'The knight returns to a square from which it attacks h8.',
            'Échec et mat : le roi est entouré de sa tour et de ses pions, et personne ne peut prendre le cavalier. On appelle ce schéma le mat de Philidor, ou mat à l\'étouffée. À retenir : un roi sans case de fuite est vulnérable aux échecs de cavalier.' =>
                'Checkmate: the king is surrounded by its rook and its pawns, and nothing can take the knight. This pattern is known as Philidor’s mate, or the smothered mate. Remember: a king with no escape square is vulnerable to knight checks.',
        ],
    ],
    'le-mat-de-l-escalier' => [
        'slug' => 'ladder-mate',
        'texts' => [
            'Le mat de l\'escalier' => 'The ladder mate',
            'Deux tours repoussent le roi rangée après rangée jusqu\'au bord de l\'échiquier.' =>
                'Two rooks drive the king back, rank after rank, to the edge of the board.',
            'Deux tours matent un roi seul sans l\'aide de leur roi. L\'une coupe une rangée, l\'autre donne échec sur la suivante : le roi doit reculer d\'une rangée à chaque coup, comme on descend un escalier. Ici, la tour a4 interdit déjà la quatrième rangée au roi f5.' =>
                'Two rooks can mate a lone king without any help from their own king. One cuts off a rank, the other gives check on the next: the king has to step back one rank with every move, as if down a ladder. Here, the rook on a4 already keeps the king on f5 off the fourth rank.',
            'La tour b1 donne échec sur la cinquième rangée. Le roi recule en sixième.' =>
                'The rook on b1 gives check on the fifth rank. The king steps back to the sixth.',
            'À toi : la tour a4 passe devant et donne échec sur la sixième rangée.' =>
                'Your turn: the rook on a4 moves ahead and gives check on the sixth rank.',
            'La tour b5 coupe maintenant la cinquième rangée.' => 'The rook on b5 now cuts off the fifth rank.',
            'À toi : continue l\'escalier.' => 'Your turn: carry on down the ladder.',
            'La tour b5 monte d\'une rangée de plus que la tour a6.' =>
                'The rook on b5 goes one rank further than the rook on a6.',
            'Le roi est sur la dernière rangée. À toi : mate en un coup.' =>
                'The king is on its last rank. Your turn: mate in one move.',
            'La tour a6 donne échec sur la huitième rangée, la tour b7 garde la septième.' =>
                'The rook on a6 gives check on the eighth rank, the rook on b7 guards the seventh.',
            'Échec et mat. Les tours restent loin du roi pour qu\'il ne puisse pas les attaquer : si le roi s\'approche de l\'une d\'elles, on la déplace à l\'autre bout de la rangée. À retenir : une tour coupe, l\'autre donne échec, et elles changent de rôle à chaque marche.' =>
                'Checkmate. The rooks stay far from the king so that it cannot attack them: if the king comes close to one of them, move it to the other end of the rank. Remember: one rook cuts off, the other gives check, and they swap roles at every rung.',
        ],
    ],
    'la-prise-en-passant' => [
        'slug' => 'en-passant',
        'texts' => [
            'La prise en passant' => 'En passant',
            'Un pion qui avance de deux cases pour éviter un pion adverse peut quand même être pris.' =>
                'A pawn that advances two squares to slip past an enemy pawn can still be taken.',
            'Un pion qui part de sa case initiale peut avancer de deux cases. S\'il arrive ainsi à côté d\'un pion adverse, ce pion peut le prendre comme s\'il n\'avait avancé que d\'une case. C\'est la prise en passant.' =>
                'A pawn leaving its starting square may advance two squares. If that brings it right next to an enemy pawn, that pawn can take it as if it had advanced only one square. This is capturing en passant.',
            'Ton pion e5 est sur la cinquième rangée. Le pion noir d7 avance de deux cases et se place à côté de lui.' =>
                'Your e5 pawn is on the fifth rank. The black pawn on d7 advances two squares and lands right next to it.',
            'À toi : prends le pion d5 en passant.' => 'Your turn: take the d5 pawn en passant.',
            'Ton pion e5 prend en diagonale, vers la case que le pion noir a sautée.' =>
                'Your e5 pawn takes diagonally, onto the square the black pawn jumped over.',
            'Le pion noir f7 fait la même chose, à côté de ton pion g5. À toi : prends-le en passant.' =>
                'The black pawn on f7 does the same, next to your g5 pawn. Your turn: take it en passant.',
            'Ton pion g5 va en f6 et le pion f5 disparaît.' => 'Your g5 pawn goes to f6 and the f5 pawn disappears.',
            'La prise en passant n\'est permise qu\'au coup qui suit immédiatement l\'avance de deux cases. Si tu attends un coup, le droit est perdu. À retenir : quand un pion adverse passe à côté du tien, demande-toi tout de suite si la prise en passant t\'arrange.' =>
                'Capturing en passant is only allowed on the move right after the two-square advance. If you wait a move, the right is lost. Remember: when an enemy pawn slips past yours, ask yourself straight away whether taking en passant suits you.',
        ],
    ],
    'la-promotion' => [
        'slug' => 'promotion',
        'texts' => [
            'La promotion' => 'Promotion',
            'Un pion qui atteint la dernière rangée devient la pièce de ton choix, pas forcément une dame.' =>
                'A pawn that reaches the last rank becomes the piece of your choice, not necessarily a queen.',
            'Un pion qui atteint la dernière rangée est remplacé par une dame, une tour, un fou ou un cavalier, au choix. La dame est la plus forte, et on la choisit presque toujours.' =>
                'A pawn that reaches the last rank is replaced by a queen, a rook, a bishop or a knight, as you choose. The queen is the strongest, and it is almost always the one to pick.',
            'Ton pion e7 est prêt à promouvoir. Mais la dame noire c7 l\'attaque, et une dame en e8 ne donnerait pas échec. Regarde où se trouvent le roi g7 et la dame c7.' =>
                'Your e7 pawn is ready to promote. But the black queen on c7 is attacking it, and a queen on e8 would not give check. Look at where the king on g7 and the queen on c7 are standing.',
            'À toi : promeus en la pièce qui attaque à la fois le roi et la dame.' =>
                'Your turn: promote to the piece that attacks both the king and the queen.',
            'Depuis e8, quelle pièce attaque g7 et c7 ?' => 'From e8, which piece attacks g7 and c7?',
            'Le roi devait sortir d\'échec. À toi : prends la dame.' =>
                'The king had to get out of check. Your turn: take the queen.',
            'Le cavalier e8 attaque toujours c7.' => 'The knight on e8 still attacks c7.',
            'Le cavalier gagne la dame. Une promotion en dame aurait laissé les Noirs avec leur propre dame. Promouvoir en une autre pièce s\'appelle une sous-promotion : on la choisit pour une fourchette, comme ici, ou pour éviter un pat. À retenir : avant de promouvoir, regarde ce que chaque pièce ferait sur la case.' =>
                'The knight wins the queen. Promoting to a queen would have left Black with a queen too. Promoting to another piece is called underpromotion: you choose it for a fork, as here, or to avoid stalemate. Remember: before you promote, look at what each piece would do on that square.',
        ],
    ],
    'la-regle-du-carre' => [
        'slug' => 'rule-of-the-square',
        'texts' => [
            'La règle du carré' => 'The rule of the square',
            'Un roi peut-il rattraper un pion qui court à la promotion ? Il suffit de tracer un carré.' =>
                'Can a king catch a pawn that is running to promote? All you need is to draw a square.',
            'Le pion noir c5 court vers c1. Ton roi h6 peut-il l\'arrêter ? Plutôt que de compter les coups, trace un carré : de c5 jusqu\'à c1, puis autant de cases vers ton roi, jusqu\'à g1 et g5. Si ton roi peut entrer dans ce carré, il rattrape le pion.' =>
                'The black pawn on c5 is running to c1. Can your king on h6 stop it? Rather than counting moves, draw a square: from c5 down to c1, then the same number of squares towards your king, as far as g1 and g5. If your king can step into that square, it catches the pawn.',
            'À toi : entre dans le carré.' => 'Your turn: step into the square.',
            'Le carré va de la colonne c à la colonne g, et de la rangée 1 à la rangée 5.' =>
                'The square runs from the c-file to the g-file, and from rank 1 to rank 5.',
            'Le pion a avancé, le carré a rétréci : il va maintenant de c4 à f1. À toi : reste dedans.' =>
                'The pawn has advanced and the square has shrunk: it now runs from c4 to f1. Your turn: stay inside it.',
            'Le carré s\'arrête à la colonne f et à la rangée 4.' => 'The square stops at the f-file and at rank 4.',
            'À toi : le carré va de c3 à e1.' => 'Your turn: the square runs from c3 to e1.',
            'Une seule case de la colonne e est dans le carré et à ta portée.' =>
                'Only one square on the e-file is both inside the square and within your reach.',
            'À toi : arrête le pion.' => 'Your turn: stop the pawn.',
            'Ton roi doit contrôler la case de promotion c1.' => 'Your king has to control the promotion square, c1.',
            'À toi : prends la nouvelle dame.' => 'Your turn: take the new queen.',
            'Ton roi est à côté d\'elle.' => 'Your king is right next to it.',
            'Le roi a rattrapé le pion : la partie est nulle. Si le pion avance de deux cases depuis sa case de départ, trace le carré depuis la case d\'arrivée. À retenir : la règle du carré te dit en un coup d\'œil si un pion passé peut être rattrapé.' =>
                'The king caught the pawn: the game is a draw. If the pawn can still advance two squares from its starting square, draw the square from where it lands. Remember: the rule of the square tells you at a glance whether a passed pawn can be caught.',
        ],
    ],
    'partie-de-l-opera' => [
        'slug' => 'opera-game',
        'texts' => [
            'La partie de l\'Opéra' => 'The Opera Game',
            'Paris, 1858 : Paul Morphy bat le duc de Brunswick et le comte Isouard en développant ses pièces plus vite qu\'eux.' =>
                'Paris, 1858: Paul Morphy beats the Duke of Brunswick and Count Isouard by developing his pieces faster than they do.',
            'Paris, 1858, dans une loge de l\'Opéra pendant une représentation. Paul Morphy, avec les Blancs, affronte deux amateurs qui jouent ensemble. Les Noirs choisissent la défense Philidor (2...d6), solide mais passive.' =>
                'Paris, 1858, in a box at the Opera during a performance. Paul Morphy, playing White, faces two amateurs who are playing as a team. Black chooses the Philidor Defence (2...d6), solid but passive.',
            'Les Noirs clouent le cavalier, puis l\'échangent contre leur fou. Morphy reprend avec la dame : il a désormais deux fous et une dame active, et il est en avance de développement.' =>
                'Black pins the knight, then gives up the bishop for it. Morphy recaptures with the queen: he now has two bishops and an active queen, and he is ahead in development.',
            'Le fou c4 et la dame f3 menacent le mat en f7. Les Noirs parent en plaçant leur cavalier en f6, qui bouche la colonne f.' =>
                'The bishop on c4 and the queen on f3 threaten mate on f7. Black defends by putting the knight on f6, where it blocks the f-file.',
            'À toi : Morphy joue un coup de dame qui attaque deux points faibles à la fois. Lequel ?' =>
                'Your turn: Morphy plays a queen move that attacks two weak points at once. Which one?',
            'La dame peut viser f7 et b7 en même temps.' => 'The queen can aim at f7 and b7 at the same time.',
            'Plutôt que de prendre le pion b7, Morphy continue à sortir ses pièces. Les Noirs, eux, jouent des coups de pions et n\'ont toujours développé ni leur fou f8 ni leur cavalier b8.' =>
                'Instead of taking the b7 pawn, Morphy keeps bringing out his pieces. Black, meanwhile, makes pawn moves and still has not developed the bishop on f8 or the knight on b8.',
            'Morphy sacrifie un cavalier pour ouvrir les lignes vers le roi noir, resté au centre. Le fou donne échec et cloue le cavalier d7.' =>
                'Morphy sacrifices a knight to open lines towards the black king, still in the centre. The bishop gives check and pins the knight on d7.',
            'À toi : en un seul coup, les Blancs mettent leur roi à l\'abri et amènent une tour sur la colonne d ouverte.' =>
                'Your turn: in a single move, White gets the king to safety and brings a rook to the open d-file.',
            'Pense au roque, du côté de la dame.' => 'Think of castling queenside.',
            'La tour prend en d7, la seconde tour la remplace aussitôt, puis le fou élimine le défenseur. Chaque pièce blanche participe à l\'attaque.' =>
                'The rook takes on d7, the second rook replaces it at once, then the bishop removes the defender. Every white piece joins the attack.',
            'À toi : un sacrifice de dame force le mat. Quel est-il ?' =>
                'Your turn: a queen sacrifice forces mate. What is it?',
            'Le cavalier d7 garde la case d8 : il faut le détourner.' =>
                'The knight on d7 guards the d8 square: lure it away.',
            'À toi : le coup final.' => 'Your turn: the final move.',
            'La tour descend sur la colonne d.' => 'The rook goes down the d-file.',
        ],
    ],
    'l-immortelle' => [
        'slug' => 'immortal-game',
        'texts' => [
            'L\'Immortelle' => 'The Immortal Game',
            'Londres, 1851 : Adolf Anderssen sacrifie un fou, deux tours et sa dame, puis mate avec ses pièces mineures.' =>
                'London, 1851: Adolf Anderssen sacrifices a bishop, two rooks and his queen, then mates with his minor pieces.',
            'Londres, 1851. Adolf Anderssen, avec les Blancs, joue une partie amicale contre Lionel Kieseritzky. Il choisit le gambit du roi : 2.f4 offre un pion pour ouvrir la colonne f et prendre l\'initiative. La dame noire donne échec en h4 et prive le roi blanc du roque.' =>
                'London, 1851. Adolf Anderssen, playing White, has a friendly game against Lionel Kieseritzky. He chooses the King’s Gambit: 2.f4 offers a pawn to open the f-file and seize the initiative. The black queen gives check on h4 and stops the white king from castling.',
            'Les Noirs rendent un pion pour détourner le fou, puis harcèlent les Blancs avec leur dame et leur cavalier. Les Blancs, eux, développent leurs pièces.' =>
                'Black gives a pawn back to lure the bishop away, then harasses White with queen and knight. White, for his part, develops his pieces.',
            'Anderssen abandonne le fou b5 et lance ses pions sur l\'aile roi pour chasser la dame noire. Il récupère le pion f4 et sort ses dernières pièces.' =>
                'Anderssen abandons the bishop on b5 and pushes his kingside pawns to chase the black queen. He wins back the f4 pawn and brings out his last pieces.',
            'À toi : Anderssen ignore la menace sur sa tour g1 et joue un cavalier qui attaque la dame noire.' =>
                'Your turn: Anderssen ignores the threat to his rook on g1 and makes a knight move that attacks the black queen.',
            'Ton cavalier c3 a une case centrale à sa portée.' => 'Your knight on c3 can reach a central square.',
            'La dame noire attaque la tour a1. À toi : Anderssen donne aussi sa tour g1, pour couper le roi noir de sa défense.' =>
                'The black queen attacks the rook on a1. Your turn: Anderssen gives up his rook on g1 as well, to cut the black king off from its defenders.',
            'Ton fou f4 peut contrôler f8 et attaquer le fou c5.' =>
                'Your bishop on f4 can control f8 and attack the bishop on c5.',
            'Les Blancs poussent leur pion e, qui coupe la dame noire de la défense de g7. Elle prend la seconde tour avec échec.' =>
                'White pushes the e-pawn, which cuts the black queen off from the defence of g7. It takes the second rook with check.',
            'Les Blancs n\'ont plus que leur dame, deux fous et deux cavaliers. À toi : commence l\'attaque finale par un échec.' =>
                'White has only the queen, two bishops and two knights left. Your turn: start the final attack with a check.',
            'Le cavalier f5 prend un pion avec échec.' => 'The knight on f5 takes a pawn with check.',
            'À toi : sacrifie la dame.' => 'Your turn: sacrifice the queen.',
            'La dame donne échec en f6 ; si le cavalier la prend, la case e7 se libère.' =>
                'The queen gives check on f6; if the knight takes it, the e7 square becomes free.',
            'À toi : mate en un coup.' => 'Your turn: mate in one move.',
            'Ton fou d6 donne le dernier échec.' => 'Your bishop on d6 gives the final check.',
            'Échec et mat. Anderssen a donné un fou, deux tours et sa dame ; ses deux cavaliers et son fou suffisent à mater. La partie a été surnommée « l\'Immortelle » quelques années plus tard. À retenir : un roi resté au centre, face à des pièces actives, ne compte plus le matériel.' =>
                'Checkmate. Anderssen gave up a bishop, two rooks and his queen; his two knights and his bishop are enough to mate. The game was nicknamed “the Immortal” a few years later. Remember: when a king stuck in the centre faces active pieces, material no longer counts.',
        ],
    ],
    'la-toujours-jeune' => [
        'slug' => 'evergreen-game',
        'texts' => [
            'La Toujours jeune' => 'The Evergreen Game',
            'Berlin, 1852 : Adolf Anderssen ouvre les lignes vers le roi noir et termine par une série d\'échecs de fou.' =>
                'Berlin, 1852: Adolf Anderssen opens lines towards the black king and finishes with a series of bishop checks.',
            'Berlin, 1852. Adolf Anderssen, avec les Blancs, joue une partie amicale contre Jean Dufresne. Il choisit le gambit Evans : 4.b4 offre un pion pour gagner du temps et occuper le centre.' =>
                'Berlin, 1852. Adolf Anderssen, playing White, has a friendly game against Jean Dufresne. He chooses the Evans Gambit: 4.b4 offers a pawn to gain time and occupy the centre.',
            'Les Noirs gardent leurs pions de plus, mais leur roi reste au centre. Les Blancs placent leurs pièces face à lui : dame en a4, tour en e1, fou en a3 qui empêche le petit roque.' =>
                'Black holds on to the extra pawns, but the king stays in the centre. White lines the pieces up against it: queen on a4, rook on e1, bishop on a3, which prevents kingside castling.',
            'À toi : Anderssen sacrifie un cavalier pour ouvrir la colonne g et la grande diagonale.' =>
                'Your turn: Anderssen sacrifices a knight to open the g-file and the long diagonal.',
            'Ton cavalier e4 donne échec.' => 'Your knight on e4 gives check.',
            'Les Noirs menacent Dxf3 avec une attaque sur g2. À toi : Anderssen ignore la menace et met une tour de plus face au roi.' =>
                'Black threatens Qxf3 with an attack on g2. Your turn: Anderssen ignores the threat and brings one more rook to face the king.',
            'La colonne d est ouverte jusqu\'au pion d7 ; ta tour a1 n\'y est pas encore.' =>
                'The d-file is open as far as the pawn on d7; your rook on a1 is not there yet.',
            'Les Noirs ont pris le cavalier et menacent le mat en g2. À toi : un échec de tour ouvre le roi.' =>
                'Black has taken the knight and threatens mate on g2. Your turn: a rook check opens up the king.',
            'Ta tour e1 prend le cavalier e7.' => 'Your rook on e1 takes the knight on e7.',
            'À toi : sacrifie ta dame.' => 'Your turn: sacrifice your queen.',
            'Le pion d7 n\'est défendu que par le roi.' => 'The pawn on d7 is defended only by the king.',
            'À toi : un échec double du fou et de la tour.' =>
                'Your turn: a double check from the bishop and the rook.',
            'Le fou d3 s\'écarte et démasque la tour d1.' => 'The bishop on d3 steps aside and uncovers the rook on d1.',
            'À toi : continue avec le fou.' => 'Your turn: carry on with the bishop.',
            'Le fou revient en arrière, toujours avec échec.' => 'The bishop steps back, still with check.',
            'À toi : mate en un coup.' => 'Your turn: mate in one move.',
            'Le fou a3 entre en jeu.' => 'The bishop on a3 joins in.',
            'Échec et mat. Wilhelm Steinitz a surnommé cette partie « la Toujours jeune ». Les Noirs avaient plus de matériel, mais leur roi n\'a jamais pu quitter le centre. À retenir : contre un roi au centre, ouvrir les colonnes vaut souvent plus qu\'une pièce.' =>
                'Checkmate. Wilhelm Steinitz nicknamed this game “the Evergreen”. Black had more material, but the king was never able to leave the centre. Remember: against a king in the centre, opening files is often worth more than a piece.',
        ],
    ],
    'steinitz-von-bardeleben' => [
        'slug' => 'steinitz-vs-von-bardeleben',
        'texts' => [
            'Steinitz contre von Bardeleben' => 'Steinitz vs von Bardeleben',
            'Hastings, 1895 : Wilhelm Steinitz laisse sa tour en prise quatre fois de suite.' =>
                'Hastings, 1895: Wilhelm Steinitz leaves his rook hanging four times in a row.',
            'Hastings, 1895. Wilhelm Steinitz, premier champion du monde officiel, joue les Blancs contre Curt von Bardeleben. Partie italienne : les Blancs prennent le centre, les Noirs le contestent par d5.' =>
                'Hastings, 1895. Wilhelm Steinitz, the first official world champion, plays White against Curt von Bardeleben. Italian Game: White takes the centre, Black challenges it with d5.',
            'Les pièces s\'échangent au centre. Le roi noir n\'a pas encore roqué, et la colonne e est ouverte.' =>
                'Pieces are exchanged in the centre. The black king has not castled yet, and the e-file is open.',
            'À toi : Steinitz donne un pion pour ouvrir la case d4 à son cavalier.' =>
                'Your turn: Steinitz gives up a pawn to free the d4 square for his knight.',
            'Ton pion d4 avance et attaque c6.' => 'Your d4 pawn advances and attacks c6.',
            'Le cavalier blanc rejoint e6 par d4. Le roi noir ne peut plus roquer, et il s\'abrite en f7.' =>
                'The white knight reaches e6 by way of d4. The black king can no longer castle, and it takes shelter on f7.',
            'À toi : le cavalier donne échec et libère la colonne e.' =>
                'Your turn: the knight gives check and clears the e-file.',
            'Ton cavalier e6 attaque f7 depuis une autre case.' =>
                'Your knight on e6 can attack f7 from another square.',
            'À toi : le coup célèbre. La tour se donne, mais aucune pièce noire ne peut la prendre.' =>
                'Your turn: the famous move. The rook offers itself, but no black piece can afford to take it.',
            'Ta tour e1 prend le cavalier e7 avec échec.' => 'Your rook on e1 takes the knight on e7 with check.',
            'Si le roi prend la tour, Te1+ gagne ; si la dame la prend, Txc8+ gagne une tour. La tour blanche reste en prise et continue ses échecs.' =>
                'If the king takes the rook, Re1+ wins; if the queen takes it, Rxc8+ wins a rook. The white rook stays where it can be taken and goes on giving check.',
            'Von Bardeleben a quitté la salle sans abandonner et a laissé sa pendule tourner. Steinitz a ensuite montré aux spectateurs le mat en dix coups. À retenir : une pièce en prise n\'est pas perdue si sa prise coûte plus cher.' =>
                'Von Bardeleben left the room without resigning and let his clock run. Steinitz then showed the spectators the mate in ten moves. Remember: a piece under attack is not lost if taking it costs more.',
        ],
    ],
    'rotlewi-rubinstein' => [
        'slug' => 'rotlewi-vs-rubinstein',
        'texts' => [
            'Rotlewi contre Rubinstein' => 'Rotlewi vs Rubinstein',
            'Łódź, 1907 : Akiba Rubinstein donne sa dame puis ses deux tours, et ses fous font le reste.' =>
                'Łódź, 1907: Akiba Rubinstein gives up his queen, then both his rooks, and his bishops do the rest.',
            'Łódź, 1907. Akiba Rubinstein joue les Noirs contre Georg Rotlewi. Les deux camps développent leurs fous sur les grandes diagonales, en direction des rois.' =>
                'Łódź, 1907. Akiba Rubinstein plays Black against Georg Rotlewi. Both sides develop their bishops on the long diagonals, pointing at the kings.',
            'Les Noirs échangent un cavalier, puis les Blancs avancent leurs pions au centre. Ils perdent du temps, et les diagonales noires s\'ouvrent vers le roi blanc.' =>
                'Black exchanges a knight, then White pushes pawns in the centre. That loses time, and Black’s diagonals open up towards the white king.',
            'À toi : Rubinstein lance son cavalier vers le roi blanc. Il menace Dh4, avec mat sur h2.' =>
                'Your turn: Rubinstein sends his knight towards the white king. He threatens Qh4, with mate on h2.',
            'Ton cavalier f6 peut sauter près du roi.' => 'Your knight on f6 can jump close to the king.',
            'Les Noirs jouent Dh4, et les Blancs répondent g3. À toi : laisse la dame en prise et donne une tour.' =>
                'Black plays Qh4, and White replies g3. Your turn: leave the queen hanging and give up a rook.',
            'Ta tour c8 prend le cavalier c3, qui défendait le fou e4.' =>
                'Your rook on c8 takes the knight on c3, which was defending the bishop on e4.',
            'Les Blancs ont pris la dame. À toi : donne la seconde tour.' =>
                'White has taken the queen. Your turn: give up the second rook.',
            'Ta tour d8 envahit la deuxième rangée et attaque la dame.' =>
                'Your rook on d8 invades the second rank and attacks the queen.',
            'À toi : prends le fou e4, avec échec.' => 'Your turn: take the bishop on e4, with check.',
            'Ton fou b7 a maintenant la grande diagonale libre.' =>
                'Your bishop on b7 now has the long diagonal to itself.',
            'À toi : le dernier coup. Le mat en h2 sera imparable.' =>
                'Your turn: the last move. Mate on h2 will be unstoppable.',
            'Ta dernière tour, celle de c3, rejoint l\'attaque.' => 'Your last rook, the one on c3, joins the attack.',
            'Les Blancs abandonnent : Txh2 sera mat, et rien ne l\'empêche. Les fous b6 et e4, sur les deux grandes diagonales, tiennent le roi blanc. À retenir : des fous qui visent le roi depuis loin valent plus que des pièces lourdes inactives.' =>
                'White resigns: Rxh2 will be mate, and nothing prevents it. The bishops on b6 and e4, on two long diagonals, hold the white king in place. Remember: bishops that aim at the king from afar are worth more than idle heavy pieces.',
        ],
    ],
    'reti-tartakower' => [
        'slug' => 'reti-vs-tartakower',
        'texts' => [
            'Réti contre Tartakower' => 'Réti vs Tartakower',
            'Vienne, 1910 : en onze coups, Richard Réti sacrifie sa dame et mate avec deux pièces.' =>
                'Vienna, 1910: in eleven moves, Richard Réti sacrifices his queen and mates with two pieces.',
            'Vienne, 1910. Richard Réti, avec les Blancs, affronte Savielly Tartakower. Défense Caro-Kann : les Noirs échangent au centre.' =>
                'Vienna, 1910. Richard Réti, playing White, faces Savielly Tartakower. Caro-Kann Defence: Black exchanges in the centre.',
            'Les Blancs placent leur dame en d3, un coup inhabituel. Les Noirs ouvrent le jeu, prennent le pion e5 avec leur dame, puis le cavalier e4.' =>
                'White puts the queen on d3, an unusual move. Black opens up the game, takes the e5 pawn with the queen, then the knight on e4.',
            'Les Noirs ont un cavalier de plus, mais la colonne d est ouverte devant leur roi. À toi : sacrifie ta dame.' =>
                'Black is a knight up, but the d-file is open in front of the king. Your turn: sacrifice your queen.',
            'Ta dame d3 descend jusqu\'au bout de la colonne d.' => 'Your queen on d3 goes all the way down the d-file.',
            'À toi : un échec double ; mat au coup suivant.' => 'Your turn: a double check, then mate on the next move.',
            'Le fou d2 s\'écarte et démasque la tour d1.' => 'The bishop on d2 steps aside and uncovers the rook on d1.',
            'À toi : mate en un coup.' => 'Your turn: mate in one move.',
            'Le fou retourne vers la colonne d.' => 'The bishop goes back towards the d-file.',
            'Échec et mat : la tour d1 garde la colonne d, le fou d8 contrôle c7, et les pièces noires enferment leur propre roi. Si le roi était allé en e8, Td8 matait aussi. À retenir : un roi resté au centre devant une colonne ouverte est en danger, même avec du matériel en plus.' =>
                'Checkmate: the rook on d1 guards the d-file, the bishop on d8 controls c7, and Black’s pieces shut in their own king. If the king had gone to e8, Rd8 was mate too. Remember: a king stuck in the centre facing an open file is in danger, even with extra material.',
        ],
    ],
    'la-chasse-au-roi' => [
        'slug' => 'king-hunt',
        'texts' => [
            'La chasse au roi' => 'The king hunt',
            'Londres, 1912 : Edward Lasker sacrifie sa dame et poursuit le roi noir de g8 jusqu\'en g1.' =>
                'London, 1912: Edward Lasker sacrifices his queen and chases the black king from g8 to g1.',
            'Londres, 1912. Edward Lasker, avec les Blancs, affronte Sir George Thomas. Les Noirs jouent une défense hollandaise ; les Blancs échangent leur fou de cases noires contre le cavalier f6, le meilleur défenseur du roi.' =>
                'London, 1912. Edward Lasker, playing White, faces Sir George Thomas. Black plays a Dutch Defence; White exchanges the dark-squared bishop for the knight on f6, the king’s best defender.',
            'Les Noirs roquent. La dame blanche vient en h5, le fou d3 vise h7.' =>
                'Black castles. The white queen comes to h5, the bishop on d3 aims at h7.',
            'À toi : sacrifie ta dame.' => 'Your turn: sacrifice your queen.',
            'Le pion h7 est attaqué par ta dame et ton fou.' =>
                'The h7 pawn is attacked by your queen and your bishop.',
            'À toi : un échec double force le roi à sortir.' => 'Your turn: a double check forces the king out.',
            'Le cavalier e4 prend le fou f6 et démasque le fou d3.' =>
                'The knight on e4 takes the bishop on f6 and uncovers the bishop on d3.',
            'Les Blancs poursuivent le roi avec leurs cavaliers, leurs pions et leur fou. Il traverse tout l\'échiquier.' =>
                'White chases the king with knights, pawns and bishop. It crosses the whole board.',
            'Le roi noir est arrivé sur la première rangée. À toi : mate en un coup.' =>
                'The black king has reached the first rank. Your turn: mate in one move.',
            'Ton propre roi peut donner le dernier échec, par une découverte.' =>
                'Your own king can give the final check: a discovered check.',
            'Échec et mat. Lasker a joué 18.Rd2# ; le grand roque 18.O-O-O# matait aussi. Le roi noir a été mené de g8 jusqu\'en g1. À retenir : un échec double laisse au roi une seule réponse, bouger, et ouvre la voie à une poursuite.' =>
                'Checkmate. Lasker played 18.Kd2#; castling queenside, 18.O-O-O#, was mate too. The black king was driven from g8 all the way to g1. Remember: a double check leaves the king only one answer, to move, and opens the way for a chase.',
        ],
    ],
    'levitsky-marshall' => [
        'slug' => 'levitsky-vs-marshall',
        'texts' => [
            'Levitsky contre Marshall' => 'Levitsky vs Marshall',
            'Breslau, 1912 : Frank Marshall offre sa dame à trois pièces à la fois, et les Blancs abandonnent.' =>
                'Breslau, 1912: Frank Marshall offers his queen to three pieces at once, and White resigns.',
            'Breslau, 1912. Frank Marshall joue les Noirs contre Stepan Levitsky. Les Noirs développent leurs pièces vite, quitte à accepter un pion isolé en d5.' =>
                'Breslau, 1912. Frank Marshall plays Black against Stepan Levitsky. Black develops quickly, even at the cost of an isolated pawn on d5.',
            'La colonne f est ouverte pour les tours noires. Le jeu s\'anime, et les Noirs ramassent un pion.' =>
                'The f-file is open for the black rooks. The game livens up, and Black picks up a pawn.',
            'À toi : prends le fou h3.' => 'Your turn: take the bishop on h3.',
            'Ta tour h6 est sur la colonne h.' => 'Your rook on h6 is on the h-file.',
            'La tour blanche attaque ta dame. À toi : le coup de la « pluie d\'or ».' =>
                'The white rook attacks your queen. Your turn: the “shower of gold” move.',
            'Place ta dame là où trois pièces blanches peuvent la prendre.' =>
                'Put your queen where three white pieces can take it.',
            'Les Blancs abandonnent. Si 24.hxg3, Ce2# ; si 24.fxg3, Ce2+ 25.Rh1 Txf1# ; si 24.Dxg3, Ce2+ suivi de Cxg3 gagne une pièce. Selon la légende, les spectateurs ont jeté des pièces d\'or sur l\'échiquier. À retenir : un sacrifice se juge à ce qui arrive après chaque prise possible.' =>
                'White resigns. If 24.hxg3, Ne2#; if 24.fxg3, Ne2+ 25.Kh1 Rxf1#; if 24.Qxg3, Ne2+ followed by Nxg3 wins a piece. Legend has it that the spectators threw gold coins onto the board. Remember: judge a sacrifice by what happens after each possible capture.',
        ],
    ],
    'botvinnik-capablanca' => [
        'slug' => 'botvinnik-vs-capablanca',
        'texts' => [
            'Botvinnik contre Capablanca' => 'Botvinnik vs Capablanca',
            'Pays-Bas, 1938 : Mikhaïl Botvinnik bat l\'ancien champion du monde par un sacrifice de fou, puis un pion qui avance jusqu\'à la promotion.' =>
                'The Netherlands, 1938: Mikhail Botvinnik beats the former world champion with a bishop sacrifice, then a pawn that advances to promotion.',
            'Tournoi AVRO, Pays-Bas, 1938. Mikhaïl Botvinnik, avec les Blancs, affronte José Raúl Capablanca. Défense nimzo-indienne : les Noirs donnent leur fou contre le cavalier c3 et doublent les pions blancs.' =>
                'AVRO tournament, the Netherlands, 1938. Mikhail Botvinnik, playing White, faces José Raúl Capablanca. Nimzo-Indian Defence: Black gives up a bishop for the knight on c3 and doubles White’s pawns.',
            'Les Noirs bloquent l\'aile dame avec 14...c4 et y envoient leurs pièces. Botvinnik, lui, prépare la poussée f3 et e4 au centre.' =>
                'Black closes the queenside with 14...c4 and sends pieces there. Botvinnik, meanwhile, prepares the f3 and e4 push in the centre.',
            'Pendant que la dame noire ramasse le pion a4, les pions blancs avancent vers le roi noir.' =>
                'While the black queen picks up the a4 pawn, the white pawns advance towards the black king.',
            'Le pion e6 est solide, mais le cavalier f6 bloque l\'attaque. À toi : Botvinnik offre son fou pour détourner la dame noire.' =>
                'The e6 pawn is solid, but the knight on f6 holds up the attack. Your turn: Botvinnik offers his bishop to lure the black queen away.',
            'Ton fou b2 attaque la dame e7.' => 'Your bishop on b2 can attack the queen on e7.',
            'À toi : sacrifie ton cavalier pour éliminer le pion g6.' =>
                'Your turn: sacrifice your knight to remove the g6 pawn.',
            'Ton cavalier g3 donne échec.' => 'Your knight on g3 gives check.',
            'La dame blanche prend le cavalier f6, et le pion e6 va passer.' =>
                'The white queen takes the knight on f6, and the e6 pawn is about to run.',
            'À toi : avance le pion.' => 'Your turn: push the pawn.',
            'Le pion e6 est à deux cases de la promotion.' => 'The e6 pawn is two squares away from promotion.',
            'Les Noirs donnent des échecs pour tenter la nulle, mais le roi blanc finit par s\'abriter.' =>
                'Black gives check after check, hoping for a draw, but the white king finds shelter in the end.',
            'Capablanca abandonne : les échecs sont épuisés et le pion e7 va faire dame. À retenir : contre une position fermée, un pion passé soutenu par des pièces actives peut décider de la partie.' =>
                'Capablanca resigns: the checks have run out and the e7 pawn is going to queen. Remember: in a closed position, a passed pawn supported by active pieces can decide the game.',
        ],
    ],
    'la-partie-du-siecle' => [
        'slug' => 'game-of-the-century',
        'texts' => [
            'La partie du siècle' => 'The Game of the Century',
            'New York, 1956 : Bobby Fischer, 13 ans, sacrifie sa dame contre Donald Byrne et mate avec une tour, deux fous et un cavalier.' =>
                'New York, 1956: Bobby Fischer, aged 13, sacrifices his queen against Donald Byrne and mates with a rook, two bishops and a knight.',
            'New York, 1956. Bobby Fischer a 13 ans et joue les Noirs contre Donald Byrne, l\'un des meilleurs joueurs américains. Les Blancs prennent le centre ; Fischer, en défense Grünfeld, attaque ce centre avec ses pièces.' =>
                'New York, 1956. Bobby Fischer is 13 and plays Black against Donald Byrne, one of the best American players. White takes the centre; Fischer, in a Grünfeld Defence, attacks that centre with his pieces.',
            'Le roi blanc est encore au centre. À toi : Fischer offre son cavalier pour éliminer un défenseur du pion e4.' =>
                'The white king is still in the centre. Your turn: Fischer offers his knight to remove a defender of the e4 pawn.',
            'Ton cavalier b6 attaque le cavalier c3.' => 'Your knight on b6 attacks the knight on c3.',
            'Fischer prend le cavalier c3, puis le pion e4. Les Blancs prennent le pion e7 et attaquent la tour f8.' =>
                'Fischer takes the knight on c3, then the e4 pawn. White takes the e7 pawn and attacks the rook on f8.',
            'Ta dame est attaquée par le fou c5. À toi : Fischer la laisse en prise et joue le coup le plus célèbre de la partie.' =>
                'Your queen is attacked by the bishop on c5. Your turn: Fischer leaves it hanging and plays the most famous move of the game.',
            'Ton fou g4 peut attaquer le fou c4 et ouvrir la colonne e vers le roi blanc.' =>
                'Your bishop on g4 can attack the bishop on c4 and open the e-file towards the white king.',
            'Les Blancs ont pris la dame. À toi : commence l\'attaque par un échec.' =>
                'White has taken the queen. Your turn: start the attack with a check.',
            'Ton fou e6 prend le fou c4.' => 'Your bishop on e6 takes the bishop on c4.',
            'Fischer joue un moulinet : son cavalier et son fou se relaient pour donner échec, le cavalier ramasse le pion d4, puis le pion a7 reprend enfin le fou b6.' =>
                'Fischer plays a windmill: his knight and bishop take turns giving check, the knight picks up the d4 pawn, then the a7 pawn finally takes back the bishop on b6.',
            'Bilan : pour sa dame, Fischer a obtenu une tour, deux fous et des pions. Les Blancs n\'arrivent pas à coordonner leurs pièces, et les Noirs ramassent encore du matériel.' =>
                'The balance: for his queen, Fischer has a rook, two bishops and some pawns. White cannot get the pieces to work together, and Black picks up still more material.',
            'Les pièces noires traquent le roi blanc le long de la première rangée, de g1 à c1.' =>
                'The black pieces hunt the white king along the first rank, from g1 to c1.',
            'À toi : mate en un coup.' => 'Your turn: mate in one move.',
            'Ta tour a2 donne le dernier échec.' => 'Your rook on a2 gives the final check.',
            'Échec et mat (Fa3 matait aussi). Le journaliste Hans Kmoch a appelé cette partie « la partie du siècle ». À retenir : une dame se donne si elle rapporte assez de pièces et une attaque qui dure.' =>
                'Checkmate (Ba3 was mate too). The journalist Hans Kmoch called this game “the Game of the Century”. Remember: a queen is worth giving up if it brings enough pieces and a lasting attack.',
        ],
    ],
    'kasparov-topalov' => [
        'slug' => 'kasparov-vs-topalov',
        'texts' => [
            'Kasparov contre Topalov' => 'Kasparov vs Topalov',
            'Wijk aan Zee, 1999 : Garry Kasparov sacrifie une tour et poursuit le roi noir jusqu\'à l\'autre bout de l\'échiquier.' =>
                'Wijk aan Zee, 1999: Garry Kasparov sacrifices a rook and chases the black king to the other end of the board.',
            'Wijk aan Zee, 1999. Garry Kasparov, champion du monde, joue les Blancs contre Veselin Topalov. Défense Pirc : les Blancs roquent du côté de la dame, les Noirs aussi.' =>
                'Wijk aan Zee, 1999. Garry Kasparov, the world champion, plays White against Veselin Topalov. Pirc Defence: White castles queenside, and so does Black.',
            'Le centre s\'ouvre. Le cavalier blanc vient en a5, et les Noirs repoussent leur roi vers a7.' =>
                'The centre opens up. The white knight comes to a5, and Black moves the king back to a7.',
            'À toi : Kasparov sacrifie une tour pour ouvrir la route vers le roi noir.' =>
                'Your turn: Kasparov sacrifices a rook to open the way to the black king.',
            'Ta tour d1 prend le pion d4.' => 'Your rook on d1 takes the d4 pawn.',
            'À toi : la seconde tour entre avec échec.' => 'Your turn: the second rook comes in with check.',
            'Ta tour e1 descend sur la septième rangée.' => 'Your rook on e1 goes up to the seventh rank.',
            'Le roi noir doit avancer vers le camp blanc, chassé par les échecs.' =>
                'The black king has to walk into White’s camp, driven by the checks.',
            'Le roi noir a traversé l\'échiquier jusqu\'en d1. À toi : un coup de fou bloque la dame noire et menace de la prendre.' =>
                'The black king has crossed the board to d1. Your turn: a bishop move blocks the black queen and threatens to take it.',
            'Ton fou h3 revient sur la première rangée.' => 'Your bishop on h3 returns to the first rank.',
            'Kasparov gagne la dame et le matériel, puis Topalov abandonne.' =>
                'Kasparov wins the queen and more material, then Topalov resigns.',
            'Les Noirs abandonnent. La partie est restée l\'une des plus célèbres de Kasparov, pour son sacrifice de tour au 24e coup et la longue marche du roi noir. À retenir : un roi chassé de son abri peut être poursuivi sur tout l\'échiquier.' =>
                'Black resigns. The game remains one of Kasparov’s most famous, for its rook sacrifice on move 24 and the long march of the black king. Remember: a king driven out of its shelter can be chased across the whole board.',
        ],
    ],
    'le-mat-du-sot' => [
        'slug' => 'fools-mate',
        'texts' => [
            'Le mat du sot' => 'Fool’s mate',
            'Le mat le plus rapide possible : deux coups de pions maladroits suffisent à ouvrir le roi blanc.' =>
                'The fastest mate possible: two clumsy pawn moves are enough to open up the white king.',
            'Tu joues les Noirs. Les Blancs commencent par 1.f3, un coup qui affaiblit la diagonale entre e1 et h4. Tu réponds par 1...e5, qui libère ta dame.' =>
                'You are playing Black. White starts with 1.f3, a move that weakens the diagonal between e1 and h4. You reply 1...e5, which frees your queen.',
            'Les Blancs avancent encore un pion de l\'aile roi. La diagonale e1-h4 est désormais grande ouverte.' =>
                'White pushes another kingside pawn. The e1-h4 diagonal is now wide open.',
            'À toi : mate en un coup.' => 'Your turn: mate in one move.',
            'Ta dame peut atteindre le roi blanc par la diagonale ouverte.' =>
                'Your queen can reach the white king along the open diagonal.',
            'Échec et mat après deux coups seulement. Le roi blanc est enfermé par ses propres pièces, et rien ne peut s\'interposer sur g3. À retenir : en début de partie, évite d\'avancer les pions f et g devant ton roi.' =>
                'Checkmate after only two moves. The white king is shut in by its own pieces, and nothing can block the check on g3. Remember: early in the game, avoid pushing the f- and g-pawns in front of your king.',
        ],
    ],
    'le-coup-du-berger' => [
        'slug' => 'scholars-mate',
        'texts' => [
            'Le coup du berger' => 'The scholar’s mate',
            'Une dame et un fou contre le point f7 : le mat le plus connu des débutants, et comment l\'éviter.' =>
                'A queen and a bishop against the f7 square: the mate every beginner knows, and how to avoid it.',
            'Les Blancs sortent tôt leur fou en c4. Il vise déjà f7, la case la plus faible du camp noir : seul le roi la défend.' =>
                'White brings out the bishop to c4 early. It is already aiming at f7, the weakest square in Black’s camp: only the king defends it.',
            'La dame rejoint l\'attaque en h5. Elle menace le pion e5, mais surtout f7, où elle viendrait soutenue par le fou.' =>
                'The queen joins the attack on h5. It threatens the e5 pawn, but above all f7, where the bishop would back it up.',
            'Les Noirs veulent chasser la dame avec leur cavalier, sans voir la menace sur f7.' =>
                'Black wants to chase the queen away with the knight, and misses the threat on f7.',
            'À toi : mate en un coup.' => 'Your turn: mate in one move.',
            'La dame prend un pion défendu seulement par le roi.' =>
                'The queen takes a pawn defended only by the king.',
            'Échec et mat : le roi ne peut pas reprendre la dame, protégée par le fou c4. Pour se défendre, 3...g6 ou 3...De7 suffisaient, et la dame blanche, sortie trop tôt, aurait ensuite été chassée. À retenir : face à une dame et un fou qui visent la même case, compte les attaquants et les défenseurs.' =>
                'Checkmate: the king cannot take the queen, protected by the bishop on c4. To defend, 3...g6 or 3...Qe7 was enough, and the white queen, out too early, would then have been chased away. Remember: when a queen and a bishop aim at the same square, count the attackers and the defenders.',
        ],
    ],
    'piege-de-legal' => [
        'slug' => 'legal-trap',
        'texts' => [
            'Le piège de Légal' => 'The Légal Trap',
            'Un faux clouage, une dame offerte et un mat en trois coups.' =>
                'A false pin, a queen on offer and a mate in three moves.',
            'Ce piège porte le nom de Kermeur de Légal, joueur du café de la Régence à Paris au XVIIIe siècle. Les Noirs clouent le cavalier f3 sur la dame d1.' =>
                'This trap is named after Kermeur de Légal, who played at the Café de la Régence in Paris in the 18th century. Black pins the knight on f3 to the queen on d1.',
            'Les Blancs développent leur second cavalier. Les Noirs jouent un coup lent sur l\'aile roi, sans se méfier.' =>
                'White develops the second knight. Black plays a slow move on the kingside, suspecting nothing.',
            'À toi : le cavalier f3 semble cloué. Quel coup tend le piège ?' =>
                'Your turn: the knight on f3 looks pinned. Which move sets the trap?',
            'Le clouage n\'est pas absolu : le cavalier a le droit de quitter f3.' =>
                'The pin is not absolute: the knight is allowed to leave f3.',
            'Les Noirs ont pris la dame. À toi : commence l\'attaque par un échec.' =>
                'Black has taken the queen. Your turn: start the attack with a check.',
            'Le fou c4 vise le point f7.' => 'The bishop on c4 is aiming at the f7 square.',
            'À toi : le cavalier restant donne le mat.' => 'Your turn: the remaining knight gives mate.',
            'Cherche une case d\'où le cavalier attaque e7.' => 'Look for a square from which the knight attacks e7.',
            'Échec et mat : les deux cavaliers et le fou couvrent toutes les cases autour du roi. Les Noirs devaient prendre le cavalier (5...dxe5) et ne perdre qu\'un pion. À retenir : avant de prendre une pièce offerte, demande-toi pourquoi elle est offerte.' =>
                'Checkmate: the two knights and the bishop cover every square around the king. Black should have taken the knight (5...dxe5) and lost only a pawn. Remember: before you take a piece on offer, ask yourself why it is on offer.',
        ],
    ],
    'piege-de-blackburne' => [
        'slug' => 'blackburne-trap',
        'texts' => [
            'Le piège de Blackburne' => 'The Blackburne Trap',
            'Les Noirs abandonnent un pion e5 en apparence gratuit, et la gourmandise des Blancs finit en mat.' =>
                'Black leaves a seemingly free pawn on e5, and White’s greed ends in mate.',
            'Tu joues les Noirs. Ce piège porte le nom de Joseph Blackburne, maître anglais du XIXe siècle, qui l\'aurait tendu à des amateurs en jouant pour un shilling. Après une partie italienne, tu places ton cavalier en d4, ce qui laisse le pion e5 sans défense.' =>
                'You are playing Black. This trap is named after Joseph Blackburne, a 19th-century English master, who is said to have set it for amateurs when playing for a shilling. In an Italian Game, you put your knight on d4, which leaves the e5 pawn undefended.',
            'Les Blancs prennent le pion. Le cavalier e5 menace aussi f7.' =>
                'White takes the pawn. The knight on e5 also threatens f7.',
            'À toi : un coup de dame attaque à la fois le cavalier e5 et le pion g2.' =>
                'Your turn: a queen move attacks both the knight on e5 and the g2 pawn.',
            'Cherche une case de la cinquième rangée pour ta dame.' =>
                'Look for a square on the fifth rank for your queen.',
            'Les Blancs prennent f7 : ils attaquent ta dame et ta tour h8 en même temps. Ne te défends pas : attaque.' =>
                'White takes on f7, attacking your queen and your rook on h8 at the same time. Do not defend: attack.',
            'Le cavalier f3 est parti : plus rien ne défend le pion g2.' =>
                'The knight on f3 is gone: nothing defends the g2 pawn any more.',
            'La tour blanche a dû se mettre à l\'abri en f1. Continue avec un échec.' =>
                'The white rook had to run for safety to f1. Carry on with a check.',
            'Le pion e4 n\'est plus protégé, et sa prise met le roi en échec.' =>
                'The e4 pawn is no longer protected, and taking it puts the king in check.',
            'À toi : mate en un coup.' => 'Your turn: mate in one move.',
            'Ton cavalier d4 a une case qui donne échec et que rien ne contrôle.' =>
                'Your knight on d4 can give check from a square that White does not control.',
            'Échec et mat : le fou e2 est cloué par ta dame, et le roi est entouré de ses propres pièces. Les Blancs devaient refuser le pion avec 4.Cxd4 ou 4.O-O. À retenir : un pion offert en début de partie cache souvent un piège.' =>
                'Checkmate: the bishop on e2 is pinned by your queen, and the king is surrounded by its own pieces. White should have declined the pawn with 4.Nxd4 or 4.O-O. Remember: a pawn offered early in the game often hides a trap.',
        ],
    ],
    'piege-de-la-canne-a-peche' => [
        'slug' => 'fishing-pole-trap',
        'texts' => [
            'Le piège de la canne à pêche' => 'The Fishing Pole Trap',
            'Un cavalier offert en g4 sert d\'appât : s\'il est pris, la colonne h s\'ouvre sur le roi blanc.' =>
                'A knight offered on g4 serves as bait: if it is taken, the h-file opens onto the white king.',
            'Tu joues les Noirs dans une partie espagnole. Après le petit roque blanc, tu poses ton cavalier en g4, en apparence sans raison.' =>
                'You are playing Black in a Ruy Lopez. After White castles kingside, you put your knight on g4, seemingly for no reason.',
            'Les Blancs chassent le cavalier avec 5.h3. Tu ne le retires pas : tu le soutiens avec ton pion h. C\'est l\'appât.' =>
                'White challenges the knight with 5.h3. You do not move it away: you support it with your h-pawn. That is the bait.',
            'Les Blancs mordent à l\'hameçon : ils prennent le cavalier. Après la reprise, la colonne h est ouverte jusqu\'à ta tour h8. Les Blancs prennent ensuite le pion e5.' =>
                'White takes the bait and captures the knight. After you recapture, the h-file is open all the way to your rook on h8. White then takes the e5 pawn.',
            'À toi : place ta dame sur la colonne ouverte.' => 'Your turn: put your queen on the open file.',
            'Ta dame peut rejoindre la colonne h en une fois.' => 'Your queen can reach the h-file in one move.',
            'Les Blancs ont libéré la case f2 pour leur roi. À toi : referme la porte.' =>
                'White has freed the f2 square for the king. Your turn: shut the door.',
            'Ton pion g4 peut avancer et couper la fuite par f2.' =>
                'Your g4 pawn can advance and cut off the escape through f2.',
            'Les Blancs libèrent la case f1 pour leur roi. À toi : mate en un coup.' =>
                'White frees the f1 square for the king. Your turn: mate in one move.',
            'Ta dame descend la colonne h jusqu\'au bout, soutenue par ta tour.' =>
                'Your queen goes all the way down the h-file, supported by your rook.',
            'Échec et mat : ta dame est protégée par la tour h8, elle contrôle aussi f1 par la première rangée, et ton pion g3 contrôle f2. Les Blancs ne devaient pas prendre le cavalier : 6.d4 ou 6.d3 suffisait. À retenir : quand une pièce semble offerte devant ton roi, demande-toi ce que sa prise ouvrirait.' =>
                'Checkmate: your queen is protected by the rook on h8, it also controls f1 along the first rank, and your g3 pawn controls f2. White should not have taken the knight: 6.d4 or 6.d3 was enough. Remember: when a piece seems to be on offer in front of your king, ask yourself what taking it would open.',
        ],
    ],
    'piege-siberien' => [
        'slug' => 'siberian-trap',
        'texts' => [
            'Le piège sibérien' => 'The Siberian Trap',
            'Dans le gambit Smith-Morra, un saut de cavalier menace à la fois la dame blanche et le mat en h2.' =>
                'In the Smith-Morra Gambit, a knight jump threatens both the white queen and mate on h2.',
            'Tu joues les Noirs dans une défense sicilienne. Les Blancs offrent un pion pour se développer vite : c\'est le gambit Smith-Morra. Tu acceptes.' =>
                'You are playing Black in a Sicilian Defence. White offers a pawn to develop quickly: this is the Smith-Morra Gambit. You accept.',
            'Ta dame c7 vise la diagonale jusqu\'en h2. Les Blancs roquent, et tu sautes en g4 avec ton cavalier : avec ta dame, il attaque h2.' =>
                'Your queen on c7 aims down the diagonal at h2. White castles, and you jump to g4 with your knight: together with your queen, it attacks h2.',
            'Les Blancs chassent le cavalier avec 9.h3, un coup naturel mais fautif.' =>
                'White challenges the knight with 9.h3, a natural move but a mistake.',
            'À toi : ne retire pas le cavalier g4. Attaque la dame blanche.' =>
                'Your turn: do not move the knight on g4 away. Attack the white queen.',
            'Ton cavalier c6 peut attaquer la dame e2.' => 'Your knight on c6 can attack the queen on e2.',
            'Les Blancs ont pris ton cavalier. À toi : mate en un coup.' =>
                'White has taken your knight. Your turn: mate in one move.',
            'Ta dame et ton cavalier g4 visent la même case.' =>
                'Your queen and your knight on g4 aim at the same square.',
            'Échec et mat. Si la dame blanche avait fui en d1 ou en d3, 10...Cxf3+ aurait d\'abord éliminé le défenseur de h2, et Dh2# suivait. Et si les Blancs prennent le cavalier g4 (10.hxg4), Cxe2+ gagne leur dame. À retenir : une pièce qui en attaque deux à la fois peut décider de la partie.' =>
                'Checkmate. If the white queen had run to d1 or d3, 10...Nxf3+ would first have removed the defender of h2, and Qh2# came next. And if White takes the knight on g4 (10.hxg4), Nxe2+ wins the queen. Remember: a piece that attacks two others at once can decide the game.',
        ],
    ],
    'piege-de-l-elephant' => [
        'slug' => 'elephant-trap',
        'texts' => [
            'Le piège de l\'éléphant' => 'The Elephant Trap',
            'Dans le gambit dame refusé, un cavalier qui semble cloué gagne une pièce.' =>
                'In the Queen’s Gambit Declined, a knight that looks pinned wins a piece.',
            'Tu joues les Noirs dans un gambit dame refusé. Le fou g5 cloue ton cavalier f6 sur ta dame. Tu développes ton autre cavalier en d7.' =>
                'You are playing Black in a Queen’s Gambit Declined. The bishop on g5 pins your knight on f6 to your queen. You develop your other knight to d7.',
            'Les Blancs échangent au centre, puis prennent le pion d5 avec leur cavalier : ils comptent sur le clouage du cavalier f6.' =>
                'White exchanges in the centre, then takes the d5 pawn with the knight, counting on the pin on the f6 knight.',
            'À toi : le cavalier f6 est-il vraiment cloué ? Reprends le cavalier blanc.' =>
                'Your turn: is the knight on f6 really pinned? Recapture the white knight.',
            'Si les Blancs prennent ta dame, tu auras une réponse.' =>
                'If White takes your queen, you will have an answer.',
            'Les Blancs ont pris ta dame. À toi : un échec de fou les punit.' =>
                'White has taken your queen. Your turn: a bishop check makes White pay for it.',
            'Ton fou f8 peut donner échec sur la diagonale a5-e1.' =>
                'Your bishop on f8 can give check on the a5-e1 diagonal.',
            'La dame blanche s\'interpose. À toi : prends-la.' =>
                'The white queen blocks the check. Your turn: take it.',
            'Ton fou b4 attaque la dame d2.' => 'Your bishop on b4 attacks the queen on d2.',
            'À toi : récupère le fou d8.' => 'Your turn: win back the bishop on d8.',
            'Ton roi peut prendre.' => 'Your king can take it.',
            'Le compte est fait : les Noirs ont donné une dame, un fou et deux pions ; ils ont pris une dame, un fou, un cavalier et un pion. Ils ont gagné un cavalier contre un pion. Le clouage du fou g5 n\'était que relatif : le cavalier pouvait bouger, au prix de la dame. À retenir : avant d\'exploiter un clouage, vérifie ce que gagne la pièce clouée en bougeant.' =>
                'Add it up: Black gave up a queen, a bishop and two pawns, and took a queen, a bishop, a knight and a pawn. Black has won a knight for a pawn. The pin by the bishop on g5 was only relative: the knight could move, at the cost of the queen. Remember: before you exploit a pin, check what the pinned piece gains by moving.',
        ],
    ],
    'piege-de-l-arche-de-noe' => [
        'slug' => 'noahs-ark-trap',
        'texts' => [
            'Le piège de l\'arche de Noé' => 'The Noah’s Ark Trap',
            'Dans la partie espagnole, le fou blanc se retrouve enfermé par une chaîne de pions noirs.' =>
                'In the Ruy Lopez, the white bishop ends up shut in by a chain of black pawns.',
            'Tu joues les Noirs dans une partie espagnole. Tes pions a6 puis b5 repoussent le fou blanc jusqu\'en b3.' =>
                'You are playing Black in a Ruy Lopez. Your pawns go to a6, then b5, and push the white bishop back to b3.',
            'Tu échanges au centre. Les Blancs reprennent le pion d4 avec leur dame, une erreur que ce piège va punir.' =>
                'You exchange in the centre. White recaptures the d4 pawn with the queen, a mistake this trap will punish.',
            'À toi : un coup de pion attaque la dame et prépare l\'enfermement du fou b3.' =>
                'Your turn: a pawn move attacks the queen and prepares to shut in the bishop on b3.',
            'Ton pion c peut avancer de deux cases.' => 'Your c-pawn can advance two squares.',
            'La dame blanche a été chassée de d5 en c6, puis est revenue en d5. À toi : enferme le fou b3.' =>
                'The white queen was chased from d5 to c6, then came back to d5. Your turn: shut in the bishop on b3.',
            'Il suffit d\'avancer encore ton pion c.' => 'Just push your c-pawn once more.',
            'Le fou b3 est enfermé : a2 et c2 sont occupés par des pions blancs, a4 est contrôlé par ton pion b5, et c4 est défendu par ce même pion. Au mieux, les Blancs le donneront contre deux pions (Fxc4, bxc4, Dxc4). À retenir : un fou qui s\'enfonce derrière une chaîne de pions adverses peut se retrouver piégé.' =>
                'The bishop on b3 is shut in: a2 and c2 are occupied by white pawns, a4 is controlled by your b5 pawn, and c4 is defended by that same pawn. At best, White will give it up for two pawns (Bxc4, bxc4, Qxc4). Remember: a bishop that goes too deep behind a chain of enemy pawns can end up trapped.',
        ],
    ],
    'piege-de-lasker' => [
        'slug' => 'lasker-trap',
        'texts' => [
            'Le piège de Lasker' => 'The Lasker Trap',
            'Dans le contre-gambit Albin, un pion noir va jusqu\'à la promotion, en cavalier.' =>
                'In the Albin Countergambit, a black pawn goes all the way to promotion, as a knight.',
            'Tu joues les Noirs dans le contre-gambit Albin : tu donnes un pion pour installer un pion en d4 qui gêne le développement blanc.' =>
                'You are playing Black in the Albin Countergambit: you give up one pawn to plant another pawn on d4, where it hampers White’s development.',
            'Les Blancs attaquent ton pion d4 avec 4.e3, un coup naturel mais faible. Tu donnes échec, puis tu prends en e3.' =>
                'White attacks your d4 pawn with 4.e3, a natural but weak move. You give check, then you take on e3.',
            'Les Blancs prennent ton fou b4, sans voir le danger.' =>
                'White takes your bishop on b4, without seeing the danger.',
            'À toi : avance ton pion avec échec.' => 'Your turn: push your pawn with check.',
            'Ton pion e3 peut prendre en f2.' => 'Your e3 pawn can take on f2.',
            'À toi : le pion f2 prend en g1. Une dame serait prise par la tour h1 ; quelle pièce choisir ?' =>
                'Your turn: the f2 pawn takes on g1. A queen would be taken by the rook on h1; which piece should you choose?',
            'Une promotion en cavalier donne échec au roi e2.' =>
                'Promoting to a knight gives check to the king on e2.',
            'La promotion en cavalier donne échec, et la dame blanche reste exposée. Si les Blancs reprennent avec 8.Txg1, le fou c8 donne échec en g4 et gagne la dame d1. Sinon, les Noirs gardent une pièce de plus. À retenir : la promotion ne se fait pas toujours en dame.' =>
                'Promoting to a knight gives check, and the white queen is still exposed. If White recaptures with 8.Rxg1, the bishop on c8 gives check on g4 and wins the queen on d1. Otherwise, Black stays a piece up. Remember: promotion does not always mean a queen.',
        ],
    ],
    'piege-de-l-englund' => [
        'slug' => 'englund-gambit-trap',
        'texts' => [
            'Le piège du gambit Englund' => 'The Englund Gambit Trap',
            'Après 1.d4 e5, la dame noire part en raid sur b2 et finit par mater en c1.' =>
                'After 1.d4 e5, the black queen raids b2 and ends up giving mate on c1.',
            'Tu joues les Noirs. Le gambit Englund, 1...e5, offre un pion dès le premier coup. Tu places ta dame en e7, où elle attaque le pion e5 et prépare un piège.' =>
                'You are playing Black. The Englund Gambit, 1...e5, offers a pawn on the very first move. You put your queen on e7, where it attacks the e5 pawn and prepares a trap.',
            'Les Blancs défendent le pion e5 avec leur fou, un coup naturel qui quitte la défense de b2.' =>
                'White defends the e5 pawn with the bishop, a natural move that abandons the defence of b2.',
            'À toi : un échec de dame attaque aussi le pion b2.' =>
                'Your turn: a queen check also attacks the b2 pawn.',
            'Ta dame peut donner échec sur la diagonale e1-a5.' => 'Your queen can give check on the e1-a5 diagonal.',
            'À toi : prends le pion b2.' => 'Your turn: take the b2 pawn.',
            'Le fou est parti en d2 : b2 n\'est plus défendu.' => 'The bishop has gone to d2: b2 is no longer defended.',
            'Le fou attaque ta dame. Ne la retire pas : cloue le fou.' =>
                'The bishop attacks your queen. Do not move it away: pin the bishop.',
            'Ton fou f8 peut s\'appuyer sur ta dame.' => 'Your bishop on f8 can rely on your queen for support.',
            'Les Blancs défendent le fou avec leur dame. À toi : prends-le.' =>
                'White defends the bishop with the queen. Your turn: take it.',
            'Ton fou b4 prend le fou c3.' => 'Your bishop on b4 takes the bishop on c3.',
            'À toi : mate en un coup.' => 'Your turn: mate in one move.',
            'La première rangée blanche n\'est défendue que par la dame c3.' =>
                'White’s first rank is defended only by the queen on c3.',
            'Échec et mat : la dame c3 ne couvre pas c1, et le roi est entouré de ses propres pièces. Les Blancs devaient jouer 4.Cc3 ou 4.Dd5 pour garder b2 sous contrôle. À retenir : un pion gagné en début de partie se paie souvent en temps et en cases faibles.' =>
                'Checkmate: the queen on c3 does not cover c1, and the king is surrounded by its own pieces. White should have played 4.Nc3 or 4.Qd5 to keep b2 under control. Remember: a pawn won early in the game is often paid for in time and weak squares.',
        ],
    ],
];
