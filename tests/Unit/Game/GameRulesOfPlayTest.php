<?php

declare(strict_types=1);

namespace LeCercle\Tests\Unit\Game;

use LeCercle\Chess\Ai\AiLevel;
use LeCercle\Chess\Color;
use LeCercle\Chess\Result;
use LeCercle\Chess\Square;
use LeCercle\Game\ChessRules;
use LeCercle\Game\FinishReason;
use LeCercle\Game\Game;
use LeCercle\Game\GameClock;
use LeCercle\Game\GameStatus;
use LeCercle\Shared\ConflictException;
use LeCercle\Shared\ForbiddenException;
use LeCercle\Shared\TimeControl;
use PHPUnit\Framework\TestCase;

final class GameRulesOfPlayTest extends TestCase
{
    private const ALICE = 'u000000000001';
    private const BOB = 'u000000000002';
    private const CAROL = 'u000000000003';
    private const SCHOLARS_MATE = ['e2e4', 'e7e5', 'f1c4', 'b8c6', 'd1h5', 'g8f6', 'h5f7'];

    private \DateTimeImmutable $t0;
    private ChessRules $rules;

    protected function setUp(): void
    {
        $this->t0 = new \DateTimeImmutable('2026-11-12 10:00:00.000', new \DateTimeZone('UTC'));
        $this->rules = ChessRules::standard();
    }

    private function at(int $ms): \DateTimeImmutable
    {
        return $this->t0->modify("+$ms milliseconds");
    }

    private function online(?TimeControl $tc = new TimeControl(300, 0)): Game
    {
        return Game::online('g000000000001', self::ALICE, Color::White, $tc, $this->t0);
    }

    /** Partie en ligne alice (blancs) contre bob (noirs), commencée à $t0. */
    private function onlinePlaying(?TimeControl $tc = new TimeControl(300, 0)): Game
    {
        $game = $this->online($tc);
        $game->join(self::BOB, $this->t0);

        return $game;
    }

    private function local(?TimeControl $tc = null): Game
    {
        return Game::local('g000000000001', self::ALICE, $tc, $this->t0);
    }

    private function computer(?TimeControl $tc = null): Game
    {
        return Game::againstComputer('g000000000001', self::ALICE, AiLevel::Beginner, $tc, $this->t0);
    }

    /** @param list<string> $ucis */
    private function playAll(Game $game, array $ucis): void
    {
        foreach ($ucis as $uci) {
            $game->play(self::ALICE, $uci, $this->rules, $this->t0);
        }
    }

    private function computerPlays(Game $game, string $uci): void
    {
        $game->playComputer($this->rules->moveFromUci($game->position(), $uci), $this->rules, $this->t0);
    }

    private function clockOf(Game $game): GameClock
    {
        $clock = $game->clock();
        self::assertNotNull($clock);

        return $clock;
    }

    public function testOnlineGameWaitsForAnOpponent(): void
    {
        $game = $this->online();

        self::assertSame(GameStatus::Open, $game->status());
        self::assertSame(self::ALICE, $game->whiteId());
        self::assertNull($game->blackId());
        self::assertSame([Color::White], $game->colorsOf(self::ALICE));
        self::assertNull($this->clockOf($game)->running);
    }

    public function testCreatorMayTakeBlack(): void
    {
        $game = Game::online('g000000000001', self::ALICE, Color::Black, null, $this->t0);

        self::assertNull($game->whiteId());
        self::assertSame(self::ALICE, $game->blackId());
        self::assertSame(self::ALICE, $game->ownerId());

        $game->join(self::BOB, $this->t0);
        self::assertSame(self::BOB, $game->whiteId());
        // Sans cadence, la pendule n'est pas absente : chrono ascendant, lancé pour les blancs qui rejoignent.
        self::assertTrue($this->clockOf($game)->countUp);
        self::assertSame(Color::White, $this->clockOf($game)->running);
    }

    public function testJoinStartsTheGameAndWhitesClock(): void
    {
        $game = $this->online();
        $game->join(self::BOB, $this->at(1000));

        self::assertSame(GameStatus::Playing, $game->status());
        self::assertSame(self::BOB, $game->blackId());
        self::assertSame(Color::White, $this->clockOf($game)->running);
        self::assertEquals($this->at(1000), $this->clockOf($game)->since);
        self::assertEquals($this->at(1000), $game->updatedAt());
    }

