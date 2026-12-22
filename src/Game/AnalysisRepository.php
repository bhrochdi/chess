<?php

declare(strict_types=1);

namespace LeCercle\Game;

/** Port de stockage des analyses de partie : une par partie, calculée une fois et gardée. */
interface AnalysisRepository
{
    /**
     * Analyse enregistrée de la partie, telle que `save()` l'a reçue ; null si elle n'a pas été demandée.
     *
     * @return array<string, mixed>|null
     */
    public function find(string $gameId): ?array;

    /**
     * Garde l'analyse. Si deux demandes simultanées arrivent ensemble, la première écrite est conservée.
     *
     * @param array<string, mixed> $analysis
     */
    public function save(string $gameId, array $analysis, \DateTimeImmutable $at): void;
}
