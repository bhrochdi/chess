<?php

declare(strict_types=1);

namespace LeCercle\Tests\Unit\Puzzle;

use LeCercle\Chess\AttackDetector;
use LeCercle\Chess\MoveGenerator;
use LeCercle\Chess\SanFormatter;
use LeCercle\Puzzle\MateSolver;
use LeCercle\Puzzle\Puzzle;
use LeCercle\Puzzle\PuzzleService;
use LeCercle\Shared\Access;
use LeCercle\Shared\ConflictException;
use LeCercle\Shared\ValidationException;
use LeCercle\Tests\Support\ArrayPuzzleCatalogue;
use LeCercle\Tests\Support\FakeSession;
use LeCercle\Tests\Support\FixedClock;
use LeCercle\Tests\Support\InMemoryMembers;
use LeCercle\Tests\Support\InMemorySolutionMemo;
use LeCercle\Tests\Support\InMemorySolveRepository;
use LeCercle\Tests\Support\MemberFactory;
use PHPUnit\Framework\TestCase;

final class PuzzleServiceTest extends TestCase
{
    private const ALICE = 'u000000000001';
    private const TODAY = '2026-12-22';

    private FakeSession $session;
    private FixedClock $clock;
    private InMemorySolveRepository $solves;
    private PuzzleService $service;

    protected function setUp(): void
    {
        $this->session = new FakeSession(self::ALICE);
        $this->clock = new FixedClock(new \DateTimeImmutable(self::TODAY . ' 10:00:00', new \DateTimeZone('UTC')));
        $this->solves = new InMemorySolveRepository();
        $this->service = $this->serviceWith(new Puzzle('echelle', MateSolverTest::LADDER, 2));
    }

    private function serviceWith(Puzzle ...$puzzles): PuzzleService
    {
        $moves = new MoveGenerator(new AttackDetector());

        return new PuzzleService(
            new ArrayPuzzleCatalogue(...$puzzles),
            $this->solves,
            new MateSolver($moves),
            $moves,
            new SanFormatter($moves),
            new Access($this->session, new InMemoryMembers(MemberFactory::user(self::ALICE), MemberFactory::guest(), MemberFactory::suspended())),
            $this->clock,
        );
    }

    public function testTodayShowsThePositionWithoutTheSolution(): void
    {
        $today = $this->service->today();

        self::assertSame(self::TODAY, $today['day']);
        self::assertSame(MateSolverTest::LADDER, $today['fen']);
        self::assertSame(['w', 2, true, false], [$today['side'], $today['mateIn'], $today['registered'], $today['solved']]);
        self::assertSame(['current' => 0, 'best' => 0], $today['streak']);
        self::assertSame(['day', 'fen', 'side', 'mateIn', 'board', 'registered', 'solved', 'streak'], array_keys($today));
        self::assertSame(['id', 'fen', 'legalMoves', 'inCheck', 'lastMove', 'moves'], array_keys($today['board']));
        self::assertSame(MateSolverTest::LADDER, $today['board']['fen']);
        self::assertContains('b2b7', $today['board']['legalMoves']);
        self::assertFalse($today['board']['inCheck']);
        self::assertNull($today['board']['lastMove']);
    }

    public function testTheCatalogueTurnsOneEntryPerDayAndLoops(): void
    {
        $moves = new MoveGenerator(new AttackDetector());
        $service = new PuzzleService(
            new ArrayPuzzleCatalogue(new Puzzle('a', MateSolverTest::LADDER, 2), new Puzzle('b', '6k1/5ppp/8/8/8/8/8/R3K3 w - - 0 1', 1)),
            $this->solves,
            new MateSolver($moves),
            $moves,
            new SanFormatter($moves),
            new Access($this->session, new InMemoryMembers(MemberFactory::user(self::ALICE))),
            $this->clock,
        );

        $first = $service->today()['fen'];
        $this->clock->advanceMs(86_400_000);
        $second = $service->today()['fen'];
        $this->clock->advanceMs(86_400_000);

        self::assertNotSame($first, $second);
        self::assertSame($first, $service->today()['fen']);
    }

