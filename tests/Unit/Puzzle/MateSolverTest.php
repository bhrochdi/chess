<?php

declare(strict_types=1);

namespace LeCercle\Tests\Unit\Puzzle;

use LeCercle\Chess\AttackDetector;
use LeCercle\Chess\Move;
use LeCercle\Chess\MoveGenerator;
use LeCercle\Chess\Position;
use LeCercle\Puzzle\MateSolver;
use PHPUnit\Framework\TestCase;

final class MateSolverTest extends TestCase
{
    /** Les tours roulent : Tb7 confine le roi à la 8e rangée, puis Ta8#. */
    public const LADDER = '7k/8/8/7p/8/8/1R6/R6K w - - 0 1';
    private const BACK_RANK = '6k1/5ppp/8/8/8/8/8/R3K3 w - - 0 1';

    private MateSolver $solver;
    private MoveGenerator $moves;

    protected function setUp(): void
    {
        $this->moves = new MoveGenerator(new AttackDetector());
        $this->solver = new MateSolver($this->moves);
    }

    /**
     * @param list<Move> $moves
     *
     * @return list<string>
     */
    private static function uci(array $moves): array
    {
        $uci = array_map(static fn(Move $m): string => $m->toUci(), $moves);
        sort($uci);

        return $uci;
    }

    public function testMateInOneFindsTheOnlyMatingMove(): void
    {
        $p = Position::fromFen(self::BACK_RANK);

        self::assertSame(['a1a8'], self::uci($this->solver->keyMoves($p, 1)));
        self::assertTrue($this->solver->isMate($p->apply($this->solver->keyMoves($p, 1)[0])));
        self::assertFalse($this->solver->isMate($p));
    }

    public function testMateInTwoNeedsAMovePlayableAgainstEveryDefence(): void
    {
        $p = Position::fromFen(self::LADDER);

        self::assertSame([], $this->solver->keyMoves($p, 1), 'pas de mat en 1');
        self::assertContains('b2b7', self::uci($this->solver->keyMoves($p, 2)));
        // Ta8+ chasse le roi en g7 : le mat n'est plus forcé.
        self::assertNotContains('a1a8', self::uci($this->solver->keyMoves($p, 2)));
    }

    public function testAStalemateReplyIsNotAForcedMate(): void
    {
        // Dc7 laisse le roi a8 sans coup et sans échec : pat.
        $p = Position::fromFen('k7/8/8/8/8/8/2Q5/4K3 w - - 0 1');
        $stalemating = array_filter(
            $this->moves->legalMoves($p),
            fn(Move $m): bool => $this->moves->legalMoves($p->apply($m)) === [] && !$this->moves->isInCheck($p->apply($m)),
        );

        self::assertContains('c2c7', self::uci(array_values($stalemating)));
        foreach ($stalemating as $move) {
            self::assertFalse($this->solver->forcesMate($p, $move, 2), $move->toUci() . ' fait pat');
        }
    }

    public function testStubbornestDefenceIsDeterministicAndPrefersTheFewestMates(): void
    {
        $afterKey = Position::fromFen(self::LADDER)->apply($this->solver->keyMoves(Position::fromFen(self::LADDER), 2)[0]);

        $first = $this->solver->stubbornestDefence($afterKey, 1);
        $second = $this->solver->stubbornestDefence($afterKey, 1);

        self::assertNotNull($first);
        self::assertSame($first->toUci(), $second?->toUci());
        self::assertNull($this->solver->stubbornestDefence(Position::fromFen(self::BACK_RANK)->apply($this->solver->keyMoves(Position::fromFen(self::BACK_RANK), 1)[0]), 1), 'après le mat, plus de défense');
    }
}
