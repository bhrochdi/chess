<?php

declare(strict_types=1);

namespace LeCercle\Tests\Unit\Game;

use LeCercle\Chess\Position;
use LeCercle\Game\Game;
use LeCercle\Game\PgnWriter;
use LeCercle\Shared\ValidationException;
use LeCercle\Tests\Unit\Chess\Ai\FixedRandom;
use PHPUnit\Framework\TestCase;

/** Parties d'échecs960 : position tirée au sort, roque « roi sur sa tour », stockage, PGN, revanche. */
final class Chess960GameTest extends TestCase
{
    use GameServiceFixture;

    private const CASTLING_START = '4k3/8/8/8/8/8/8/R3K2R w KQ - 0 1';

    protected function setUp(): void
    {
        $this->setUpFixture();
    }

    public function testVariantDefaultsToStandard(): void
    {
        $this->as(self::ALICE);
        $view = $this->service()->create('online', null, null, 'w');

        self::assertSame('standard', $view['variant']);
        self::assertSame(Position::initial()->toFen(), $view['fen']);
    }

    public function testOnlineChess960GameStartsFromTheDrawnPosition(): void
    {
        $this->as(self::ALICE);
        $view = $this->service(random: new FixedRandom(0.0))->create('online', null, null, 'w', 'chess960');

        self::assertSame('chess960', $view['variant']);
        self::assertSame(Position::chess960(0)->toFen(), $view['fen']);
        self::assertSame(Position::chess960(0)->toFen(), $this->games->get($view['id'])->startFen());
    }

    public function testTheDrawnPositionCoversTheWholeRange(): void
    {
        $this->as(self::ALICE);
        $last = $this->service(random: new FixedRandom(0.9999999))->create('online', null, null, 'w', 'chess960');

        self::assertSame(Position::chess960(959)->toFen(), $last['fen']);
    }

    public function testChess960IsRefusedForLocalGamesAndUnknownVariants(): void
    {
        $this->as(self::ALICE);
        $service = $this->service();

        try {
            $service->create('local', null, null, null, 'chess960');
            self::fail('Partie locale refusée.');
        } catch (ValidationException $e) {
            self::assertSame('Les échecs960 se jouent contre l’ordinateur ou en ligne.', $e->getMessage());
        }
        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('Variante inconnue.');
        $service->create('online', null, null, 'w', 'atomic');
    }

    public function testComputerGameInChess960IsPlayedFromItsStart(): void
    {
        $this->as(self::ALICE);
        $view = $this->service(random: new FixedRandom(0.5))->create('ai', 'ai-2', null, 'w', 'chess960');

        self::assertSame('chess960', $view['variant']);
        $game = $this->games->get($view['id']);
        self::assertTrue($game->isChess960());
        self::assertSame($game->startFen(), $game->position()->toFen());
    }

    public function testCastlingAcceptsBothNotationsAndIsStoredKingTakesRook(): void
    {
        $game = Game::online('g000000000001', self::ALICE, \LeCercle\Chess\Color::White, null, $this->t0, null, null, self::CASTLING_START);
        $game->join(self::BOB, $this->t0);

        $game->play(self::ALICE, 'e1g1', $this->rules, $this->t0);

        self::assertSame(['e1h1'], array_map(static fn($m): string => $m->uci, $game->moves()));
        self::assertSame('O-O', $game->moves()[0]->san);
        self::assertSame('4k3/8/8/8/8/8/8/R4RK1 b - - 1 1', $game->position()->toFen());
    }

    public function testLegalMovesOfferTheKingDestinationAliasOnlyWhenTheKingTravelsTwoFiles(): void
    {
        $p = Position::fromFen(self::CASTLING_START, true);
        $ucis = $this->rules->legalUcis($p);

        self::assertContains('e1h1', $ucis);
        self::assertContains('e1g1', $ucis);
        self::assertContains('e1a1', $ucis);
        self::assertContains('e1c1', $ucis);

        // Roi f1 : la case d'arrivée g1 est celle de la tour, un pas de roi ordinaire : aucun doublon.
        $near = Position::fromFen('4k3/8/8/8/8/8/8/5KR1 w G - 0 1', true);
        $nearUcis = $this->rules->legalUcis($near);
        self::assertSame(array_values(array_unique($nearUcis)), $nearUcis);
    }

    public function testStartFenSurvivesReplayAndSnapshot(): void
    {
        $game = Game::againstComputer('g000000000001', self::ALICE, \LeCercle\Chess\Ai\AiLevel::Beginner, null, $this->t0, \LeCercle\Chess\Color::White, self::CASTLING_START);
        $game->play(self::ALICE, 'e1c1', $this->rules, $this->t0);
        $restored = Game::restore($game->snapshot(), $this->rules);

        self::assertSame(self::CASTLING_START, $restored->startFen());
        self::assertSame($game->position()->toFen(), $restored->position()->toFen());
        self::assertSame('e1a1', $restored->moves()[0]->uci);
    }

    public function testRematchKeepsTheStartPosition(): void
    {
        $service = $this->service(random: new FixedRandom(0.25));
        $this->as(self::ALICE);
        $id = $service->create('online', null, null, 'w', 'chess960')['id'];
        $this->as(self::BOB);
        $service->join($id);
        $service->resign($id);
        $rematch = $service->rematch($id);

        self::assertSame('chess960', $rematch['variant']);
        self::assertSame($this->games->get($id)->startFen(), $this->games->get($rematch['id'])->startFen());
    }

    public function testPgnCarriesTheStartingFen(): void
    {
        $pgn = (new PgnWriter())->write('Partie', new \DateTimeImmutable('2026-11-12 10:00:00'), 'a', 'b', '*', ['O-O'], self::CASTLING_START);

        self::assertStringContainsString("[Variant \"Chess960\"]\n[SetUp \"1\"]\n[FEN \"" . self::CASTLING_START . "\"]\n\n", $pgn);
        self::assertStringNotContainsString('Variant', (new PgnWriter())->write('Partie', new \DateTimeImmutable('2026-11-12 10:00:00'), 'a', 'b', '*', []));
    }
}