    public function testAWrongMoveIsReportedWithoutRevealingTheKey(): void
    {
        self::assertSame(['status' => 'wrong'], $this->service->attempt(self::TODAY, ['a1a8']));
        self::assertSame(['status' => 'wrong'], $this->service->attempt(self::TODAY, ['h1g1']));
    }

    public function testTheRightKeyMoveGetsTheStubbornestDefenceAsAReply(): void
    {
        $result = $this->service->attempt(self::TODAY, ['b2b7']);

        self::assertSame('continue', $result['status']);
        self::assertSame('h5h4', $result['reply']);
        self::assertSame(['7k/1R6/8/7p/8/8/8/R6K b - - 1 1', '7k/1R6/8/8/7p/8/8/R6K w - - 0 2'], array_column($result['shown'], 'fen'));
        self::assertSame(['from' => 'b2', 'to' => 'b7'], $result['shown'][0]['lastMove']);
        self::assertSame(['from' => 'h5', 'to' => 'h4'], $result['shown'][1]['lastMove']);
        self::assertSame(['b2b7', 'h5h4'], $result['shown'][1]['moves']);
        self::assertContains('a1a8', $result['shown'][1]['legalMoves']);
    }

    public function testMatingSolvesTheDayAndStartsTheStreakOfARegisteredAccount(): void
    {
        $result = $this->service->attempt(self::TODAY, ['b2b7', 'a1a8']);

        self::assertSame('solved', $result['status']);
        self::assertTrue($result['shown'][0]['inCheck'], 'la position finale montre le roi maté');
        self::assertSame([], $result['shown'][0]['legalMoves']);
        self::assertTrue($result['registered']);
        self::assertSame(['current' => 1, 'best' => 1], $result['streak']);
        self::assertSame([self::TODAY], $this->solves->days(self::ALICE, 10));
        self::assertTrue($this->service->today()['solved']);
    }

    public function testSolvingTwiceDoesNotCountTwice(): void
    {
        $this->service->attempt(self::TODAY, ['b2b7', 'a1a8']);
        $result = $this->service->attempt(self::TODAY, ['b2b7', 'a1a8']);

        self::assertSame(['current' => 1, 'best' => 1], $result['streak']);
        self::assertCount(1, $this->solves->days(self::ALICE, 10));
    }

    public function testSolvingOnConsecutiveDaysGrowsTheStreak(): void
    {
        $this->service->attempt(self::TODAY, ['b2b7', 'a1a8']);
        $this->clock->advanceMs(86_400_000);
        $result = $this->service->attempt('2026-12-23', ['b2b7', 'a1a8']);

        self::assertSame(['current' => 2, 'best' => 2], $result['streak']);
    }

    public function testAGuestOrVisitorCanSolveButKeepsNoStreak(): void
    {
        foreach ([MemberFactory::guest()->id, 'u0000000000ff'] as $who) {
            $this->session->logIn($who);
            $result = $this->service->attempt(self::TODAY, ['b2b7', 'a1a8']);

            self::assertSame(['status' => 'solved', 'shown' => $result['shown'], 'registered' => false, 'streak' => null], $result);
            self::assertNull($this->service->today()['streak']);
        }
        self::assertSame([], $this->solves->days(MemberFactory::guest()->id, 10));
    }

    public function testASuspendedAccountKeepsNoStreak(): void
    {
        $this->session->logIn(MemberFactory::suspended()->id);

        self::assertFalse($this->service->attempt(self::TODAY, ['b2b7', 'a1a8'])['registered']);
    }

    public function testAnotherDayIsRefused(): void
    {
        $this->expectException(ConflictException::class);
        $this->expectExceptionMessage('Le problème a changé : recharge la page.');

        $this->service->attempt('2026-12-21', ['b2b7']);
    }

    /** @return iterable<string, array{list<string>}> */
    public static function invalidAttempts(): iterable
    {
        yield 'aucun coup' => [[]];
        yield 'coup illégal' => [['a1h8']];
        yield 'trop de coups' => [['b2b7', 'a1a8', 'h1g1']];
    }

