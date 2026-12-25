<?php

declare(strict_types=1);

namespace LeCercle\Tests\Unit\Infra\Pages;

use LeCercle\Chess\AttackDetector;
use LeCercle\Chess\MoveGenerator;
use LeCercle\Chess\SanFormatter;
use LeCercle\Infra\Pages\BlogLibrary;
use LeCercle\Infra\Pages\Language;
use LeCercle\Infra\Pages\LiveData;
use LeCercle\Puzzle\MateSolver;
use LeCercle\Puzzle\Puzzle;
use LeCercle\Puzzle\PuzzleService;
use LeCercle\Shared\Access;
use LeCercle\Tests\Support\ArrayPuzzleCatalogue;
use LeCercle\Tests\Support\FakeSession;
use LeCercle\Tests\Support\FixedClock;
use LeCercle\Tests\Support\InMemoryMembers;
use LeCercle\Tests\Support\InMemorySolutionMemo;
use LeCercle\Tests\Support\InMemorySolveRepository;
use LeCercle\Tests\Unit\Academy\AcademyFixture;
use LeCercle\Tests\Unit\Game\GameServiceFixture;
use LeCercle\Tests\Unit\Puzzle\MateSolverTest;
use LeCercle\Tests\Unit\Tournament\TournamentServiceFixture;
use PHPUnit\Framework\TestCase;

/** Leçons des pages publiques : leur nom dans chaque langue, et celles qui ne sont pas traduites. */
final class LiveDataTest extends TestCase
{
    use GameServiceFixture;

    private InMemorySolutionMemo $memo;

    private function data(Language $lang): LiveData
    {
        $this->setUpFixture();
        $academy = new AcademyFixture();
        $academy->library->addTranslation('en', $academy->english());

        $moves = new MoveGenerator(new AttackDetector());
        $puzzles = new PuzzleService(
            new ArrayPuzzleCatalogue(new Puzzle('a', MateSolverTest::LADDER, 2), new Puzzle('b', '6k1/5ppp/8/8/8/8/8/R3K3 w - - 0 1', 1)),
            new InMemorySolveRepository(),
            new MateSolver($moves),
            $moves,
            new SanFormatter($moves),
            new Access(new FakeSession(), new InMemoryMembers()),
            new FixedClock(new \DateTimeImmutable('2026-12-25 12:00:00', new \DateTimeZone('UTC'))),
        );
        $this->memo = new InMemorySolutionMemo();

        return new LiveData((new TournamentServiceFixture())->service, $this->service(), $academy->library, $puzzles, $this->memo, '', new BlogLibrary('', $lang), null, $lang);
    }

    public function testFrenchLessonsAreNamedByTheirId(): void
    {
        $data = $this->data(Language::French);

        self::assertSame(['deux', 'promo', 'texte'], array_column($data->lessons(), 'slug'));
        self::assertSame(['fr' => 'deux', 'en' => 'two'], $data->lesson('deux')['alternates'] ?? null);
        self::assertSame(['fr' => 'texte'], $data->lesson('texte')['alternates'] ?? null, 'leçon pas encore traduite');
        self::assertNull($data->lesson('two'));
    }

    public function testThePuzzleOfTheDayAndTheSolvedOneBefore(): void
    {
        $data = $this->data(Language::French);
        ['today' => $today, 'yesterday' => $yesterday] = $data->puzzle();

        self::assertSame('2026-12-25', $data->puzzleDay());
        self::assertSame(['day' => '2026-12-25', 'fen' => MateSolverTest::LADDER, 'side' => 'w', 'mateIn' => 2], $today);
        self::assertSame(['2026-12-24', ['Ra8#']], [$yesterday['day'] ?? null, $yesterday['line'] ?? null]);
        self::assertSame(['6k1/5ppp/8/8/8/8/8/R3K3 w - - 0 1'], array_keys($this->memo->kept), 'solution gardée pour les visites suivantes');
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
