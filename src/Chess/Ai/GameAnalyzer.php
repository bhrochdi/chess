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
 * La recherche est courte et sans prolongement des captures : c'est un avis rapide, pas celui d'un moteur fort. Un seul
 * prolongement, les mats tout en échecs (`MateByChecks`) : sans lui, un sacrifice qui mate passait pour une gaffe, et la
 * prise du sacrifice pour le bon coup (piège de Légal).
 */
final class GameAnalyzer
{
    /** Notes bornées : au-delà, la position est gagnée et l'écart exact n'apprend rien (un mat y est déjà). */
    public const CAP = 1000;

    public function __construct(
        private readonly PositionSearch $search,
        private readonly MateByChecks $mates,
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
        $mate = $moves === [] ? null : $this->mates->find($position);
        foreach ($moves as $i => $played) {
            $white = $position->sideToMove() === Color::White;
            $after = $position->apply($played);
            $mateAfter = $this->mates->find($after);
            [$bestScore, $bestMove] = $this->bestOf($position, $mate, $white);
            if ($mate !== null && $mate->equals($played)) {
                $playedScore = $bestScore;
            } elseif ($mateAfter !== null) {
                $playedScore = $white ? -PositionSearch::MATE : PositionSearch::MATE;
            } elseif ($bestMove !== null && $bestMove->equals($played)) {
                $playedScore = $bestScore;
            } else {
                $playedScore = $this->search->value($after, $this->depth - 1);
                // Faute en apparence : la réponse qui la punit tient-elle, ou se fait-elle mater ?
                if (self::loss($bestScore, $playedScore, $white) >= MoveMark::MISTAKE_FROM) {
                    [$playedScore] = $this->search->best($after, $this->depth - 1, $this->isMated(...));
                }
            }

            $before = self::cap($bestScore);
            $now = self::cap($playedScore);
            $loss = self::loss($bestScore, $playedScore, $white);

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
            $mate = $mateAfter;
        }

        return $verdicts;
    }

    /**
     * Meilleur coup et sa note : le mat tout en échecs s'il existe, sinon le meilleur coup de la recherche qui n'en
     * permet pas un à l'adversaire.
     *
     * @return array{int, Move|null}
     */
    private function bestOf(Position $position, ?Move $mate, bool $white): array
    {
        return $mate !== null
            ? [$white ? PositionSearch::MATE : -PositionSearch::MATE, $mate]
            : $this->search->best($position, $this->depth, $this->isMated(...));
    }

    /** Le camp au trait mate-t-il par échecs ? Alors le coup qui a mené ici perd. */
    private function isMated(Position $after): bool
    {
        return $this->mates->find($after) !== null;
    }

    /** Perte du coup joué, en centipions, sur des notes bornées. */
    private static function loss(int $best, int $played, bool $white): int
    {
        return max(0, $white ? self::cap($best) - self::cap($played) : self::cap($played) - self::cap($best));
    }

    private static function cap(int $score): int
    {
        return max(-self::CAP, min(self::CAP, $score));
    }
}