    /** @param list<string> $moves */
    #[\PHPUnit\Framework\Attributes\DataProvider('invalidAttempts')]
    public function testInvalidAttemptsAreRefused(array $moves): void
    {
        $this->expectException(ValidationException::class);

        $this->service->attempt(self::TODAY, $moves);
    }

    /** Plusieurs coups clés existent (Ta7 comme Tb7) : la solution donnée est la première par ordre UCI. */
    public function testSolutionGivesTheLineInAlgebraicNotationAndDoesNotSolve(): void
    {
        self::assertSame(['line' => ['Ra7', 'h4', 'Rb8#']], $this->service->solution(self::TODAY));
        self::assertSame([], $this->solves->days(self::ALICE, 10));
    }

    /** La page publique : l'énoncé du jour, et le problème de la veille résolu. Rien d'autre ne sort du service. */
    public function testPublishedSolvesYesterdayAndOnlyStatesToday(): void
    {
        $service = $this->serviceWith(new Puzzle('a', MateSolverTest::LADDER, 2), new Puzzle('b', '6k1/5ppp/8/8/8/8/8/R3K3 w - - 0 1', 1));
        $memo = new InMemorySolutionMemo();
        $tomorrow = $service->today()['fen'] === MateSolverTest::LADDER ? '+1 day' : '+0 day';
        $this->clock->set($this->clock->now()->modify($tomorrow));

        ['today' => $today, 'yesterday' => $yesterday] = $service->published($memo);
        self::assertSame(['day', 'fen', 'side', 'mateIn'], array_keys($today));
        self::assertSame($service->day(), $today['day']);
        self::assertNotNull($yesterday);
        self::assertSame($this->clock->now()->modify('-1 day')->format('Y-m-d'), $yesterday['day']);
        self::assertSame([MateSolverTest::LADDER, 'w', 2], [$yesterday['fen'], $yesterday['side'], $yesterday['mateIn']]);
        self::assertSame(['Ra7', 'h4', 'Rb8#'], $yesterday['line']);
        self::assertSame([2, 'b2b8', '1R5k/R7/8/8/7p/8/8/7K b - - 1 2'], [$yesterday['replies'], $yesterday['last'], $yesterday['final']]);

        // Gardée : la visite suivante ne recalcule pas.
        $memo->kept[MateSolverTest::LADDER]['line'] = ['déjà calculée'];
        self::assertSame(['déjà calculée'], $service->published($memo)['yesterday']['line'] ?? null);
    }

    public function testYesterdayFollowsMidnightUtc(): void
    {
        $service = $this->serviceWith(new Puzzle('a', MateSolverTest::LADDER, 2), new Puzzle('b', '6k1/5ppp/8/8/8/8/8/R3K3 w - - 0 1', 1));
        $this->clock->set(new \DateTimeImmutable('2026-12-31 23:59:59', new \DateTimeZone('UTC')));
        $before = $service->published(new InMemorySolutionMemo());
        $this->clock->set(new \DateTimeImmutable('2027-01-01 01:00:00', new \DateTimeZone('Africa/Tunis')));
        $after = $service->published(new InMemorySolutionMemo());

        self::assertSame(['2026-12-31', '2026-12-30'], [$before['today']['day'], $before['yesterday']['day'] ?? null]);
        self::assertSame(['2027-01-01', '2026-12-31'], [$after['today']['day'], $after['yesterday']['day'] ?? null]);
        self::assertSame($before['today']['fen'], $after['yesterday']['fen'] ?? null);
    }

    public function testASinglePuzzleIsNeverSolvedInPublic(): void
    {
        self::assertNull($this->service->published(new InMemorySolutionMemo())['yesterday'], 'le problème d’hier est encore celui du jour');
    }

    public function testSolutionOfAnotherDayIsRefused(): void
    {
        $this->expectException(ConflictException::class);

        $this->service->solution('2026-12-20');
    }
}
