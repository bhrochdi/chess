<?php

declare(strict_types=1);

namespace LeCercle\Tests\Support;

use LeCercle\Puzzle\SolveRepository;

/** Double de test : jours résolus en mémoire. */
final class InMemorySolveRepository implements SolveRepository
{
    /** @var array<string, array<string, \DateTimeImmutable>> */
    private array $solved = [];

    public function record(string $userId, string $day, \DateTimeImmutable $at): void
    {
        $this->solved[$userId][$day] ??= $at;
    }

    public function days(string $userId, int $limit): array
    {
        $days = array_keys($this->solved[$userId] ?? []);
        rsort($days);

        return \array_slice($days, 0, max(0, $limit));
    }
}
