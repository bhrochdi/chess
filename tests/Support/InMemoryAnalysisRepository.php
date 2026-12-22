<?php

declare(strict_types=1);

namespace LeCercle\Tests\Support;

use LeCercle\Game\AnalysisRepository;

/** Double de test : garde les analyses en mémoire, la première écrite l'emporte comme dans la base. */
final class InMemoryAnalysisRepository implements AnalysisRepository
{
    /** @var array<string, array<string, mixed>> */
    public array $stored = [];

    public int $saves = 0;

    public function find(string $gameId): ?array
    {
        return $this->stored[$gameId] ?? null;
    }

    public function save(string $gameId, array $analysis, \DateTimeImmutable $at): void
    {
        ++$this->saves;
        $this->stored[$gameId] ??= $analysis;
    }
}
