<?php

declare(strict_types=1);

namespace LeCercle\Tests\Unit\Game;

use LeCercle\Chess\Ai\GameAnalyzer;
use LeCercle\Chess\Ai\MateByChecks;
use LeCercle\Chess\Ai\PieceSquareEvaluator;
use LeCercle\Chess\Ai\PositionSearch;
use LeCercle\Game\GameAnalysisService;
use LeCercle\Game\GameService;
use LeCercle\Shared\Access;
use LeCercle\Shared\ConflictException;
use LeCercle\Shared\ForbiddenException;
use LeCercle\Shared\NotFoundException;
use LeCercle\Shared\TooManyRequestsException;
use LeCercle\Tests\Support\InMemoryAnalysisRepository;
use LeCercle\Tests\Support\InMemoryThrottle;
use PHPUnit\Framework\TestCase;

final class GameAnalysisServiceTest extends TestCase
{
    use GameServiceFixture;

    private const SCHOLARS_MATE = ['e2e4', 'e7e5', 'f1c4', 'b8c6', 'd1h5', 'g8f6', 'h5f7'];

    private GameService $games_service;
    private InMemoryAnalysisRepository $analyses;
    private InMemoryThrottle $throttle;
    private GameAnalysisService $analysis;

    protected function setUp(): void
    {
        $this->setUpFixture();
        $this->games_service = $this->service();
        $this->analyses = new InMemoryAnalysisRepository();
        $this->throttle = new InMemoryThrottle();
        $this->analysis = new GameAnalysisService(
            $this->games,
            $this->analyses,
            new Access($this->session, $this->members),
            $this->clock,
            $this->throttle,
            $this->rules,
            new GameAnalyzer(new PositionSearch($this->rules->generator(), new PieceSquareEvaluator()), new MateByChecks($this->rules->generator()), 3),
        );
    }

    /**
     * Joue la ligne à tour de rôle (alice les blancs, bob les noirs) ; alice reprend la main à la fin.
     *
     * @param list<string> $ucis
     */
    private function play(string $id, array $ucis): void
    {
        foreach ($ucis as $ply => $uci) {
            $this->as($ply % 2 === 0 ? self::ALICE : self::BOB);
            $this->games_service->move($id, $uci, $ply);
        }
        $this->as(self::ALICE);
    }

    private function finishedScholarsMate(): string
    {
        $id = $this->onlineGame($this->games_service);
        $this->play($id, self::SCHOLARS_MATE);

        return $id;
    }

    public function testAnalysesAFinishedGameAndKeepsTheResult(): void
    {
        $id = $this->finishedScholarsMate();

        $analysis = $this->analysis->analyze($id);

        self::assertSame(3, $analysis['depth']);
        self::assertCount(7, $analysis['plies']);
        self::assertSame(['uci', 'san', 'eval', 'loss'], array_slice(array_keys($analysis['plies'][0]), 0, 4));
        self::assertSame('Qxf7#', $analysis['plies'][6]['san']);
        self::assertSame(GameAnalyzer::CAP, $analysis['plies'][6]['eval']);
        self::assertSame(['w', 'b'], array_keys($analysis['summary']));
        self::assertSame(['acpl', 'inaccuracies', 'mistakes', 'blunders'], array_keys($analysis['summary']['w']));
        self::assertSame($analysis, $this->analyses->stored[$id]);
        self::assertSame($analysis, $this->analysis->find($id));
    }

    public function testAnalysesAChess960GameFromItsStartPositionCastlingIncluded(): void
    {
        $game = \LeCercle\Game\Game::online(
            'g960000000001',
            self::ALICE,
            \LeCercle\Chess\Color::White,
            null,
            $this->t0,
            null,
            null,
            '4k3/8/8/8/8/8/8/R3K2R w KQ - 0 1',
        );
        $game->join(self::BOB, $this->t0);
        $game->play(self::ALICE, 'e1h1', $this->rules, $this->t0);
        $game->play(self::BOB, 'e8e7', $this->rules, $this->t0);
        $game->resign(self::BOB, $this->t0);
        $this->games->add($game);
        $this->as(self::ALICE);

        $analysis = $this->analysis->analyze('g960000000001');

        self::assertCount(2, $analysis['plies']);
        self::assertSame('e1h1', $analysis['plies'][0]['uci']);
        self::assertSame('O-O', $analysis['plies'][0]['san']);
    }

    public function testBlackBlundersAreAnnotatedWithTheBetterMove(): void
    {
        $id = $this->finishedScholarsMate();

        $analysis = $this->analysis->analyze($id);

        // 6…Nf6?? laisse le mat ; la meilleure défense est donnée en notation algébrique.
        self::assertSame('??', $analysis['plies'][5]['mark']);
        self::assertSame('Nf6', $analysis['plies'][5]['san']);
        self::assertNotNull($analysis['plies'][5]['best']);
        self::assertGreaterThanOrEqual(1, $analysis['summary']['b']['blunders']);
    }

    public function testASecondRequestReadsTheStoredAnalysisWithoutComputingOrCounting(): void
    {
        $id = $this->finishedScholarsMate();
        $this->analysis->analyze($id);
        $this->as(self::BOB);

        $again = $this->analysis->analyze($id);

        self::assertSame($this->analyses->stored[$id], $again);
        self::assertSame(1, $this->analyses->saves);
        self::assertSame(['analysis:' . self::ALICE], $this->throttle->keys());
    }

