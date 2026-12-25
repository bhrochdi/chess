<?php

declare(strict_types=1);

namespace LeCercle\Puzzle;

/**
 * Port : garde la solution d'un problème passé, longue à calculer et toujours la même. Une solution oubliée est
 * simplement recalculée.
 *
 * @phpstan-type Solution array{line: list<string>, replies: int, last: string, final: string}
 */
interface SolutionMemo
{
    /** @return Solution|null */
    public function recall(Puzzle $puzzle): ?array;

    /** @param Solution $solution */
    public function keep(Puzzle $puzzle, array $solution): void;
}
