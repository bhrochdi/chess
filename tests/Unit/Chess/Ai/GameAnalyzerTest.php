<?php

declare(strict_types=1);

namespace LeCercle\Tests\Unit\Chess\Ai;

use InvalidArgumentException;
use LeCercle\Chess\Ai\GameAnalyzer;
use LeCercle\Chess\Ai\MateByChecks;
use LeCercle\Chess\Ai\MoveMark;
use LeCercle\Chess\Ai\PieceSquareEvaluator;
use LeCercle\Chess\Ai\PositionSearch;
use LeCercle\Chess\AttackDetector;
use LeCercle\Chess\Color;
use LeCercle\Chess\Move;
use LeCercle\Chess\MoveGenerator;
use LeCercle\Chess\Position;
use PHPUnit\Framework\TestCase;

final class GameAnalyzerTest extends TestCase
{
    private MoveGenerator $moves;

    protected function setUp(): void
    {
        $this->moves = new MoveGenerator(new AttackDetector());
    }

    private function analyzer(int $depth = 3): GameAnalyzer
    {
        return new GameAnalyzer(new PositionSearch($this->moves, new PieceSquareEvaluator()), new MateByChecks($this->moves), $depth);
    }

    /**
     * @param list<string> $ucis
     *
     * @return list<Move>
     */
    private function line(Position $start, array $ucis): array
    {
        $out = [];
        foreach ($ucis as $uci) {
            foreach ($this->moves->legalMoves($start) as $m) {
                if ($m->toUci() === $uci) {
                    $out[] = $m;
                    $start = $start->apply($m);
                    continue 2;
                }
            }
            self::fail("Coup illégal dans le test : {$uci}");
        }

        return $out;
    }

    public function testTheBestMoveCostsNothing(): void
    {
        $start = Position::fromFen('6k1/5ppp/8/8/8/8/8/R3K3 w - - 0 1');

        [$v] = $this->analyzer()->analyze($start, $this->line($start, ['a1a8']));

        self::assertSame(1, $v->ply);
        self::assertSame(Color::White, $v->mover);
        self::assertSame(0, $v->loss);
        self::assertNull($v->best);
        self::assertSame(MoveMark::None, $v->mark);
        self::assertSame(GameAnalyzer::CAP, $v->scoreAfter);
    }

    public function testMissingAMateInOneIsABlunderAndNamesTheMate(): void
    {
        $start = Position::fromFen('6k1/5ppp/8/8/8/8/8/R3K3 w - - 0 1');

        [$v] = $this->analyzer()->analyze($start, $this->line($start, ['a1a2']));

        self::assertSame('a1a8', $v->best?->toUci());
        self::assertSame(MoveMark::Blunder, $v->mark);
        self::assertGreaterThanOrEqual(500, $v->loss);
        self::assertLessThan(GameAnalyzer::CAP, $v->scoreAfter);
    }

    public function testLeavingTheQueenHangingIsABlunderForBlackToo(): void
    {
        // La dame noire attaque la tour a5 et en est attaquée : au lieu de la prendre, les Noirs jouent le roi.
        $start = Position::fromFen('4k3/8/8/R2q4/8/8/8/4K3 b - - 0 1');

        [$v] = $this->analyzer()->analyze($start, $this->line($start, ['e8f8']));

        self::assertSame(Color::Black, $v->mover);
        self::assertSame('d5a5', $v->best?->toUci());
        self::assertSame(MoveMark::Blunder, $v->mark);
        self::assertGreaterThan($v->scoreBefore, $v->scoreAfter);
        self::assertSame($v->scoreAfter - $v->scoreBefore, $v->loss);
    }

    /** Piège de Légal : 5. Cxe5 donne la dame et mate ; c'est la prise de la dame qui perd. */
    public function testLegalsTrapBlamesTheMoveThatTakesTheQueen(): void
    {
        $line = ['e2e4', 'e7e5', 'g1f3', 'd7d6', 'f1c4', 'c8g4', 'b1c3', 'g7g6', 'f3e5', 'g4d1', 'c4f7', 'e8e7', 'c3d5'];
        $start = Position::initial();
        foreach ($this->line($start, \array_slice($line, 0, 8)) as $move) {
            $start = $start->apply($move);
        }

        [$sacrifice, $capture, $check, , $mate] = $this->analyzer()->analyze($start, $this->line($start, \array_slice($line, 8)));

        self::assertSame(MoveMark::None, $sacrifice->mark);
        self::assertSame(MoveMark::Blunder, $capture->mark);
        self::assertSame('d6e5', $capture->best?->toUci());
        self::assertSame(GameAnalyzer::CAP, $capture->scoreAfter);
        self::assertSame(0, $check->loss);
        self::assertSame(0, $mate->loss);
    }

    public function testAnUnsoundSacrificeIsStillABlunder(): void
    {
        // Même prise en e5, mais sans le cavalier c3 : après Fxd1, il n'y a pas de mat et la dame est perdue.
        $start = Position::fromFen('rn1qkbnr/ppp2p1p/3p2p1/4p3/2B1P1b1/5N2/PPPP1PPP/RNBQK2R w KQkq - 0 5');

        [$v] = $this->analyzer()->analyze($start, $this->line($start, ['f3e5']));

        self::assertSame(MoveMark::Blunder, $v->mark);
    }

    public function testEveryMoveGetsAVerdictInOrder(): void
    {
        $start = Position::initial();
        $moves = $this->line($start, ['e2e4', 'e7e5', 'g1f3', 'b8c6']);

        $verdicts = $this->analyzer()->analyze($start, $moves);

        self::assertSame([1, 2, 3, 4], array_map(static fn($v) => $v->ply, $verdicts));
        self::assertSame([Color::White, Color::Black, Color::White, Color::Black], array_map(static fn($v) => $v->mover, $verdicts));
        foreach ($verdicts as $v) {
            self::assertGreaterThanOrEqual(0, $v->loss);
        }
    }

    public function testNoMovesNoVerdicts(): void
    {
        self::assertSame([], $this->analyzer()->analyze(Position::initial(), []));
    }

    public function testDepthMustAllowComparingTwoLevels(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->analyzer(1);
    }
}
