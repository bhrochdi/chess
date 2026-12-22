<?php

declare(strict_types=1);

namespace LeCercle\Tests\Unit\Chess;

use LeCercle\Chess\Ai\AiLevel;
use LeCercle\Chess\AttackDetector;
use LeCercle\Chess\Move;
use LeCercle\Chess\MoveGenerator;
use LeCercle\Chess\Position;
use LeCercle\Tests\Unit\Chess\Ai\FixedRandom;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/** Échecs960 : positions de départ, FEN à colonnes de tour, roque « roi sur sa tour », perft de référence. */
final class Chess960Test extends TestCase
{
    private MoveGenerator $generator;

    protected function setUp(): void
    {
        $this->generator = new MoveGenerator(new AttackDetector());
    }

    /**
     * @param list<Move> $moves
     *
     * @return list<string>
     */
    private static function uci(array $moves): array
    {
        return array_map(static fn(Move $m): string => $m->toUci(), $moves);
    }

    public function testPosition518IsTheClassicalStart(): void
    {
        $p = Position::chess960(518);

        self::assertSame(Position::initial()->toFen(), $p->toFen());
        self::assertTrue($p->isChess960());
        self::assertFalse(Position::initial()->isChess960());
    }

    public function testThe960StartPositionsAreAllDistinctAndValid(): void
    {
        $seen = [];
        for ($id = 0; $id < 960; ++$id) {
            $fen = Position::chess960($id)->toFen();
            $placement = explode(' ', $fen)[0];
            $back = explode('/', $placement)[7];
            // Une seule paire de fous de couleurs opposées, le roi entre ses deux tours.
            self::assertSame(1, preg_match('/\A[a-z]{8}\z/', strtolower(explode('/', $placement)[0])));
            self::assertSame(strtoupper($back), strtoupper(explode('/', $placement)[0]));
            $letters = str_split($back);
            $king = array_search('K', $letters, true);
            $rooks = array_keys($letters, 'R', true);
            self::assertGreaterThan($rooks[0], $king);
            self::assertLessThan($rooks[1], $king);
            $bishops = array_keys($letters, 'B', true);
            self::assertNotSame($bishops[0] % 2, $bishops[1] % 2);
            $seen[$placement] = true;
        }
        self::assertCount(960, $seen);
    }

    public function testFenRoundTripKeepsOuterRooksAsKQkq(): void
    {
        $fen = Position::chess960(0)->toFen();

        self::assertSame($fen, Position::fromFen($fen, true)->toFen());
        self::assertStringContainsString(' KQkq ', $fen);
    }

    public function testFenWithInnerRookKeepsItsFileLetter(): void
    {
        // Deux tours blanches côté petit roque : la colonne f désigne l'intérieure ; d est la seule tour du grand roque.
        $fen = '4k3/8/8/8/8/8/8/3RKR1R w FQ - 0 1';
        $p = Position::fromFen($fen, true);

        self::assertSame($fen, $p->toFen());
        self::assertContains('e1f1', self::uci($this->generator->legalMoves($p)));
    }

    public function testCastlingIsNotedKingTakesRook(): void
    {
        $p = Position::fromFen('4k3/8/8/8/8/8/8/R3K2R w KQ - 0 1', true);
        $moves = self::uci($this->generator->legalMoves($p));

        self::assertContains('e1h1', $moves);
        self::assertContains('e1a1', $moves);
        self::assertNotContains('e1g1', $moves);
    }

    public function testCastlingMovesKingAndRookToTheirClassicalSquares(): void
    {
        $p = Position::fromFen('4k3/8/8/8/8/8/8/R3K2R w KQ - 0 1', true);
        $short = $this->castle($p, 'e1h1');
        $long = $this->castle($p, 'e1a1');

        self::assertSame('4k3/8/8/8/8/8/8/R4RK1 b - - 1 1', $short->toFen());
        self::assertSame('4k3/8/8/8/8/8/8/2KR3R b - - 1 1', $long->toFen());
    }

    public function testKingAndRookSwapWhenAdjacent(): void
    {
        // Roi f1, tour g1 : le roque court laisse le roi en g1 et met la tour en f1.
        $p = Position::fromFen('4k3/8/8/8/8/8/8/5KR1 w G - 0 1', true);

        self::assertSame('4k3/8/8/8/8/8/8/5RK1 b - - 1 1', $this->castle($p, 'f1g1')->toFen());
    }

