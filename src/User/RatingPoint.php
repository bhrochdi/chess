<?php

declare(strict_types=1);

namespace LeCercle\User;

/** Un point de la courbe Elo : le classement d'un compte après une partie, et ce que la partie a changé. */
final class RatingPoint
{
    public function __construct(
        public readonly string $gameId,
        public readonly int $rating,
        public readonly int $delta,
        public readonly \DateTimeImmutable $at,
    ) {}
}
