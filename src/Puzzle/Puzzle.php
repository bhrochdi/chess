<?php

declare(strict_types=1);

namespace LeCercle\Puzzle;

/** Un problème : une position où le camp au trait mate en $mateIn coups. La solution se déduit, elle n'est pas stockée. */
final readonly class Puzzle
{
    public function __construct(
        public string $id,
        public string $fen,
        public int $mateIn,
    ) {}
}