    public function testFindIsNullUntilAnalysed(): void
    {
        $id = $this->finishedScholarsMate();
        $this->as(null);

        self::assertNull($this->analysis->find($id));
    }

    public function testAnOnlineGameIsReadableByEveryone(): void
    {
        $id = $this->finishedScholarsMate();
        $this->analysis->analyze($id);
        $this->as(null);

        self::assertCount(7, $this->analysis->find($id)['plies'] ?? []);
    }

    public function testRunningTheAnalysisNeedsAnAccount(): void
    {
        $id = $this->finishedScholarsMate();
        $this->as(null);

        $this->expectException(ForbiddenException::class);

        $this->analysis->analyze($id);
    }

    public function testAGameInProgressCannotBeAnalysed(): void
    {
        $id = $this->onlineGame($this->games_service);
        $this->play($id, ['e2e4', 'e7e5']);

        $this->expectException(ConflictException::class);
        $this->expectExceptionMessage(GameAnalysisService::NOT_FINISHED);

        $this->analysis->analyze($id);
    }

    public function testAGameWithoutMovesCannotBeAnalysed(): void
    {
        $id = $this->onlineGame($this->games_service);
        $this->games_service->resign($id);

        $this->expectException(ConflictException::class);
        $this->expectExceptionMessage(GameAnalysisService::NO_MOVE);

        $this->analysis->analyze($id);
    }

    public function testAGameOfMoreThanEightyPliesIsRefused(): void
    {
        $id = $this->onlineGame($this->games_service);
        $this->play($id, $this->longLine(GameAnalysisService::MAX_PLIES + 1));
        $this->games_service->resign($id);

        try {
            $this->analysis->analyze($id);
            self::fail('Une partie de 81 demi-coups ne s’analyse pas.');
        } catch (ConflictException $e) {
            self::assertSame(GameAnalysisService::TOO_LONG, $e->getMessage());
        }
        self::assertSame([], $this->throttle->keys());
    }

    public function testAGameOfExactlyEightyPliesIsAccepted(): void
    {
        $id = $this->onlineGame($this->games_service);
        $this->play($id, $this->longLine(GameAnalysisService::MAX_PLIES));
        $this->games_service->resign($id);

        self::assertCount(GameAnalysisService::MAX_PLIES, $this->analysis->analyze($id)['plies']);
    }

    public function testRunsAreThrottledPerAccount(): void
    {
        $ids = [];
        for ($i = 0; $i < GameAnalysisService::MAX_RUNS + 1; ++$i) {
            $ids[] = $this->oneMoveGame();
        }

        for ($i = 0; $i < GameAnalysisService::MAX_RUNS; ++$i) {
            $this->analysis->analyze($ids[$i]);
        }
        try {
            $this->analysis->analyze($ids[GameAnalysisService::MAX_RUNS]);
            self::fail('La septième analyse en dix minutes doit être refusée.');
        } catch (TooManyRequestsException $e) {
            self::assertSame(GameAnalysisService::TOO_MANY_RUNS, $e->getMessage());
        }

        // Relire une analyse déjà faite ne coûte rien, même une fois le plafond atteint.
        self::assertNotEmpty($this->analysis->analyze($ids[0]));

        $this->clock->advanceMs(GameAnalysisService::RUN_WINDOW_MS + 1);
        self::assertNotEmpty($this->analysis->analyze($ids[GameAnalysisService::MAX_RUNS]));
    }

    public function testALocalGameBelongsToItsOwner(): void
    {
        $this->as(self::ALICE);
        $id = $this->games_service->create('local', null, null, null)['id'];
        $this->games_service->move($id, 'e2e4', 0);
        $this->as(self::BOB);

        $this->expectException(NotFoundException::class);

        $this->analysis->analyze($id);
    }

    /** Partie en ligne d'un seul coup, finie par l'abandon des noirs ; un service neuf à chaque fois, pour ne pas atteindre la limite de défis. */
    private function oneMoveGame(): string
    {
        $games = $this->service();
        $id = $this->onlineGame($games);
        foreach (['e2e4'] as $ply => $uci) {
            $games->move($id, $uci, $ply);
        }
        $this->as(self::BOB);
        $games->resign($id);
        $this->as(self::ALICE);

        return $id;
    }

    /**
     * Ligne légale de $plies demi-coups : à chaque demi-coup, un coup choisi par une règle fixe parmi les coups légaux.
     * Elle s'arrête avant la fin de la partie (la règle est vérifiée par le test lui-même).
     *
     * @return list<string>
     */
    private function longLine(int $plies): array
    {
        $position = \LeCercle\Chess\Position::initial();
        $line = [];
        $keys = [];
        for ($ply = 0; $ply < $plies; ++$ply) {
            $legal = $this->rules->legalUcis($position);
            $uci = $legal[($ply * 7 + 3) % \count($legal)];
            $position = $position->apply($this->rules->moveFromUci($position, $uci));
            $keys[] = $position->repetitionKey();
            self::assertNull($this->rules->outcome($position, $keys), "La ligne de test finit trop tôt, au demi-coup {$ply}.");
            $line[] = $uci;
        }

        return $line;
    }
}
