<?php

declare(strict_types=1);

namespace LeCercle\Academy;

/**
 * Positions d'une étape, calculées une fois : celle montrée (après les coups de
 * l'étape) et celle d'après la question résolue (identique sans question).
 */
final readonly class StepFrame
{
    /**
     * @param list<string> $playedSan
     * @param list<string> $thenSan
     */
    public function __construct(
        public string $shownFen,
        public ?string $lastUci,
        public array $playedSan,
        public ?string $answerSan,
        public array $thenSan,
        public string $solvedFen,
        public ?string $solvedLastUci,
    ) {}
}
