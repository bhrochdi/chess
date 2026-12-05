<?php

declare(strict_types=1);

namespace LeCercle\Tests\Unit\Academy;

use LeCercle\Academy\Lesson;
use LeCercle\Academy\LessonFrames;
use LeCercle\Academy\LessonKind;
use LeCercle\Chess\AttackDetector;
use LeCercle\Chess\MoveGenerator;
use LeCercle\Chess\Position;
use LeCercle\Infra\Academy\JsonLessonLibrary;
use PHPUnit\Framework\TestCase;

/** Garde des leçons écrites à la main : chaque fichier de content/academy se charge et chaque coup est légal. */
final class ContentTest extends TestCase
{
    /** @return list<Lesson> */
    private static function lessons(): array
    {
        return (new JsonLessonLibrary(\dirname(__DIR__, 3) . '/content/academy', LessonFrames::standard()))->all();
    }

    public function testRealLessonsLoad(): void
    {
        $count = [];
        foreach (self::lessons() as $lesson) {
            $count[$lesson->kind->value] = ($count[$lesson->kind->value] ?? 0) + 1;
            $questions = array_filter($lesson->steps, static fn($s): bool => $s->find !== null);
            self::assertNotEmpty($questions, "{$lesson->id} : au moins une question attendue.");
        }
        foreach (LessonKind::cases() as $kind) {
            self::assertGreaterThanOrEqual(10, $count[$kind->value] ?? 0, "Genre {$kind->value} : au moins dix leçons.");
        }
    }

    /** Les textes notent les coups à la française (R, D, T, F, C), comme le reste du site. */
    public function testTextsUseFrenchNotation(): void
    {
        foreach (self::lessons() as $lesson) {
            $texts = [$lesson->title, $lesson->summary];
            foreach ($lesson->steps as $step) {
                $texts[] = $step->text;
                if ($step->find !== null) {
                    $texts[] = $step->find->hint;
                }
            }
            foreach ($texts as $text) {
                self::assertDoesNotMatchRegularExpression(
                    '/(?<!\p{L})[KQBN]x?[a-h]?[1-8]?x?[a-h][1-8]|=[QBN]/u',
                    $text,
                    "{$lesson->id} : coup en notation anglaise.",
                );
            }
        }
    }

    /** Une question dont la réponse mate accepte tous les mats en un coup : un autre mat ne doit pas être refusé. */
    public function testMateQuestionsAcceptEveryMate(): void
    {
        $moves = new MoveGenerator(new AttackDetector());
        $frames = LessonFrames::standard();
        foreach (self::lessons() as $lesson) {
            foreach ($frames->of($lesson) as $i => $frame) {
                $find = $lesson->steps[$i]->find;
                if ($find === null) {
                    continue;
                }
                $position = Position::fromFen($frame->shownFen);
                $mates = [];
                foreach ($moves->legalMoves($position) as $move) {
                    $after = $position->apply($move);
                    if ($moves->legalMoves($after) === [] && $moves->isInCheck($after)) {
                        $mates[] = $move->toUci();
                    }
                }
                if (!\in_array($find->accept[0], $mates, true)) {
                    continue;
                }
                sort($mates);
                $accept = $find->accept;
                sort($accept);
                self::assertSame($mates, $accept, "{$lesson->id}, étape " . ($i + 1) . ' : tous les mats doivent être acceptés.');
            }
        }
    }
}
