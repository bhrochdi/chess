<?php

declare(strict_types=1);

namespace LeCercle\Tests\Support;

use LeCercle\Puzzle\Puzzle;
use LeCercle\Puzzle\SolutionMemo;

/** Double de test : solutions gardées en mémoire, par position. */
final class InMemorySolutionMemo implements SolutionMemo
{
    /** @var array<string, array{line: list<string>, replies: int, last: string, final: string}> */
    public array $kept = [];

    public function recall(Puzzle $puzzle): ?array
    {
        return $this->kept[$puzzle->fen] ?? null;
    }

    public function keep(Puzzle $puzzle, array $solution): void
    {
        $this->kept[$puzzle->fen] = $solution;
    }
}
