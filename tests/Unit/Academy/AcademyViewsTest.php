<?php

declare(strict_types=1);

namespace LeCercle\Tests\Unit\Academy;

use LeCercle\Academy\AcademyViews;
use LeCercle\Academy\LessonFrames;
use LeCercle\Academy\Progress;
use PHPUnit\Framework\TestCase;

final class AcademyViewsTest extends TestCase
{
    private static function progress(int $stepReached): Progress
    {
        $at = new \DateTimeImmutable('2026-12-03 10:00:00', new \DateTimeZone('UTC'));

        return new Progress(AcademyFixture::ALICE, 'deux', $stepReached, 0, 0, $at, $at, null);
    }

    /** @return array<string, mixed> */
    private static function view(int $index, int $stepReached): array
    {
        $frames = LessonFrames::standard();
        $lesson = AcademyFixture::deux();

        return (new AcademyViews($frames))->step($lesson, $frames->of($lesson)[$index], $index, self::progress($stepReached));
    }

    public function testUnsolvedQuestionDoesNotLeakAnswer(): void
    {
        $view = self::view(1, 1);
        self::assertNotEmpty($view['legalMoves']);
        self::assertContains('g1f3', $view['legalMoves']);
        self::assertSame('question', $view['kind']);

        // Hors de la liste des coups légaux (qui contient forcément la réponse), rien ne la trahit.
        unset($view['legalMoves']);
        $json = json_encode($view, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        foreach (['g1f3', 'Nf3', 'f3', 'b8c6', 'Nc6', 'Un cavalier vers le centre'] as $secret) {
            self::assertStringNotContainsString($secret, $json);
        }
    }

    public function testExplanationIsReadOnly(): void
    {
        $view = self::view(0, 0);

        self::assertSame('explication', $view['kind']);
        self::assertSame([], $view['legalMoves']);
        self::assertSame(['e4', 'e5'], $view['moves']);
        self::assertSame(['from' => 'e7', 'to' => 'e5'], $view['lastMove']);
        self::assertTrue($view['canAdvance']);
    }

    public function testSolvedQuestionShowsAnswer(): void
    {
        $view = self::view(1, 2);

        self::assertTrue($view['solved']);
        self::assertSame([], $view['legalMoves']);
        self::assertSame(['Nf3', 'Nc6'], $view['moves']);
        self::assertSame(['from' => 'b8', 'to' => 'c6'], $view['lastMove']);
        self::assertSame('r1bqkbnr/pppp1ppp/2n5/4p3/4P3/5N2/PPPP1PPP/RNBQKB1R w KQkq - 2 3', $view['fen']);
        self::assertFalse($view['canAdvance']);
    }

    public function testViewCarriesLessonData(): void
    {
        $view = self::view(0, 0);

        self::assertSame('deux', $view['lessonId']);
        self::assertSame('Deux étapes', $view['title']);
        self::assertSame(2, $view['count']);
        self::assertSame('white', $view['orientation']);
        self::assertSame('Ouverture', $view['text']);
        self::assertFalse($view['inCheck']);
        self::assertFalse($view['finished']);
        self::assertFalse($view['solutionAvailable']);
    }
}
