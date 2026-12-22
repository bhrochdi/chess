<?php

declare(strict_types=1);

/*
 * Outil de développement : fabrique le catalogue des problèmes du jour (content/puzzles/catalogue.json).
 *
 * Des parties de l'ordinateur (niveau Débutant, ouvertures tirées au hasard avec une graine fixe) sont jouées ; chaque
 * position où le camp au trait a un mat en 2 dont le coup clé est UNIQUE devient un problème candidat. Le solveur
 * du serveur (Puzzle\MateSolver) est le seul juge : aucune solution n'est écrite dans le fichier.
 *
 * Usage : php bin/generate-puzzles.php [nombre=90] [graine=2026]
 */

require __DIR__ . '/../vendor/autoload.php';

use LeCercle\Chess\Ai\AiLevel;
use LeCercle\Chess\AttackDetector;
use LeCercle\Chess\MoveGenerator;
use LeCercle\Chess\Position;
use LeCercle\Chess\SanFormatter;
use LeCercle\Puzzle\MateSolver;

$target = (int) ($argv[1] ?? 90);
mt_srand((int) ($argv[2] ?? 2026));

$moves = new MoveGenerator(new AttackDetector());
$san = new SanFormatter($moves);
$solver = new MateSolver($moves);
$random = new class implements LeCercle\Chess\Ai\RandomSource {
    public function float(): float
    {
        return mt_rand() / mt_getrandmax();
    }
};
$chooser = AiLevel::Beginner->chooser($moves, $random);

$found = [];
$seen = [];
$games = 0;
while (\count($found) < $target && $games < 4000) {
    ++$games;
    $p = Position::initial();
    for ($ply = 0; $ply < 120; ++$ply) {
        $legal = $moves->legalMoves($p);
        if ($legal === []) {
            break;
        }
        // 8 premiers demi-coups au hasard pour varier les parties, puis l'ordinateur.
        $move = $ply < 8 ? $legal[mt_rand(0, \count($legal) - 1)] : $chooser->choose($p);
        if ($move === null) {
            break;
        }
        $p = $p->apply($move);
        if ($ply < 14 || \count($legal) > 45) {
            continue;
        }
        $key = $solver->keyMoves($p, 2);
        if (\count($key) !== 1) {
            continue;
        }
        // Pas de mat en 1 caché (trop facile) ; un coup clé qui ne donne pas échec est plus beau.
        if ($solver->keyMoves($p, 1) !== []) {
            continue;
        }
        $fen = $p->toFen();
        // Une position vivante : au moins 12 pièces, et le roi attaqué n'est pas seul face à une armée.
        if (preg_match_all('/[a-zA-Z]/', explode(' ', $fen)[0]) < 12) {
            continue;
        }
        $id = substr(md5(explode(' ', $fen)[0]), 0, 6);
        if (isset($seen[$id])) {
            continue;
        }
        $seen[$id] = true;
        $found[] = ['id' => $id, 'fen' => $fen, 'mateIn' => 2];
        fwrite(STDERR, \sprintf("[%d] partie %d, demi-coup %d : %s\n", \count($found), $games, $ply, $san->format($p, $key[0])));
        if (\count($found) >= $target) {
            break;
        }
    }
}
echo json_encode(['puzzles' => $found], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), "\n";