    public function testJoinByAPlayerIsANoOp(): void
    {
        $game = $this->online();
        $game->join(self::ALICE, $this->at(1000));

        self::assertSame(GameStatus::Open, $game->status());
        self::assertNull($game->blackId());
        self::assertEquals($this->t0, $game->updatedAt());
    }

    public function testJoinOfAStartedGameIsConflict(): void
    {
        $game = $this->onlinePlaying();

        $this->expectException(ConflictException::class);
        $this->expectExceptionMessage('Cette partie a déjà commencé.');
        $game->join(self::CAROL, $this->t0);
    }

    public function testJoinByAPlayerOfAStartedGameIsANoOp(): void
    {
        $game = $this->onlinePlaying();
        $game->join(self::BOB, $this->at(5000));

        self::assertEquals($this->t0, $this->clockOf($game)->since);
    }

    public function testMoveBeforeTheOpponentJoinsIsConflict(): void
    {
        $this->expectException(ConflictException::class);
        $this->expectExceptionMessage('La partie n’est pas en cours.');
        $this->online()->play(self::ALICE, 'e2e4', $this->rules, $this->t0);
    }

    public function testOnlineMovesAlternateBetweenThePlayers(): void
    {
        $game = $this->onlinePlaying();
        $game->play(self::ALICE, 'e2e4', $this->rules, $this->at(1000));

        self::assertSame(299000, $this->clockOf($game)->whiteMs);

        $this->expectException(ConflictException::class);
        $this->expectExceptionMessage('Ce n’est pas ton tour.');
        $game->play(self::ALICE, 'e7e5', $this->rules, $this->at(2000));
    }

    public function testResign(): void
    {
        $game = $this->onlinePlaying();
        $game->resign(self::BOB, $this->at(3000));

        self::assertSame(GameStatus::Finished, $game->status());
        self::assertSame(Result::WhiteWins, $game->result());
        self::assertSame(FinishReason::Resignation, $game->reason());
        self::assertNull($this->clockOf($game)->running);
        self::assertSame(297000, $this->clockOf($game)->whiteMs);
    }

    public function testResignByWhiteGivesBlackTheWin(): void
    {
        $game = $this->onlinePlaying();
        $game->resign(self::ALICE, $this->t0);

        self::assertSame(Result::BlackWins, $game->result());
    }

    public function testResignByAStrangerIsForbidden(): void
    {
        $this->expectException(ForbiddenException::class);
        $this->expectExceptionMessage('Tu ne joues pas cette partie.');
        $this->onlinePlaying()->resign(self::CAROL, $this->t0);
    }

    public function testResignInALocalGameIsConflict(): void
    {
        $this->expectException(ConflictException::class);
        $this->expectExceptionMessage('Abandon réservé aux parties en ligne et contre l’ordinateur.');
        $this->local()->resign(self::ALICE, $this->t0);
    }

    public function testResignAgainstTheComputerLosesTheGame(): void
    {
        $white = Game::againstComputer('g000000000001', self::ALICE, AiLevel::Master, null, $this->t0);
        $white->resign(self::ALICE, $this->at(1000));

        self::assertSame(GameStatus::Finished, $white->status());
        self::assertSame(Result::BlackWins, $white->result());
        self::assertSame(FinishReason::Resignation, $white->reason());

        $black = Game::againstComputer('g000000000002', self::ALICE, AiLevel::Master, null, $this->t0, Color::Black);
        $black->resign(self::ALICE, $this->at(1000));

        self::assertSame(Result::WhiteWins, $black->result());
    }

    public function testOnlyTheOwnerResignsAgainstTheComputer(): void
    {
        $game = Game::againstComputer('g000000000001', self::ALICE, AiLevel::Master, null, $this->t0);

        $this->expectException(ForbiddenException::class);
        $game->resign(self::BOB, $this->t0);
    }

    public function testDrawStaysOnlineOnlyAgainstTheComputer(): void
    {
        $game = Game::againstComputer('g000000000001', self::ALICE, AiLevel::Master, null, $this->t0);

        $this->expectException(ConflictException::class);
        $game->offerDraw(self::ALICE, $this->t0);
    }

    public function testResignOfAFinishedGameIsConflict(): void
    {
        $game = $this->onlinePlaying();
        $game->resign(self::BOB, $this->t0);

        $this->expectException(ConflictException::class);
        $this->expectExceptionMessage('La partie n’est pas en cours.');
        $game->resign(self::ALICE, $this->t0);
    }

