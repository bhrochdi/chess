<?php

declare(strict_types=1);

namespace LeCercle\Tests\Unit\Chess\Ai;

use LeCercle\Chess\Ai\MateByChecks;
use LeCercle\Chess\AttackDetector;
use LeCercle\Chess\MoveGenerator;
use LeCercle\Chess\Position;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class MateByChecksTest extends TestCase
{
    /** @return iterable<string, array{string, int, string|null}> */
    public static function positions(): iterable
    {
        $legal = 'rn1qkbnr/ppp2p1p/3p2p1/4N3/2B1P3/2N5/PPPP1PPP/R1BbK2R w KQkq - 0 6';

        yield 'mat du couloir en un' => ['6k1/5ppp/8/8/8/8/8/R3K3 w - - 0 1', 1, 'a1a8'];
        yield 'piège de Légal : deux échecs' => [$legal, 2, 'c4f7'];
        yield 'piège de Légal : un seul échec ne suffit pas' => [$legal, 1, null];
        yield 'mat noir' => ['r5k1/8/8/8/8/8/5PPP/6K1 b - - 0 1', 1, 'a8a1'];
        yield 'des échecs, mais aucun mat' => ['4k3/8/8/8/8/8/8/R3K3 w - - 0 1', 2, null];
        yield 'pat : ni coup ni mat' => ['7k/5Q2/6K1/8/8/8/8/8 b - - 0 1', 2, null];
        yield 'position initiale' => ['rnbqkbnr/pppppppp/8/8/8/8/PPPPPPPP/RNBQKBNR w KQkq - 0 1', 2, null];
    }

    #[DataProvider('positions')]
    public function testFindsOnlyForcedMatesMadeOfChecks(string $fen, int $checks, ?string $first): void
    {
        $mates = new MateByChecks(new MoveGenerator(new AttackDetector()));

        self::assertSame($first, $mates->find(Position::fromFen($fen), $checks)?->toUci());
    }
}
