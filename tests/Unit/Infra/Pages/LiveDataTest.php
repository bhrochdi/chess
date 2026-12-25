<?php

declare(strict_types=1);

namespace LeCercle\Tests\Unit\Infra\Pages;

use LeCercle\Infra\Pages\BlogLibrary;
use LeCercle\Infra\Pages\Language;
use LeCercle\Infra\Pages\LiveData;
use LeCercle\Tests\Unit\Academy\AcademyFixture;
use LeCercle\Tests\Unit\Game\GameServiceFixture;
use LeCercle\Tests\Unit\Tournament\TournamentServiceFixture;
use PHPUnit\Framework\TestCase;

/** Leçons des pages publiques : leur nom dans chaque langue, et celles qui ne sont pas traduites. */
final class LiveDataTest extends TestCase
{
    use GameServiceFixture;

    private function data(Language $lang): LiveData
    {
        $this->setUpFixture();
        $academy = new AcademyFixture();
        $academy->library->addTranslation('en', $academy->english());

        return new LiveData((new TournamentServiceFixture())->service, $this->service(), $academy->library, '', new BlogLibrary('', $lang), null, $lang);
    }

    public function testFrenchLessonsAreNamedByTheirId(): void
    {
        $data = $this->data(Language::French);

        self::assertSame(['deux', 'promo', 'texte'], array_column($data->lessons(), 'slug'));
        self::assertSame(['fr' => 'deux', 'en' => 'two'], $data->lesson('deux')['alternates'] ?? null);
        self::assertSame(['fr' => 'texte'], $data->lesson('texte')['alternates'] ?? null, 'leçon pas encore traduite');
        self::assertNull($data->lesson('two'));
    }

    public function testAnUntranslatedLessonHasNoEnglishPage(): void
    {
        $data = $this->data(Language::English);

        self::assertSame([['id' => 'deux', 'slug' => 'two', 'kind' => 'cours', 'title' => 'Two steps', 'summary' => 'S', 'modified' => '2026-12-07']], $data->lessons());
        $lesson = $data->lesson('two');
        self::assertNotNull($lesson);
        self::assertSame(['deux', 'Two steps', 'Opening', 2, 1, 1, 1], array_map(
            static fn(string $key): mixed => $lesson[$key],
            ['id', 'title', 'text', 'steps', 'questions', 'place', 'total'],
        ));
        self::assertSame(['fr' => 'deux', 'en' => 'two'], $lesson['alternates'] ?? null);
        self::assertNull($data->lesson('deux'));
        self::assertNull($data->lesson('texte'));
    }
}
