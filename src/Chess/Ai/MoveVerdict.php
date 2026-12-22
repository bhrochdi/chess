<?php

declare(strict_types=1);

namespace LeCercle\Chess\Ai;

use LeCercle\Chess\Color;
use LeCercle\Chess\Move;

/**
 * Jugement d'un coup joué. Les notes sont en centipions vues des Blancs et bornées à ±GameAnalyzer::CAP :
 * `scoreBefore` est la note de la position avec le meilleur coup, `scoreAfter` celle obtenue avec le coup joué.
 */
final readonly class MoveVerdict
{
    public function __construct(
        /** Rang du demi-coup, de 1 au dernier. */
        public int $ply,
        public Color $mover,
        public Move $played,
        /** Meilleur coup trouvé ; null si le coup joué est celui-là. */
        public ?Move $best,
        public int $scoreBefore,
        public int $scoreAfter,
        /** Centipions perdus par rapport au meilleur coup (0 ou plus). */
        public int $loss,
        public MoveMark $mark,
    ) {}
}
