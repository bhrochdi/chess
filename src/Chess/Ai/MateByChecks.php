<?php

declare(strict_types=1);

namespace LeCercle\Chess\Ai;

use LeCercle\Chess\Move;
use LeCercle\Chess\MoveGenerator;
use LeCercle\Chess\Position;

/**
 * Mat forcé dont chaque coup est un échec, comme la fin du piège de Légal (Fxf7+ Re7, Cd5 mat). Une recherche courte
 * s'arrête avant de le voir ; ne suivre que les échecs permet de regarder plus loin pour presque rien.
 */
final class MateByChecks
{
    /** Échecs au plus, mat compris : deux suffisent aux mats de débutant et ne coûtent que quelques centaines de positions. */
    public const CHECKS = 2;

    public function __construct(private readonly MoveGenerator $moves) {}

    /** Premier coup d'un mat forcé pour le camp au trait, tout en échecs, ou null s'il n'y en a pas. */
    public function find(Position $p, int $checks = self::CHECKS): ?Move
    {
        foreach ($this->moves->legalMoves($p) as $move) {
            $after = $p->apply($move);
            if ($this->moves->isInCheck($after) && $this->mates($after, $checks - 1)) {
                return $move;
            }
        }

        return null;
    }

    /** Le camp en échec dans $p est-il mat, ou le sera-t-il quoi qu'il réponde, en $checks échecs de plus ? */
    private function mates(Position $p, int $checks): bool
    {
        $replies = $this->moves->legalMoves($p);
        if ($replies !== [] && $checks < 1) {
            return false;
        }
        foreach ($replies as $reply) {
            if ($this->find($p->apply($reply), $checks) === null) {
                return false;
            }
        }

        return true;
    }
}
