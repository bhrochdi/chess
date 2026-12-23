<?php

declare(strict_types=1);

namespace LeCercle\Tests\Unit\Academy;

use LeCercle\Academy\Lesson;
use LeCercle\Academy\LessonFrames;
use LeCercle\Chess\Position;
use LeCercle\Shared\ValidationException;
use PHPUnit\Framework\TestCase;

final class LessonFramesTest extends TestCase
{
    private const START = 'rnbqkbnr/pppppppp/8/8/8/8/PPPPPPPP/RNBQKBNR w KQkq - 0 1';
    private const PROMOTION = '8/4P3/8/8/8/8/8/k6K w - - 0 1';

    /**
     * @param list<array<string, mixed>> $steps
     */
    private static function lesson(array $steps, string $fen = self::START): Lesson
    {
        return Lesson::fromArray(['id' => 't', 'kind' => 'cours', 'title' => 'T', 'summary' => 'S', 'fen' => $fen, 'steps' => $steps]);
    }

    public function testFramesFollowPlayAndAnswer(): void
    {
        $frames = LessonFrames::standard()->of(self::lesson([
            ['text' => 'a', 'play' => ['e2e4', 'e7e5']],
            ['text' => 'b', 'find' => ['accept' => ['g1f3'], 'hint' => 'h', 'then' => ['b8c6']]],
        ]));

        self::assertCount(2, $frames);
        self::assertSame('e7e5', $frames[0]->lastUci);
        self::assertSame(['e4', 'e5'], $frames[0]->playedSan);
        self::assertNull($frames[0]->answerSan);
        self::assertSame($frames[0]->shownFen, $frames[0]->solvedFen);
        self::assertSame($frames[0]->shownFen, $frames[1]->shownFen);
        self::assertSame('e7e5', $frames[1]->lastUci);
        self::assertSame([], $frames[1]->playedSan);
        self::assertSame('Nf3', $frames[1]->answerSan);
        self::assertSame(['Nc6'], $frames[1]->thenSan);
        self::assertSame('b8c6', $frames[1]->solvedLastUci);
        self::assertSame('r1bqkbnr/pppp1ppp/2n5/4p3/4P3/5N2/PPPP1PPP/RNBQKB1R w KQkq - 2 3', $frames[1]->solvedFen);
    }

    public function testRejectsIllegalPlayedMove(): void
    {
        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('Leçon « t » : étape 1, coup illégal « e2e5 ».');
        LessonFrames::standard()->of(self::lesson([['text' => 'a', 'play' => ['e2e5']]]));
    }

    public function testRejectsIllegalAccept(): void
    {
        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('Leçon « t » : étape 2, coup illégal « g1g3 ».');
        LessonFrames::standard()->of(self::lesson([
            ['text' => 'a', 'play' => ['e2e4']],
            ['text' => 'b', 'find' => ['accept' => ['e7e5', 'g1g3'], 'hint' => 'h']],
        ]));
    }

    public function testRejectsIllegalThen(): void
    {
        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('Leçon « t » : étape 1, coup illégal « e2e4 ».');
        LessonFrames::standard()->of(self::lesson([
            ['text' => 'a', 'find' => ['accept' => ['e2e4'], 'hint' => 'h', 'then' => ['e2e4']]],
        ]));
    }

    public function testPromotionNeedsItsLetter(): void
    {
        $frames = LessonFrames::standard();
        try {
            $frames->of(self::lesson([['text' => 'a', 'find' => ['accept' => ['e7e8'], 'hint' => 'h']]], self::PROMOTION));
            self::fail('Promotion sans pièce acceptée.');
        } catch (ValidationException $e) {
            self::assertSame('Leçon « t » : étape 1, coup illégal « e7e8 ».', $e->getMessage());
        }

        $ok = $frames->of(self::lesson([['text' => 'a', 'find' => ['accept' => ['e7e8q'], 'hint' => 'h']]], self::PROMOTION));
        self::assertSame('e8=Q', $ok[0]->answerSan);
        self::assertFalse($frames->isLegal(Position::fromFen(self::PROMOTION), 'e7e8'));
        self::assertTrue($frames->isLegal(Position::fromFen(self::PROMOTION), 'e7e8q'));
    }

    public function testEveryAcceptIsLegalButFramesFollowTheFirst(): void
    {
        $frames = LessonFrames::standard()->of(self::lesson([
            ['text' => 'a', 'find' => ['accept' => ['e2e4', 'd2d4'], 'hint' => 'h']],
            ['text' => 'b', 'play' => ['e7e5']],
        ]));

        self::assertSame('e2e4', $frames[0]->solvedLastUci);
        self::assertSame(['e5'], $frames[1]->playedSan);
    }

    public function testShownFenFollowsPlayAndAnswerLikeFrames(): void
    {
        $lesson = self::lesson([
            ['text' => 'a', 'play' => ['e2e4', 'e7e5']],
            ['text' => 'b', 'find' => ['accept' => ['g1f3', 'f1c4'], 'hint' => 'h', 'then' => ['b8c6']]],
            ['text' => 'c', 'play' => ['f1b5']],
        ]);
        $frames = LessonFrames::standard();

        foreach ($frames->of($lesson) as $i => $frame) {
            self::assertSame($frame->shownFen, $frames->shownFen($lesson, $i));
        }
    }

    public function testShownFenRejectsIllegalMove(): void
    {
        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('Leçon « t » : étape 2, coup illégal « e7e4 ».');
        LessonFrames::standard()->shownFen(self::lesson([
            ['text' => 'a', 'play' => ['e2e4']],
            ['text' => 'b', 'play' => ['e7e4']],
        ]), 1);
    }

    public function testLegalUcisAndCheck(): void
    {
        $frames = LessonFrames::standard();

        self::assertCount(20, $frames->legalUcis(Position::initial()));
        self::assertFalse($frames->inCheck(Position::initial()));
        self::assertTrue($frames->inCheck(Position::fromFen('4k3/8/8/8/8/8/8/4RK2 b - - 0 1')));
    }

    public function testLegalSanGivesEachLegalMoveWithItsSan(): void
    {
        $legal = LessonFrames::standard()->legalSan(Position::fromFen(self::START));

        self::assertCount(20, $legal);
        self::assertSame('Nf3', $legal['g1f3']);
        self::assertSame('e4', $legal['e2e4']);
    }

    public function testLegalSanNamesPromotionAndIsEmptyAtMate(): void
    {
        $frames = LessonFrames::standard();

        $promotion = $frames->legalSan(Position::fromFen(self::PROMOTION));
        self::assertSame('e8=Q', $promotion['e7e8q']);
        self::assertSame('e8=N', $promotion['e7e8n']);
        $mate = 'rnb1kbnr/pppp1ppp/8/4p3/6Pq/5P2/PPPPP2P/RNBQKBNR w KQkq - 1 3';
        self::assertSame([], $frames->legalSan(Position::fromFen($mate)));
    }

    public function testAfterPlaysOnlyLegalMoves(): void
    {
        $frames = LessonFrames::standard();
        $start = Position::fromFen(self::START);

        self::assertSame('rnbqkbnr/pppppppp/8/8/4P3/8/PPPP1PPP/RNBQKBNR b KQkq e3 0 1', $frames->after($start, 'e2e4')?->toFen());
        self::assertNull($frames->after($start, 'e2e5'));
    }
}