    public function testDrawOfferAndAcceptance(): void
    {
        $game = $this->onlinePlaying();
        $game->offerDraw(self::ALICE, $this->at(1000));

        self::assertSame(Color::White, $game->drawOffer());

        try {
            $game->acceptDraw(self::ALICE, $this->at(2000));
            self::fail('Accepter sa propre proposition doit être refusé.');
        } catch (ConflictException $e) {
            self::assertSame('Aucune proposition de nulle à accepter.', $e->getMessage());
        }

        $game->acceptDraw(self::BOB, $this->at(2000));

        self::assertSame(GameStatus::Finished, $game->status());
        self::assertSame(Result::Draw, $game->result());
        self::assertSame(FinishReason::Agreement, $game->reason());
        self::assertNull($game->drawOffer());
    }

    public function testAcceptDrawWithoutOfferIsConflict(): void
    {
        $this->expectException(ConflictException::class);
        $this->expectExceptionMessage('Aucune proposition de nulle à accepter.');
        $this->onlinePlaying()->acceptDraw(self::BOB, $this->t0);
    }

    public function testDrawRefusals(): void
    {
        $refusals = [
            'local, offre' => [fn() => $this->local()->offerDraw(self::ALICE, $this->t0), ConflictException::class, 'Nulle par accord réservée aux parties en ligne.'],
            'local, acceptation' => [fn() => $this->local()->acceptDraw(self::ALICE, $this->t0), ConflictException::class, 'Nulle par accord réservée aux parties en ligne.'],
            'ouverte, offre' => [fn() => $this->online()->offerDraw(self::ALICE, $this->t0), ConflictException::class, 'La partie n’est pas en cours.'],
            'ouverte, acceptation' => [fn() => $this->online()->acceptDraw(self::ALICE, $this->t0), ConflictException::class, 'La partie n’est pas en cours.'],
            'étrangère, offre' => [fn() => $this->onlinePlaying()->offerDraw(self::CAROL, $this->t0), ForbiddenException::class, 'Tu ne joues pas cette partie.'],
            'étrangère, acceptation' => [fn() => $this->onlinePlaying()->acceptDraw(self::CAROL, $this->t0), ForbiddenException::class, 'Tu ne joues pas cette partie.'],
        ];
        foreach ($refusals as $case => [$call, $class, $message]) {
            try {
                $call();
                self::fail("$case : exception attendue.");
            } catch (ConflictException|ForbiddenException $e) {
                self::assertInstanceOf($class, $e, $case);
                self::assertSame($message, $e->getMessage(), $case);
            }
        }
    }

    public function testAMoveClearsTheDrawOffer(): void
    {
        $game = $this->onlinePlaying();
        $game->offerDraw(self::ALICE, $this->t0);
        $game->play(self::ALICE, 'e2e4', $this->rules, $this->t0);

        self::assertNull($game->drawOffer());
    }

    public function testFlagFallFinishesOnTime(): void
    {
        $game = $this->onlinePlaying(new TimeControl(60, 0));

        self::assertFalse($game->checkFlag($this->at(59999)));
        self::assertSame(GameStatus::Playing, $game->status());

        self::assertTrue($game->checkFlag($this->at(60000)));
        self::assertSame(GameStatus::Finished, $game->status());
        self::assertSame(Result::BlackWins, $game->result());
        self::assertSame(FinishReason::Time, $game->reason());
        self::assertNull($this->clockOf($game)->running);
        self::assertSame(0, $this->clockOf($game)->whiteMs);
        self::assertEquals($this->at(60000), $game->updatedAt());

        self::assertFalse($game->checkFlag($this->at(70000)));
    }

    public function testWhiteFlagsAgainstABareKing(): void
    {
        $game = $this->local(new TimeControl(60, 0));
        // Partie légale depuis la position initiale. Les noirs viennent de jouer leur roi seul.
        $this->playAll($game, [
            'b1c3', 'g7g6', 'c3e4', 'd7d6', 'e4d6', 'e8d7',
            'd6f7', 'f8g7', 'f7h8', 'd7e6', 'h8g6', 'g7c3',
            'b2c3', 'd8f8', 'g6e7', 'c7c6', 'e7g8', 'f8b4',
            'c3b4', 'a7a6', 'e2e3', 'e6d6', 'f1a6', 'h7h6',
            'a6b7', 'd6e6', 'b7c6', 'b8d7', 'c6d7', 'e6e5',
            'd7c8', 'a8a6', 'c8a6', 'e5d6', 'g8h6', 'd6e6',
        ]);
        self::assertTrue($game->checkFlag($this->at(60000)));
        self::assertSame(Result::Draw, $game->result());
        self::assertSame(FinishReason::Time, $game->reason());
    }

