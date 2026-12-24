<?php

declare(strict_types=1);

namespace LeCercle\Tests\Unit\Infra\Academy;

use LeCercle\Academy\Lesson;
use LeCercle\Academy\Step;
use LeCercle\Infra\Academy\TranslatedLessons;
use LeCercle\Tests\Support\ArrayLessonLibrary;
use LeCercle\Tests\Support\SeedLessons;
use LeCercle\Tests\Unit\Academy\AcademyFixture;
use PHPUnit\Framework\TestCase;

/** Les leçons en anglais : chaque texte livré est traduit, avec les mêmes cases, les mêmes coups et les mêmes pièces. */
final class TranslatedLessonsTest extends TestCase
{
    private const PIECES = ['roi' => 'king', 'dame' => 'queen', 'tour' => 'rook', 'fou' => 'bishop', 'cavalier' => 'knight', 'pion' => 'pawn'];
    private const LETTERS = ['R' => 'K', 'D' => 'Q', 'T' => 'R', 'F' => 'B', 'C' => 'N'];

    /** @return iterable<string, array{string, string}> chaque texte français et sa traduction, par leçon */
    private static function pairs(): iterable
    {
        foreach (TranslatedLessons::words('en') ?? [] as $id => ['texts' => $texts]) {
            foreach ($texts as $french => $english) {
                yield "$id : $french" => [$french, $english];
            }
        }
    }

    public function testEveryTextIsTranslatedAndNoTranslationIsLeftOver(): void
    {
        $words = TranslatedLessons::words('en') ?? [];
        $lessons = SeedLessons::library()->all();
        self::assertSame(array_map(static fn(Lesson $l): string => $l->id, $lessons), array_keys($words));
        foreach ($lessons as $lesson) {
            self::assertSame(array_values(array_unique(SeedLessons::texts($lesson))), array_keys($words[$lesson->id]['texts']), $lesson->id);
        }
    }

    public function testEveryLessonHasItsOwnAddress(): void
    {
        $slugs = array_column(TranslatedLessons::words('en') ?? [], 'slug');
        self::assertSame($slugs, array_values(array_unique($slugs)));
        foreach ($slugs as $slug) {
            self::assertMatchesRegularExpression('/\A[a-z0-9]+(-[a-z0-9]+)*\z/', $slug);
            self::assertLessThanOrEqual(64, \strlen($slug));
        }
    }

    /** Un coup ou une case changé en traduisant rendrait la leçon fausse. */
    public function testMovesSquaresAndNumbersAreTheSame(): void
    {
        foreach (self::pairs() as $name => [$french, $english]) {
            $moves = array_map(static fn(string $m): string => strtr($m, self::LETTERS), self::found('/(?<!\p{L})[RDTFC]?[a-h]?x?[a-h][1-8][+#]?|O-O(?:-O)?#?/u', $french));
            sort($moves);
            $expected = self::found('/(?<!\p{L})[KQRBN]?[a-h]?x?[a-h][1-8][+#]?|O-O(?:-O)?#?/u', $english);
            sort($expected);
            self::assertSame($moves, $expected, $name);

            // Les siècles sont en chiffres romains en français.
            $numbers = '/(?<![\p{L}\d])\d+(?!\d|th\b)/u';
            $frenchNumbers = self::found($numbers, $french);
            $englishNumbers = self::found($numbers, $english);
            sort($frenchNumbers);
            sort($englishNumbers);
            self::assertSame($frenchNumbers, $englishNumbers, $name);
        }
    }

    /** « le fou f1 » est « the bishop on f1 », jamais une autre pièce. */
    public function testPiecesStandOnTheSameSquares(): void
    {
        $checked = 0;
        foreach (self::pairs() as $name => [$french, $english]) {
            preg_match_all('/\b(roi|dame|tour|fou|cavalier|pion)(?: blanche?| noire?)? (?:en )?([a-h][1-8])\b/u', $french, $found, PREG_SET_ORDER);
            foreach ($found as [, $piece, $square]) {
                $piece = self::PIECES[$piece];
                self::assertMatchesRegularExpression("/\\b$piece (?:on|to) $square\\b|\\b$square $piece\\b/u", $english, "$name ($piece $square)");
                $checked++;
            }
        }
        self::assertGreaterThan(150, $checked);
    }

