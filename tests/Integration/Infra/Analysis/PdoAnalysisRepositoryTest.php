<?php

declare(strict_types=1);

namespace LeCercle\Tests\Integration\Infra\Analysis;

use LeCercle\Game\ChessRules;
use LeCercle\Game\Game;
use LeCercle\Infra\Analysis\PdoAnalysisRepository;
use LeCercle\Infra\Game\PdoGameRepository;
use LeCercle\Tests\Integration\DatabaseTestCase;

final class PdoAnalysisRepositoryTest extends DatabaseTestCase
{
    private const ANALYSIS = ['depth' => 3, 'plies' => [['uci' => 'e2e4', 'san' => 'e4', 'eval' => 35, 'loss' => 0]], 'summary' => ['w' => ['acpl' => 0]]];

    private function setUpGame(): string
    {
        $now = new \DateTimeImmutable('2026-12-22 10:00:00', new \DateTimeZone('UTC'));
        $games = new PdoGameRepository(self::pdo(), ChessRules::standard());
        $game = Game::local($games->nextId(), 'u000000000001', null, $now);
        $games->add($game);

        return $game->id();
    }

    public function testSavesAndFindsTheAnalysisAsReceived(): void
    {
        $id = $this->setUpGame();
        $repo = new PdoAnalysisRepository(self::pdo());
        self::assertNull($repo->find($id));

        $repo->save($id, self::ANALYSIS, new \DateTimeImmutable('2026-12-22 10:05:00', new \DateTimeZone('UTC')));

        self::assertSame(self::ANALYSIS, $repo->find($id));
    }

    public function testTheFirstAnalysisIsKept(): void
    {
        $id = $this->setUpGame();
        $repo = new PdoAnalysisRepository(self::pdo());
        $at = new \DateTimeImmutable('2026-12-22 10:05:00', new \DateTimeZone('UTC'));

        $repo->save($id, self::ANALYSIS, $at);
        $repo->save($id, ['depth' => 4, 'plies' => [], 'summary' => []], $at);

        self::assertSame(3, $repo->find($id)['depth'] ?? null);
    }

    public function testTheAnalysisDisappearsWithTheGame(): void
    {
        $id = $this->setUpGame();
        $repo = new PdoAnalysisRepository(self::pdo());
        $repo->save($id, self::ANALYSIS, new \DateTimeImmutable('2026-12-22 10:05:00', new \DateTimeZone('UTC')));

        (new PdoGameRepository(self::pdo(), ChessRules::standard()))->delete($id);

        self::assertNull($repo->find($id));
    }
}
