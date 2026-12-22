<?php

declare(strict_types=1);

namespace LeCercle\Tests\Unit\Chess\Ai;

use InvalidArgumentException;
use LeCercle\Chess\Ai\PieceSquareEvaluator;
use LeCercle\Chess\Ai\PositionSearch;
use LeCercle\Chess\AttackDetector;
use LeCercle\Chess\MoveGenerator;
use LeCercle\Chess\Position;
use PHPUnit\Framework\TestCase;

final class PositionSearchTest extends TestCase
{
    private function search(): PositionSearch
    {
        return new PositionSearch(new MoveGenerator(new AttackDetector()), new PieceSquareEvaluator());
    }

    public function testFindsTheMateInOneForWhite(): void
    {
        [$score, $move] = $this->search()->best(Position::fromFen('6k1/5ppp/8/8/8/8/8/R3K3 w - - 0 1'), 2);

        self::assertSame('a1a8', $move?->toUci());
        self::assertGreaterThan(90_000, $score);
    }

    public function testBlackMateIsSeenFromWhiteAsNegative(): void
    {
        [$score, $move] = $this->search()->best(Position::fromFen('r5k1/8/8/8/8/8/5PPP/6K1 b - - 0 1'), 2);

        self::assertSame('a8a1', $move?->toUci());
        self::assertLessThan(-90_000, $score);
    }

    public function testValueAgreesWithTheBestMove(): void
    {
        $search = $this->search();
        $p = Position::fromFen('r1bqkbnr/pppp1ppp/2n5/4p3/4P3/5N2/PPPP1PPP/RNBQKB1R w KQkq - 2 3');

        [$score, $move] = $search->best($p, 3);

        self::assertNotNull($move);
        self::assertSame($score, $search->value($p->apply($move), 2));
        self::assertSame($score, $search->value($p, 3));
    }

    public function testStalemateAndNoMoveAreNotMate(): void
    {
        [$score, $move] = $this->search()->best(Position::fromFen('k7/2Q5/1K6/8/8/8/8/8 b - - 0 1'), 2);

        self::assertNull($move);
        self::assertSame(0, $score);
    }

    public function testDepthMustBePositive(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->search()->value(Position::initial(), 0);
    }
}
