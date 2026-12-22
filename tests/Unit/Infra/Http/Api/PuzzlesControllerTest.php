<?php

declare(strict_types=1);

namespace LeCercle\Tests\Unit\Infra\Http\Api;

use LeCercle\Chess\AttackDetector;
use LeCercle\Chess\MoveGenerator;
use LeCercle\Chess\SanFormatter;
use LeCercle\Infra\Http\Api\PuzzlesController;
use LeCercle\Infra\Http\ExceptionMapper;
use LeCercle\Infra\Http\HttpKernel;
use LeCercle\Puzzle\MateSolver;
use LeCercle\Puzzle\Puzzle;
use LeCercle\Puzzle\PuzzleService;
use LeCercle\Shared\Access;
use LeCercle\Tests\Support\ArrayPuzzleCatalogue;
use LeCercle\Tests\Support\FakeSession;
use LeCercle\Tests\Support\FixedClock;
use LeCercle\Tests\Support\InMemoryMembers;
use LeCercle\Tests\Support\InMemorySolveRepository;
use LeCercle\Tests\Support\MemberFactory;
use LeCercle\Tests\Unit\Puzzle\MateSolverTest;
use PHPUnit\Framework\TestCase;

final class PuzzlesControllerTest extends TestCase
{
    private PuzzlesController $controller;

    protected function setUp(): void
    {
        $moves = new MoveGenerator(new AttackDetector());
        $this->controller = new PuzzlesController(new PuzzleService(
            new ArrayPuzzleCatalogue(new Puzzle('echelle', MateSolverTest::LADDER, 2)),
            new InMemorySolveRepository(),
            new MateSolver($moves),
            $moves,
            new SanFormatter($moves),
            new Access(new FakeSession('u000000000001'), new InMemoryMembers(MemberFactory::user())),
            new FixedClock(new \DateTimeImmutable('2026-12-22 10:00:00', new \DateTimeZone('UTC'))),
        ));
    }

    /** @return array{int, array<string, mixed>} */
    private function call(string $json): array
    {
        $response = (new HttpKernel(new ExceptionMapper(fn() => null)))->handle('POST', $json, fn() => $this->controller->routes());

        return [$response->status, json_decode($response->json, true, 512, JSON_THROW_ON_ERROR)];
    }

    public function testTodayIsPublicAndNeverContainsTheSolution(): void
    {
        [$status, $body] = $this->call('{"action":"today"}');

        self::assertSame(200, $status);
        self::assertSame('2026-12-22', $body['puzzle']['day']);
        self::assertStringNotContainsString('Ra7', json_encode($body, JSON_THROW_ON_ERROR));
    }

    public function testAttemptAnswersWrongContinueAndSolved(): void
    {
        self::assertSame('wrong', $this->call('{"action":"attempt","day":"2026-12-22","moves":["a1a8"]}')[1]['status']);
        self::assertSame('continue', $this->call('{"action":"attempt","day":"2026-12-22","moves":["b2b7"]}')[1]['status']);

        [$status, $body] = $this->call('{"action":"attempt","day":"2026-12-22","moves":["b2b7","a1a8"]}');
        self::assertSame(200, $status);
        self::assertSame(['solved', 1], [$body['status'], $body['streak']['current']]);
    }

    public function testErrorsMapToHttpStatuses(): void
    {
        [$status, $body] = $this->call('{"action":"attempt","day":"2026-12-21","moves":["b2b7"]}');
        self::assertSame([409, 'Le problème a changé : recharge la page.'], [$status, $body['error']]);

        self::assertSame(422, $this->call('{"action":"attempt","day":"2026-12-22","moves":["a1h8"]}')[0]);
        self::assertSame(422, $this->call('{"action":"attempt","day":"2026-12-22","moves":[12]}')[0]);
        self::assertSame(422, $this->call('{"action":"attempt","day":"2026-12-22","moves":[]}')[0]);
    }

    public function testSolution(): void
    {
        [$status, $body] = $this->call('{"action":"solution","day":"2026-12-22"}');

        self::assertSame(200, $status);
        self::assertSame(['Ra7', 'h4', 'Rb8#'], $body['line']);
    }
}
