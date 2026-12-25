<?php

declare(strict_types=1);

namespace LeCercle\Puzzle;

use LeCercle\Chess\Move;
use LeCercle\Chess\MoveGenerator;
use LeCercle\Chess\Position;

/**
 * Recherche de mats forcés par force brute : assez pour « mat en 1 » et « mat en 2 », que le serveur vérifie lui-même
 * (la solution d'un problème n'est jamais lue dans un fichier : elle se déduit des règles).
 */
final class MateSolver
{
    public function __construct(private readonly MoveGenerator $moves) {}

    public function isMate(Position $p): bool
    {
        // L'échec d'abord : bien moins long à calculer, il écarte presque tous les coups.
        return $this->moves->isInCheck($p) && $this->moves->legalMoves($p) === [];
    }

    /**
     * Coups du camp au trait qui forcent le mat en $n coups au plus (le sien compris), contre toute défense.
     *
     * @return list<Move>
     */
    public function keyMoves(Position $p, int $n): array
    {
        $keys = [];
        foreach ($this->moves->legalMoves($p) as $move) {
            if ($this->forcesMate($p, $move, $n)) {
                $keys[] = $move;
            }
        }

        return $keys;
    }

    /** Vrai si jouer $move dans $p mate tout de suite, ou force le mat dans les $n - 1 coups suivants. */
    public function forcesMate(Position $p, Move $move, int $n): bool
    {
        $after = $p->apply($move);
        if ($this->isMate($after)) {
            return true;
        }
        if ($n <= 1) {
            return false;
        }
        $replies = $this->moves->legalMoves($after);
        if ($replies === []) {
            return false;   // pat : la partie est nulle
        }
        foreach ($replies as $reply) {
            if ($this->keyMoves($after->apply($reply), $n - 1) === []) {
                return false;
            }
        }

        return true;
    }

    /**
     * Défense la plus tenace après un coup clé : celle qui laisse le moins de façons de mater, puis la première par
     * ordre UCI. Déterministe, pour que le serveur rejoue une tentative sans garder d'état.
     */
    public function stubbornestDefence(Position $after, int $remaining): ?Move
    {
        $best = null;
        $bestCount = PHP_INT_MAX;
        $replies = $this->moves->legalMoves($after);
        usort($replies, static fn(Move $a, Move $b): int => $a->toUci() <=> $b->toUci());
        foreach ($replies as $reply) {
            $count = \count($this->keyMoves($after->apply($reply), $remaining));
            if ($count < $bestCount) {
                [$best, $bestCount] = [$reply, $count];
            }
        }

        return $best;
    }
}
