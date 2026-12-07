<?php

declare(strict_types=1);

namespace LeCercle\Tests\Unit\Academy;

use LeCercle\Academy\Find;
use LeCercle\Academy\Lesson;
use LeCercle\Academy\LessonCheck;
use LeCercle\Academy\LessonKind;
use LeCercle\Academy\Step;
use PHPUnit\Framework\TestCase;

final class LessonCheckTest extends TestCase
{
    /** Deux mats en un coup : Tb8# et Dd8#. */
    private const DEUX_MATS = '6k1/5ppp/8/8/8/8/5PPP/1R1Q2K1 w - - 0 1';

    private static function lesson(Step ...$steps): Lesson
    {
        return new Lesson('essai', LessonKind::Cours, 'Essai', 'Résumé', self::DEUX_MATS, 'white', array_values($steps));
    }

    public function testEnglishNotationInHintIsAnError(): void
    {
        $lesson = self::lesson(new Step('À toi.', [], new Find(['b1b8'], 'Pense à Qd8.', [])));

        $errors = LessonCheck::standard()->errors($lesson);

        self::assertCount(1, $errors);
        self::assertStringContainsString('Étape 1', $errors[0]);
        self::assertStringContainsString('« Qd8 »', $errors[0]);
    }

    public function testFrenchNotationIsFine(): void
    {
        $lesson = self::lesson(new Step('Après Tb8+, le roi est pris.', [], new Find(['b1b8', 'd1d8'], 'La dernière rangée.', [])));

        self::assertSame([], LessonCheck::standard()->errors($lesson));
        self::assertSame([], LessonCheck::standard()->warnings($lesson));
    }

    public function testMissingMateIsAWarningNamingIt(): void
    {
        $lesson = self::lesson(new Step('À toi.', [], new Find(['b1b8'], 'La dernière rangée.', [])));

        $warnings = LessonCheck::standard()->warnings($lesson);

        self::assertCount(1, $warnings);
        self::assertStringContainsString('Étape 1', $warnings[0]);
        self::assertStringContainsString('Qd8#', $warnings[0]);
    }
}
