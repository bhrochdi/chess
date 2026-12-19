<?php

declare(strict_types=1);

namespace LeCercle\Game;

/**
 * Coup joué : UCI, SAN, temps des deux camps après le coup et instant du coup. Avec une cadence, ce sont
 * les temps restants ; sans cadence, le temps de réflexion déjà écoulé (chrono ascendant). Null seulement
 * pour une partie sans cadence jouée avant l'ajout du chrono ascendant.
 */
final readonly class PlayedMove
{
    public function __construct(
        public string $uci,
        public string $san,
        public ?int $whiteMs,
        public ?int $blackMs,
        public \DateTimeImmutable $playedAt,
    ) {}
}
