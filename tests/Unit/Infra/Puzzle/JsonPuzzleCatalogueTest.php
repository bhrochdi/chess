<?php

declare(strict_types=1);

namespace LeCercle\Tests\Unit\Infra\Puzzle;

use LeCercle\Infra\Puzzle\JsonPuzzleCatalogue;
use PHPUnit\Framework\TestCase;

final class JsonPuzzleCatalogueTest extends TestCase
{
    private string $file;

    protected function setUp(): void
    {
        $this->file = tempnam(sys_get_temp_dir(), 'puzzles');
    }

    protected function tearDown(): void
    {
        @unlink($this->file);
    }

    public function testReadsThePuzzlesInOrder(): void
    {
        file_put_contents($this->file, '{"puzzles":[{"id":"a","fen":"8/8/8/8/8/8/8/K6k w - - 0 1","mateIn":2},{"id":"b","fen":"x","mateIn":1}]}');

        $all = (new JsonPuzzleCatalogue($this->file))->all();

        self::assertSame(['a', 'b'], array_map(static fn($p) => $p->id, $all));
        self::assertSame([2, 1], array_map(static fn($p) => $p->mateIn, $all));
    }

    public function testAnEmptyCatalogueIsAnError(): void
    {
        file_put_contents($this->file, '{"puzzles":[]}');

        $this->expectException(\RuntimeException::class);

        (new JsonPuzzleCatalogue($this->file))->all();
    }

    public function testTheCatalogueFileOfTheSiteIsReadable(): void
    {
        $all = (new JsonPuzzleCatalogue(\dirname(__DIR__, 4) . '/content/puzzles/catalogue.json'))->all();

        self::assertGreaterThanOrEqual(30, \count($all));
        self::assertSame(\count($all), \count(array_unique(array_map(static fn($p) => $p->id, $all))), 'identifiants uniques');
    }
}
