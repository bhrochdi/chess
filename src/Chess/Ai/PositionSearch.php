<?php

declare(strict_types=1);

namespace LeCercle\Chess\Ai;

use InvalidArgumentException;
use LeCercle\Chess\Color;
use LeCercle\Chess\Move;
use LeCercle\Chess\MoveGenerator;
use LeCercle\Chess\Position;

/**
 * Recherche alpha-bêta sans bruit : note exacte d'une position, toujours vue des Blancs, et meilleur coup.
 * Sert à l'analyse de partie ; le choix de l'ordinateur reste celui de `MinimaxChooser`, qui ajoute du bruit.
 */
final class PositionSearch
{
    /** Note d'un mat : plus le mat est proche, plus elle est grande. */
    public const MATE = 99999;

    public function __construct(
        private readonly MoveGenerator $moves,
        private readonly Evaluator $evaluator,
    ) {}

    /**
     * Note de $p après $depth demi-coups de recherche, en centipions, positive en faveur des Blancs.
     *
     * @throws InvalidArgumentException si $depth est nul ou négatif
     */
    public function value(Position $p, int $depth): int
    {
        self::assertDepth($depth);

        return $this->minimax($p, $depth, PHP_INT_MIN, PHP_INT_MAX, $p->sideToMove() === Color::White);
    }

    /**
     * Meilleur coup de $p et sa note (vue des Blancs) ; le premier de l'ordre de recherche à note égale.
     * Sans coup légal : la note du mat ou du pat, et aucun coup.
     *
     * $loses écarte un coup d'après la position qu'il donne (un mat que la recherche ne voit pas) ; il n'est consulté que
     * pour un coup qui prendrait la tête. Tous écartés : la note du mat subi, et aucun coup.
     *
     * @param (\Closure(Position): bool)|null $loses
     *
     * @return array{int, Move|null}
     *
     * @throws InvalidArgumentException si $depth est nul ou négatif
     */
    public function best(Position $p, int $depth, ?\Closure $loses = null): array
    {
        self::assertDepth($depth);
        $moves = $this->ordered($p);
        if ($moves === []) {
            return [$this->value($p, $depth), null];
        }

        $white = $p->sideToMove() === Color::White;
        $bestMove = null;
        $bestScore = $white ? PHP_INT_MIN : PHP_INT_MAX;
        foreach ($moves as $move) {
            // Un coup qui ne bat pas le meilleur ne nous intéresse pas : la fenêtre se resserre autour de lui.
            [$alpha, $beta] = $white ? [$bestScore, PHP_INT_MAX] : [PHP_INT_MIN, $bestScore];
            $child = $p->apply($move);
            $score = $this->minimax($child, $depth - 1, $alpha, $beta, !$white);
            if (($bestMove === null || ($white ? $score > $bestScore : $score < $bestScore)) && !($loses !== null && $loses($child))) {
                $bestScore = $score;
                $bestMove = $move;
            }
        }

        return $bestMove === null ? [$white ? -self::MATE : self::MATE, null] : [$bestScore, $bestMove];
    }

    private static function assertDepth(int $depth): void
    {
        if ($depth < 1) {
            throw new InvalidArgumentException("Profondeur de recherche invalide (au moins 1) : {$depth}");
        }
    }

    private function minimax(Position $p, int $depth, int $alpha, int $beta, bool $maximizing): int
    {
        if ($depth === 0) {
            return $this->evaluator->evaluate($p);
        }

        $moves = $this->ordered($p);
        if ($moves === []) {
            if ($this->moves->isInCheck($p)) {
                return $maximizing ? -self::MATE - $depth : self::MATE + $depth;
            }

            return 0;
        }

        if ($maximizing) {
            $best = PHP_INT_MIN;
            foreach ($moves as $move) {
                $best = max($best, $this->minimax($p->apply($move), $depth - 1, $alpha, $beta, false));
                $alpha = max($alpha, $best);
                if ($beta <= $alpha) {
                    break;
                }
            }

            return $best;
        }

        $best = PHP_INT_MAX;
        foreach ($moves as $move) {
            $best = min($best, $this->minimax($p->apply($move), $depth - 1, $alpha, $beta, true));
            $beta = min($beta, $best);
            if ($beta <= $alpha) {
                break;
            }
        }

        return $best;
    }

    /**
     * Coups légaux, captures les plus chères d'abord.
     *
     * @return list<Move>
     */
    private function ordered(Position $p): array
    {
        $buckets = [];
        foreach ($this->moves->legalMoves($p) as $m) {
            $victim = $p->pieceAt($m->to);
            $buckets[$victim === null ? 0 : PieceValues::of($victim->type)][] = $m;
        }
        krsort($buckets);

        return array_merge(...array_values($buckets));
    }
}
