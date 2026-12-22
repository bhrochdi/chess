<?php

declare(strict_types=1);

namespace LeCercle\Puzzle;

/** Port : les jours où un compte inscrit a résolu le problème du jour. */
interface SolveRepository
{
    /** Enregistre la résolution du jour ; sans effet si elle l'est déjà. */
    public function record(string $userId, string $day, \DateTimeImmutable $at): void;

    /**
     * Jours résolus, du plus récent au plus ancien, au plus $limit.
     *
     * @return list<string> « AAAA-MM-JJ »
     */
    public function days(string $userId, int $limit): array;
}
