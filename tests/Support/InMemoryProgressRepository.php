<?php

declare(strict_types=1);

namespace LeCercle\Tests\Support;

use LeCercle\Academy\Progress;
use LeCercle\Academy\ProgressRepository;

/** Double de test : progression de l'Académie en mémoire. */
final class InMemoryProgressRepository implements ProgressRepository
{
    /** @var array<string, Progress> */
    private array $rows = [];

    public function find(string $userId, string $lessonId): ?Progress
    {
        return $this->rows["$userId|$lessonId"] ?? null;
    }

    public function save(Progress $p): void
    {
        $this->rows["{$p->userId}|{$p->lessonId}"] = $p;
    }

    public function forUser(string $userId): array
    {
        return array_values(array_filter($this->rows, static fn(Progress $p): bool => $p->userId === $userId));
    }
}
