<?php

declare(strict_types=1);

namespace LeCercle\Tests\Unit\Infra\Puzzle;

use LeCercle\Infra\Puzzle\FileSolutionMemo;
use LeCercle\Puzzle\Puzzle;
use PHPUnit\Framework\TestCase;

final class FileSolutionMemoTest extends TestCase
{
    private const SOLUTION = ['line' => ['Ra7', 'h4', 'Rb8#'], 'replies' => 2, 'last' => 'b2b8', 'final' => '1R5k/R7/8/8/7p/8/8/7K b - - 1 2'];

    private string $file;

    protected function setUp(): void
    {
        $this->file = sys_get_temp_dir() . '/lc-veille-' . bin2hex(random_bytes(4)) . '.json';
    }

    protected function tearDown(): void
    {
        @unlink($this->file);
    }

    public function testKeepsTheLastSolutionOnly(): void
    {
        $memo = new FileSolutionMemo($this->file);
        $first = new Puzzle('a', 'fen a', 2);
        $second = new Puzzle('b', 'fen b', 2);

        self::assertNull($memo->recall($first), 'rien encore');
        $memo->keep($first, self::SOLUTION);
        self::assertSame(self::SOLUTION, (new FileSolutionMemo($this->file))->recall($first), 'relue par une autre requête');
        self::assertNull($memo->recall($second), 'jamais la solution d’un autre problème');
        self::assertNull($memo->recall(new Puzzle('a', 'fen a', 1)));

        $memo->keep($second, ['replies' => 1] + self::SOLUTION);
        self::assertSame(1, $memo->recall($second)['replies'] ?? null);
        self::assertNull($memo->recall($first));
        self::assertSame([], glob(sys_get_temp_dir() . '/lc-veille-*.tmp') ?: []);
    }

    public function testADamagedOrForeignFileIsIgnored(): void
    {
        $puzzle = new Puzzle('a', 'fen a', 2);
        $good = ['fen' => 'fen a', 'mateIn' => 2] + self::SOLUTION;
        foreach (['', '{', '[]', '"x"', json_encode(['line' => []] + $good), json_encode(['line' => ['Ra7', 3]] + $good), json_encode(['final' => null] + $good), json_encode(['fen' => 'fen a', 'mateIn' => 2])] as $content) {
            file_put_contents($this->file, $content);
            self::assertNull((new FileSolutionMemo($this->file))->recall($puzzle), (string) $content);
        }
    }

    public function testAMissingFolderIsNotAnError(): void
    {
        $memo = new FileSolutionMemo($this->file . '/absent/veille.json');
        $puzzle = new Puzzle('a', 'fen a', 2);
        $memo->keep($puzzle, self::SOLUTION);

        self::assertNull($memo->recall($puzzle));
    }
}