    public function testThreefoldAfterAnUncapturableDoublePushAndRestore(): void
    {
        $game = $this->local();
        $cycle = ['g8f6', 'g1f3', 'f6g8', 'f3g1'];
        $this->playAll($game, ['e2e4', ...$cycle]);
        $restored = Game::restore($game->snapshot(), $this->rules);
        $this->playAll($restored, $cycle);
        self::assertSame(Result::Draw, $restored->result());
        self::assertSame(FinishReason::Threefold, $restored->reason());
    }

    public function testCheckFlagWithoutRunningClockDoesNothing(): void
    {
        self::assertFalse($this->onlinePlaying(null)->checkFlag($this->at(1_000_000)));
        self::assertFalse($this->online(new TimeControl(60, 0))->checkFlag($this->at(1_000_000)));
        self::assertFalse($this->local(new TimeControl(60, 0))->checkFlag($this->at(1_000_000)));
    }

    public function testUndoInALocalGame(): void
    {
        $game = $this->local(new TimeControl(300, 2));
        $game->play(self::ALICE, 'e2e4', $this->rules, $this->t0);
        $game->play(self::ALICE, 'e7e5', $this->rules, $this->at(1500));
        $afterTwo = $game->position()->toFen();
        $game->play(self::ALICE, 'g1f3', $this->rules, $this->at(4000));

        $game->undo(self::ALICE, $this->rules, $this->at(9000));

        self::assertSame(2, $game->plyCount());
        self::assertSame($afterTwo, $game->position()->toFen());
        $clock = $this->clockOf($game);
        self::assertSame($game->moves()[1]->whiteMs, $clock->whiteMs);
        self::assertSame($game->moves()[1]->blackMs, $clock->blackMs);
        self::assertSame(2000, $clock->incrementMs);
        self::assertSame(Color::White, $clock->running);
        self::assertEquals($this->at(9000), $clock->since);
        self::assertEquals($this->at(9000), $game->updatedAt());
    }

    public function testRematchChallengeCanOnlyBeJoinedByItsInvitedOpponent(): void
    {
        $game = Game::online('g000000000002', self::ALICE, Color::Black, null, $this->t0, 'g000000000001', self::BOB);

        self::assertSame('g000000000001', $game->rematchOf());
        self::assertSame(self::BOB, $game->invitedId());
        try {
            $game->join(self::CAROL, $this->t0);
            self::fail('ForbiddenException attendue');
        } catch (ForbiddenException $e) {
            self::assertSame('Cette revanche est réservée à l’adversaire de la partie.', $e->getMessage());
        }

        $game->join(self::BOB, $this->t0);
        self::assertSame(GameStatus::Playing, $game->status());
        self::assertSame(self::BOB, $game->whiteId());
    }

    public function testUndoAgainstTheComputerWithBlackKeepsItsOpeningMove(): void
    {
        $game = Game::againstComputer('g000000000001', self::ALICE, AiLevel::Beginner, null, $this->t0, Color::Black);
        $game->playComputer($this->rules->moveFromUci($game->position(), 'e2e4'), $this->rules, $this->t0);
        $game->play(self::ALICE, 'e7e5', $this->rules, $this->t0);
        $game->playComputer($this->rules->moveFromUci($game->position(), 'g1f3'), $this->rules, $this->t0);

        $game->undo(self::ALICE, $this->rules, $this->t0);

        self::assertSame(['e2e4'], array_map(static fn($m): string => $m->uci, $game->moves()), 'le coup du joueur et la réponse sont retirés');
        self::assertFalse($game->computerToMove(), 'le trait revient au joueur');

        try {
            $game->undo(self::ALICE, $this->rules, $this->t0);
            self::fail('ConflictException attendue : seul l’ouverture de l’ordinateur reste');
        } catch (ConflictException $e) {
            self::assertSame('Aucun coup à annuler.', $e->getMessage());
        }
    }

