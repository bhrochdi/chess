<?php

declare(strict_types=1);

namespace LeCercle\Tests\Integration\Infra\Academy;

use LeCercle\Academy\Find;
use LeCercle\Academy\Lesson;
use LeCercle\Academy\LessonKind;
use LeCercle\Academy\LessonRecord;
use LeCercle\Academy\LessonStatus;
use LeCercle\Academy\Step;
use LeCercle\Infra\Academy\PdoLessons;
use LeCercle\Tests\Integration\DatabaseTestCase;

final class PdoLessonsTest extends DatabaseTestCase
{
    private const FEN = 'rnbqkbnr/pppppppp/8/8/8/8/PPPPPPPP/RNBQKBNR w KQkq - 0 1';

    private function repo(): PdoLessons
    {
        return new PdoLessons(self::pdo());
    }

    private static function at(string $time): \DateTimeImmutable
    {
        return new \DateTimeImmutable("2026-12-07 $time", new \DateTimeZone('UTC'));
    }

    /** @param list<Step>|null $steps */
    private static function record(
        string $id,
        LessonKind $kind = LessonKind::Cours,
        LessonStatus $status = LessonStatus::Published,
        int $position = 0,
        ?array $steps = null,
        string $title = 'Titre',
    ): LessonRecord {
        $steps ??= [
            new Step('Les Blancs ouvrent.', ['e2e4'], null),
            new Step('À toi.', [], new Find(['e7e5', 'c7c5'], 'Au centre.', ['g1f3'])),
        ];

        return new LessonRecord(
            new Lesson($id, $kind, $title, 'Résumé', self::FEN, 'black', $steps),
            $status,
            $position,
            'admin',
            self::at('10:00:00.123'),
            self::at('10:05:00.456'),
        );
    }

    /**
     * @param list<Lesson> $lessons
     *
     * @return list<string>
     */
    private static function ids(array $lessons): array
    {
        return array_map(static fn(Lesson $l): string => $l->id, $lessons);
    }

    public function testSaveGetRoundTrip(): void
    {
        $record = self::record('essai');
        $this->repo()->save($record);

        self::assertEquals($record, $this->repo()->get('essai'));
        self::assertNull($this->repo()->get('absente'));
    }

    public function testLongMovesAndUnicodeRoundTrip(): void
    {
        $moves = [];
        for ($i = 0; $i < 40; ++$i) {
            array_push($moves, 'g1f3', 'g8f6', 'f3g1', 'f6g8');
        }
        $text = "L'Immortelle « ♔ » \"dit-il\" 😀";
        $record = self::record('longue', steps: [new Step($text, $moves, null)], title: $text);
        $this->repo()->save($record);

        self::assertEquals($record, $this->repo()->get('longue'));
    }

    public function testAllReturnsPublishedInKindThenPositionOrder(): void
    {
        $repo = $this->repo();
        $repo->save(self::record('piege-a', LessonKind::Piege, position: 0));
        $repo->save(self::record('cours-b', LessonKind::Cours, position: 5));
        $repo->save(self::record('cours-a', LessonKind::Cours, position: 1));
        $repo->save(self::record('partie-a', LessonKind::Partie, position: 0));
        $repo->save(self::record('brouillon', LessonKind::Cours, LessonStatus::Draft, position: 0));

        self::assertSame(['cours-a', 'cours-b', 'partie-a', 'piege-a'], self::ids($repo->all()));
        self::assertSame(
            ['brouillon', 'cours-a', 'cours-b', 'partie-a', 'piege-a'],
            array_map(static fn(LessonRecord $r): string => $r->lesson->id, $repo->list()),
        );
    }

    public function testModifiedGivesTheDateOfPublishedLessonsOnly(): void
    {
        $repo = $this->repo();
        $repo->save(self::record('cours-a'));
        $repo->save(self::record('brouillon', status: LessonStatus::Draft));

        self::assertEquals(['cours-a' => self::at('10:05:00.456')], $repo->modified());
    }

    public function testFindDraftOnlyWhenAsked(): void
    {
        $this->repo()->save(self::record('brouillon', status: LessonStatus::Draft));

        self::assertNull($this->repo()->find('brouillon'));
        self::assertSame('brouillon', $this->repo()->find('brouillon', true)?->id);
    }

    public function testSaveReplacesSteps(): void
    {
        $repo = $this->repo();
        $repo->save(self::record('essai', steps: [new Step('Un', [], null), new Step('Deux', [], null), new Step('Trois', [], null)]));
        $repo->save(self::record('essai', steps: [new Step('Un', [], null), new Step('Deux bis', [], null)]));

        $lesson = $repo->get('essai')?->lesson;
        self::assertNotNull($lesson);
        self::assertSame(['Un', 'Deux bis'], array_map(static fn(Step $s): string => $s->text, $lesson->steps));
    }

    public function testDeleteRemovesSteps(): void
    {
        $this->repo()->save(self::record('essai'));
        $this->repo()->delete('essai');

        self::assertNull($this->repo()->get('essai'));
        $count = self::pdo()->query('SELECT COUNT(*) FROM academy_steps');
        self::assertNotFalse($count);
        self::assertSame(0, (int) $count->fetchColumn());
    }

    public function testNextPositionAndReorder(): void
    {
        $repo = $this->repo();
        self::assertSame(0, $repo->nextPosition(LessonKind::Cours));
        $repo->save(self::record('a', position: 0));
        $repo->save(self::record('b', position: 1));
        $repo->save(self::record('c', position: 2));
        self::assertSame(3, $repo->nextPosition(LessonKind::Cours));
        self::assertSame(0, $repo->nextPosition(LessonKind::Piege));

        $repo->reorder(LessonKind::Cours, ['c', 'a', 'b']);

        self::assertSame(['c', 'a', 'b'], self::ids($repo->all()));
    }
}