    public function testEnglishTextsAreEnglish(): void
    {
        foreach (self::pairs() as $name => [, $english]) {
            self::assertDoesNotMatchRegularExpression('/["&<>\'«»]| [:;?!]/u', $english, $name);
            $text = str_replace(['Réti', 'Łódź', 'Kermeur de Légal', 'Légal', 'Café de la Régence', 'José Raúl', 'Grünfeld'], '', $english);
            self::assertDoesNotMatchRegularExpression('/[^\x20-\x7E’“”]/u', $text, $name);
            self::assertDoesNotMatchRegularExpression('/\b(le|la|les|une|des|du|sur|avec|Blancs|Noirs|roi|dame|tour|fou|cavalier|pion)\b/iu', $text, $name);
            self::assertDoesNotMatchRegularExpression('/(?<!\p{L})[DTFC]x?[a-h][1-8]/u', $text, $name);
        }
    }

    public function testOnlyTheTextsChange(): void
    {
        $english = SeedLessons::library()->in('en')->all();
        foreach (SeedLessons::library()->all() as $i => $lesson) {
            $other = $english[$i];
            self::assertNull($lesson->slug);
            self::assertNotNull($other->slug);
            self::assertNotSame($lesson->title, $other->title);
            self::assertSame([$lesson->id, $lesson->kind, $lesson->fen, $lesson->orientation], [$other->id, $other->kind, $other->fen, $other->orientation]);
            $moves = static fn(Step $s): array => [$s->play, $s->find?->accept, $s->find?->then];
            self::assertSame(array_map($moves, $lesson->steps), array_map($moves, $other->steps), $lesson->id);
        }
    }

    public function testATextWithoutTranslationStaysInFrench(): void
    {
        $french = new ArrayLessonLibrary(AcademyFixture::deux(), AcademyFixture::texte());
        $lessons = new TranslatedLessons($french, ['deux' => ['slug' => 'two', 'texts' => ['Deux étapes' => 'Two steps', 'Un cavalier vers le centre' => 'A knight towards the centre']]]);

        $two = $lessons->find('deux');
        self::assertSame(['two', 'Two steps', 'S'], [$two?->slug, $two?->title, $two?->summary]);
        self::assertSame(['Ouverture', 'Développe'], array_map(static fn(Step $s): string => $s->text, $two->steps ?? []));
        self::assertSame('A knight towards the centre', $two?->steps[1]->find?->hint);
        self::assertSame($french->find('texte'), $lessons->find('texte'), 'leçon sans traduction');
        self::assertNull($lessons->find('absente'));
    }

    public function testDraftsStayHidden(): void
    {
        $french = new ArrayLessonLibrary();
        $french->addDraft(AcademyFixture::deux());
        $lessons = new TranslatedLessons($french, ['deux' => ['slug' => 'two', 'texts' => []]]);

        self::assertNull($lessons->find('deux'));
        self::assertSame('two', $lessons->find('deux', true)?->slug);
        self::assertSame([], $lessons->all());
    }

    public function testAnUnknownLanguageMeansFrench(): void
    {
        $lessons = SeedLessons::library();
        foreach (['', 'fr', 'de', '../words/en', 'EN'] as $code) {
            self::assertSame($lessons, $lessons->in($code), $code);
            self::assertNull(TranslatedLessons::words($code));
        }
        self::assertSame('The back-rank mate', $lessons->in('en')->find('mat-du-couloir')?->title);
        self::assertSame($lessons, $lessons->in('en')->in('fr'));
    }

    /** @return list<string> */
    private static function found(string $pattern, string $text): array
    {
        preg_match_all($pattern, $text, $found);

        return $found[0];
    }
}
