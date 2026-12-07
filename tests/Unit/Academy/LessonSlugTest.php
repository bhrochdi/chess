<?php

declare(strict_types=1);

namespace LeCercle\Tests\Unit\Academy;

use LeCercle\Academy\LessonSlug;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Identifiant d'une nouvelle leçon, tiré de son titre comme les 31 premières. */
final class LessonSlugTest extends TestCase
{
    /** @return iterable<array{string, string}> */
    public static function titles(): iterable
    {
        yield ['Le piège de Légal', 'le-piege-de-legal'];
        yield ["L'Immortelle", 'l-immortelle'];
        yield ['Partie de l’Opéra', 'partie-de-l-opera'];
        yield ['  Œuvre : Ça « marche » ! ', 'oeuvre-ca-marche'];
        yield ['!!!', ''];
    }

    #[DataProvider('titles')]
    public function testFrom(string $title, string $slug): void
    {
        self::assertSame($slug, LessonSlug::from($title));
    }

    public function testCutToSixtyFourWithoutTrailingDash(): void
    {
        $slug = LessonSlug::from(str_repeat('abc ', 30));

        self::assertLessThanOrEqual(64, \strlen($slug));
        self::assertStringEndsNotWith('-', $slug);
    }
}
