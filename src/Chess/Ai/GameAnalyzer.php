<?php

declare(strict_types=1);

namespace LeCercle\Chess\Ai;

use InvalidArgumentException;
use LeCercle\Chess\Color;
use LeCercle\Chess\Move;
use LeCercle\Chess\Position;

/**
 * Analyse d'une partie : pour chaque coup, compare la note du coup joué à celle du meilleur coup que la
 * recherche trouve à la même profondeur. L'écart est la perte du coup ; il en donne l'annotation.
 *
 * La recherche est courte et sans prolongement des captures : c'est un avis rapide, pas celui d'un moteur fort.
 */
final class GameAnalyzer
{
    /** Notes bornées : au-delà, la position est gagnée et l'écart exact n'apprend rien (un mat y est déjà). */
    public const CAP = 1000;

    public function __construct(
        private readonly PositionSearch $search,
        private readonly int $depth,
    ) {
        if ($depth < 2) {
            throw new InvalidArgumentException("Profondeur d'analyse invalide (au moins 2) : {$depth}");
        }
    }

    public function depth(): int
    {
        return $this->depth;
    }

    /**
     * @param list<Move> $moves les coups joués depuis $start, tous légaux
     *
     * @return list<MoveVerdict>
     */
    public function analyze(Position $start, array $moves): array
    {
        $verdicts = [];
        $position = $start;
        foreach ($moves as $i => $played) {
            [$bestScore, $bestMove] = $this->search->best($position, $this->depth);
            $after = $position->apply($played);
            $playedScore = $bestMove !== null && $bestMove->equals($played)
                ? $bestScore
                : $this->search->value($after, $this->depth - 1);

            $white = $position->sideToMove() === Color::White;
            $before = self::cap($bestScore);
            $now = self::cap($playedScore);
            $loss = max(0, $white ? $before - $now : $now - $before);

            $verdicts[] = new MoveVerdict(
                $i + 1,
                $position->sideToMove(),
                $played,
                $bestMove === null || $bestMove->equals($played) ? null : $bestMove,
                $before,
                $now,
                $loss,
                MoveMark::forLoss($loss),
            );
            $position = $after;
        }

        return $verdicts;
    }

    private static function cap(int $score): int
    {
        return max(-self::CAP, min(self::CAP, $score));
    }
}
