<?php

declare(strict_types=1);

namespace LeCercle\Puzzle;

/** Port : la suite ordonnée des problèmes ; chaque jour en prend un, en reprenant au début une fois la liste épuisée. */
interface PuzzleCatalogue
{
    /** @return list<Puzzle> jamais vide */
    public function all(): array;
}
