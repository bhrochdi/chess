<?php

declare(strict_types=1);

namespace LeCercle\Tests\Unit\Infra\Http\Api;

use LeCercle\Chess\Ai\GameAnalyzer;
use LeCercle\Chess\Ai\MateByChecks;
use LeCercle\Chess\Ai\PieceSquareEvaluator;
use LeCercle\Chess\Ai\PositionSearch;
use LeCercle\Game\GameAnalysisService;
use LeCercle\Infra\Http\Api\AnalysisController;
use LeCercle\Infra\Http\ExceptionMapper;
use LeCercle\Infra\Http\HttpKernel;
use LeCercle\Shared\Access;
use LeCercle\Tests\Support\InMemoryAnalysisRepository;
use LeCercle\Tests\Support\InMemoryThrottle;
use LeCercle\Tests\Unit\Game\GameServiceFixture;
use PHPUnit\Framework\TestCase;

final class AnalysisControllerTest extends TestCase
{
    use GameServiceFixture;

    private InMemoryAnalysisRepository $analyses;

    protected function setUp(): void
    {
        $this->setUpFixture();
        $this->analyses = new InMemoryAnalysisRepository();
    }

    /** @return array{int, array<string, mixed>} */
    private function call(string $json, ?string $userId): array
    {
        $this->as($userId);
        $service = new GameAnalysisService(
            $this->games,
            $this->analyses,
            new Access($this->session, $this->members),
            $this->clock,
            new InMemoryThrottle(),
            $this->rules,
            new GameAnalyzer(new PositionSearch($this->rules->generator(), new PieceSquareEvaluator()), new MateByChecks($this->rules->generator()), 3),
        );
        $response = (new HttpKernel(new ExceptionMapper(fn() => null)))
            ->handle('POST', $json, fn() => (new AnalysisController($service))->routes());

        return [$response->status, json_decode($response->json, true, 512, JSON_THROW_ON_ERROR)];
    }

    private function resignedGame(): string
    {
        $games = $this->service();
        $id = $this->onlineGame($games);
        $games->move($id, 'e2e4', 0);
        $games->resign($id);

        return $id;
    }

    public function testGetAnswersNullThenTheAnalysisOnceRun(): void
    {
        $id = $this->resignedGame();

        self::assertSame([200, ['ok' => true, 'analysis' => null]], $this->call('{"action":"get","id":"' . $id . '"}', null));

        [$status, $run] = $this->call('{"action":"run","id":"' . $id . '"}', self::ALICE);
        self::assertSame(200, $status);
        self::assertSame(['depth', 'startEval', 'plies', 'summary'], array_keys($run['analysis']));
        self::assertSame('e4', $run['analysis']['plies'][0]['san']);

        [, $get] = $this->call('{"action":"get","id":"' . $id . '"}', null);
        self::assertSame($run['analysis'], $get['analysis']);
    }

    public function testRunNeedsAnAccount(): void
    {
        $id = $this->resignedGame();

        [$status, $body] = $this->call('{"action":"run","id":"' . $id . '"}', null);

        self::assertSame(403, $status);
        self::assertSame('Connexion requise.', $body['error']);
    }

    public function testRunOnAGameInProgressIsAConflict(): void
    {
        $id = $this->onlineGame($this->service());

        [$status, $body] = $this->call('{"action":"run","id":"' . $id . '"}', self::ALICE);

        self::assertSame(409, $status);
        self::assertSame(GameAnalysisService::NOT_FINISHED, $body['error']);
    }

    public function testUnknownGameIsNotFound(): void
    {
        [$status, $body] = $this->call('{"action":"get","id":"g000000000000"}', self::ALICE);

        self::assertSame(404, $status);
        self::assertSame('Partie introuvable.', $body['error']);
    }
}
