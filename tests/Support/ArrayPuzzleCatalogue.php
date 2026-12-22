<?php

declare(strict_types=1);

namespace LeCercle\Tests\Support;

use LeCercle\Puzzle\Puzzle;
use LeCercle\Puzzle\PuzzleCatalogue;

/** Double de test : catalogue de problèmes en mémoire. */
final class ArrayPuzzleCatalogue implements PuzzleCatalogue
{
    /** @var list<Puzzle> */
    private array $puzzles;

    public function __construct(Puzzle ...$puzzles)
    {
        $this->puzzles = array_values($puzzles);
    }

    public function all(): array
    {
        return $this->puzzles;
    }
}