    public function testKingThatStaysOnItsSquareStillCastles(): void
    {
        // Roi g1 : le grand roque l'envoie en c1, le petit roque ne bouge que la tour h1 → f1.
        $p = Position::fromFen('4k3/8/8/8/8/8/8/6KR w H - 0 1', true);

        self::assertSame('4k3/8/8/8/8/8/8/5RK1 b - - 1 1', $this->castle($p, 'g1h1')->toFen());
    }

    public function testCannotCastleThroughAnAttackedSquare(): void
    {
        $p = Position::fromFen('4k1r1/8/8/8/8/8/8/R3K2R w KQ - 0 1', true);
        $moves = self::uci($this->generator->legalMoves($p));

        self::assertNotContains('e1h1', $moves, 'g1 est attaquée');
        self::assertContains('e1a1', $moves);
    }

    public function testPinnedCastlingRookCannotCastle(): void
    {
        // La tour d1 est clouée sur le roi par la tour noire d8 : le roque lui ferait quitter la colonne… et laisserait le roi en échec.
        $p = Position::fromFen('3rk3/8/8/8/8/8/8/2KR4 w D - 0 1', true);

        self::assertNotContains('c1d1', self::uci($this->generator->legalMoves($p)));
    }

    public function testBlockedPathForbidsCastling(): void
    {
        $p = Position::fromFen('4k3/8/8/8/8/8/8/R2QK2R w KQ - 0 1', true);
        $moves = self::uci($this->generator->legalMoves($p));

        self::assertNotContains('e1a1', $moves);
        self::assertContains('e1h1', $moves);
    }

    public function testMovingTheRookLosesOnlyItsRight(): void
    {
        $p = Position::fromFen('4k3/8/8/8/8/8/8/R3K2R w KQ - 0 1', true);
        $after = $this->castle($p, 'e1h1');

        self::assertStringContainsString(' b - ', $after->toFen());
        $p2 = $p->apply($this->find($p, 'h1h2'));

        self::assertStringContainsString(' b Q ', $p2->toFen());
    }

    public function testStandardPositionsAreUnaffected(): void
    {
        $p = Position::fromFen('r3k2r/8/8/8/8/8/8/R3K2R w KQkq - 0 1');
        $moves = self::uci($this->generator->legalMoves($p));

        self::assertContains('e1g1', $moves);
        self::assertContains('e1c1', $moves);
        self::assertNotContains('e1h1', $moves);
    }

    public function testTheAiPlaysLegalMovesFromEveryKindOfStart(): void
    {
        foreach ([0, 100, 518, 777, 959] as $id) {
            $p = Position::chess960($id);
            $chooser = AiLevel::Beginner->chooser($this->generator, new FixedRandom(0.0));
            for ($ply = 0; $ply < 12; ++$ply) {
                $move = $chooser->choose($p);
                if ($move === null) {
                    break;
                }
                self::assertContains($move->toUci(), self::uci($this->generator->legalMoves($p)));
                $p = $p->apply($move);
            }
        }
    }

    /** @return array<string, array{string, list<int>}> */
    public static function perftCases(): array
    {
        return [
            'position 1' => ['bqnb1rkr/pp3ppp/3ppn2/2p5/5P2/P2P4/NPP1P1PP/BQ1BNRKR w HFhf - 2 9', [21, 528, 12189]],
            'position 2' => ['2nnrbkr/p1qppppp/8/1ppb4/6PP/3PP3/PPP2P2/BQNNRBKR w HEhe - 1 9', [21, 807, 18002]],
            'position 3' => ['b1q1rrkb/pppppppp/3nn3/8/P7/1PPP4/4PPPP/BQNNRKRB w GE - 1 9', [20, 479, 10471]],
            'position 5' => ['1rqbkrbn/1ppppp1p/1n6/p1N3p1/8/2P4P/PP1PPPP1/1RQBKRBN w FBfb - 0 9', [29, 502, 14569]],
        ];
    }

    /** @param list<int> $expected feuilles aux profondeurs 1, 2, 3 */
    #[DataProvider('perftCases')]
    #[Group('perft')]
    public function testPerft960(string $fen, array $expected): void
    {
        $p = Position::fromFen($fen, true);

        foreach ($expected as $i => $nodes) {
            self::assertSame($nodes, Perft::count($this->generator, $p, $i + 1), "profondeur " . ($i + 1));
        }
    }

    private function find(Position $p, string $uci): Move
    {
        foreach ($this->generator->legalMoves($p) as $m) {
            if ($m->toUci() === $uci) {
                return $m;
            }
        }
        self::fail('Coup absent : ' . $uci);
    }

    private function castle(Position $p, string $uci): Position
    {
        return $p->apply($this->find($p, $uci));
    }
}
