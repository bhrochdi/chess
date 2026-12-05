<?php

declare(strict_types=1);

namespace LeCercle\Tests\Unit\Infra\Academy;

use LeCercle\Academy\LessonFrames;
use LeCercle\Infra\Academy\JsonLessonLibrary;
use PHPUnit\Framework\TestCase;

final class JsonLessonLibraryTest extends TestCase
{
    private static function library(string $fixture): JsonLessonLibrary
    {
        return new JsonLessonLibrary(__DIR__ . '/fixtures/' . $fixture, LessonFrames::standard());
    }

    public function testAllFollowsCatalogueOrder(): void
    {
        $ids = array_map(static fn($l): string => $l->id, self::library('ok')->all());

        self::assertSame(['b', 'a'], $ids);
    }

    public function testFindReturnsTheLessonOrNull(): void
    {
        $library = self::library('ok');

        self::assertSame('T a', $library->find('a')?->title);
        self::assertNull($library->find('inconnue'));
        self::assertNull($library->find('../ok/a'));
    }

    public function testCatalogueEntryWithoutFile(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('absente');
        self::library('missing')->all();
    }

    public function testFileIdMustMatchFileName(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('« autre »');
        self::library('mismatch')->all();
    }

    public function testDuplicateCatalogueEntry(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('deux fois');
        self::library('duplicate')->all();
    }

    public function testInvalidJson(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('a.json');
        self::library('badjson')->all();
    }

    public function testInvalidLessonIsReportedWithItsFile(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('a.json : Leçon « a » : étape 1, coup illégal « e2e5 ».');
        self::library('illegal')->find('a');
    }

    /** Le catalogue ne rejoue aucun coup : seule la leçon ouverte l'est (ContentTest les rejoue toutes). */
    public function testAllChecksShapeWithoutReplayingMoves(): void
    {
        self::assertSame('a', self::library('illegal')->all()[0]->id);
    }

    public function testMissingDirectory(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('catalogue.json');
        self::library('nulle-part')->all();
    }
}