    public function testUndoAfterMateReopensTheGame(): void
    {
        $game = $this->local(new TimeControl(300, 0));
        $this->playAll($game, self::SCHOLARS_MATE);

        $game->undo(self::ALICE, $this->rules, $this->t0);

        self::assertSame(GameStatus::Playing, $game->status());
        self::assertNull($game->result());
        self::assertNull($game->reason());
        self::assertSame([], $game->captured()['w']);
        self::assertSame(Color::White, $this->clockOf($game)->running);
    }

    public function testUndoKeepsTheRepetitionHistory(): void
    {
        $game = $this->local();
        $this->playAll($game, ['g1f3', 'g8f6', 'f3g1', 'f6g8', 'g1f3', 'g8f6', 'f3g1', 'b8c6']);

        $game->undo(self::ALICE, $this->rules, $this->t0);
        $game->play(self::ALICE, 'f6g8', $this->rules, $this->t0);

        self::assertSame(FinishReason::Threefold, $game->reason());
    }

    public function testUndoInAComputerGameGoesBackToTheOwnersTurn(): void
    {
        $game = $this->computer(new TimeControl(300, 0));
        $game->play(self::ALICE, 'e2e4', $this->rules, $this->t0);
        $this->computerPlays($game, 'e7e5');

        $game->undo(self::ALICE, $this->rules, $this->at(1000));

        self::assertSame(0, $game->plyCount());
        $clock = $this->clockOf($game);
        self::assertNull($clock->running);
        self::assertNull($clock->since);
        self::assertSame(300000, $clock->whiteMs);
        self::assertSame(300000, $clock->blackMs);
    }

    public function testUndoAfterTheOwnerMatesRemovesOnePly(): void
    {
        $game = $this->computer();
        foreach (self::SCHOLARS_MATE as $i => $uci) {
            if ($i % 2 === 0) {
                $game->play(self::ALICE, $uci, $this->rules, $this->t0);
            } else {
                $this->computerPlays($game, $uci);
            }
        }
        self::assertSame(GameStatus::Finished, $game->status());

        $game->undo(self::ALICE, $this->rules, $this->t0);

        self::assertSame(6, $game->plyCount());
        self::assertSame(Color::White, $game->position()->sideToMove());
        self::assertSame(GameStatus::Playing, $game->status());
        self::assertFalse($game->computerToMove());
    }

    public function testUndoRefusals(): void
    {
        $online = $this->onlinePlaying();
        $online->play(self::ALICE, 'e2e4', $this->rules, $this->t0);
        $played = $this->local();
        $played->play(self::ALICE, 'e2e4', $this->rules, $this->t0);

        $refusals = [
            'en ligne' => [fn() => $online->undo(self::ALICE, $this->rules, $this->t0), ConflictException::class, 'Annulation réservée aux parties locales.'],
            'aucun coup' => [fn() => $this->local()->undo(self::ALICE, $this->rules, $this->t0), ConflictException::class, 'Aucun coup à annuler.'],
            'étranger' => [fn() => $played->undo(self::BOB, $this->rules, $this->t0), ForbiddenException::class, 'Tu ne joues pas cette partie.'],
        ];
        foreach ($refusals as $case => [$call, $class, $message]) {
            try {
                $call();
                self::fail("$case : exception attendue.");
            } catch (ConflictException|ForbiddenException $e) {
                self::assertInstanceOf($class, $e, $case);
                self::assertSame($message, $e->getMessage(), $case);
            }
        }
        self::assertSame(1, $played->plyCount());
    }

    public function testPromotionIsWrittenWithTheNewPiece(): void
    {
        $game = $this->local();
        $this->playAll($game, ['a2a4', 'b7b5', 'a4b5', 'a7a6', 'b5a6', 'b8c6', 'a6a7', 'a8b8', 'a7a8q']);

        self::assertSame('a8=Q', $game->moves()[8]->san);
        self::assertSame('Q', $game->position()->pieceAt(Square::fromAlgebraic('a8'))?->toFenChar());
        self::assertSame(['p', 'p'], $game->captured()['w']);
    }

    public function testCapturePromotionCountsOnlyTheCapturedPiece(): void
    {
        $game = $this->local();
        $this->playAll($game, ['a2a4', 'b7b5', 'a4b5', 'a7a6', 'b5a6', 'b8c6', 'a6a7', 'a8b8', 'a7b8q']);

        self::assertSame('axb8=Q', $game->moves()[8]->san);
        self::assertSame(['p', 'p', 'r'], $game->captured()['w']);
        self::assertSame([], $game->captured()['b']);
    }
}
