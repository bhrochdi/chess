<?php

declare(strict_types=1);

namespace LeCercle\Tests\Unit\Academy;

use LeCercle\Academy\AcademyService;
use LeCercle\Academy\AcademyViews;
use LeCercle\Academy\Lesson;
use LeCercle\Academy\LessonCheck;
use LeCercle\Academy\LessonEditor;
use LeCercle\Academy\LessonForm;
use LeCercle\Academy\LessonFrames;
use LeCercle\Infra\Academy\TranslatedLessons;
use LeCercle\Shared\Access;
use LeCercle\Tests\Support\ArrayLessonLibrary;
use LeCercle\Tests\Support\ArrayLessonRepository;
use LeCercle\Tests\Support\FakeSession;
use LeCercle\Tests\Support\FixedClock;
use LeCercle\Tests\Support\ImmediateTransactionRunner;
use LeCercle\Tests\Support\InMemoryMembers;
use LeCercle\Tests\Support\InMemoryProgressRepository;
use LeCercle\Tests\Support\MemberFactory;
use LeCercle\Tests\Support\RecordingAdminJournal;

/** Leçons et service de l'Académie pour les tests unitaires. */
final class AcademyFixture
{
    public const ALICE = 'u000000000001';
    public const GUEST = 'u000000000003';
    public const ADMIN = 'u000000000009';
    public const START = 'rnbqkbnr/pppppppp/8/8/8/8/PPPPPPPP/RNBQKBNR w KQkq - 0 1';

    public readonly InMemoryProgressRepository $progress;
    public readonly FakeSession $session;
    public readonly FixedClock $clock;
    public readonly ArrayLessonLibrary $library;
    public readonly ArrayLessonRepository $lessons;

    public function __construct()
    {
        $this->progress = new InMemoryProgressRepository();
        $this->session = new FakeSession(self::ALICE);
        $this->clock = new FixedClock(new \DateTimeImmutable('2026-12-03 10:00:00.000', new \DateTimeZone('UTC')));
        $this->library = new ArrayLessonLibrary(self::deux(), self::promo(), self::texte());
        $this->lessons = new ArrayLessonRepository();
    }

    /** Étape 1 : explication avec e4 e5 ; étape 2 : question Cf3, réponse Cc6. */
    public static function deux(): Lesson
    {
        return Lesson::fromArray(['id' => 'deux', 'kind' => 'cours', 'title' => 'Deux étapes', 'summary' => 'S', 'fen' => self::START, 'steps' => [
            ['text' => 'Ouverture', 'play' => ['e2e4', 'e7e5']],
            ['text' => 'Développe', 'find' => ['accept' => ['g1f3'], 'hint' => 'Un cavalier vers le centre', 'then' => ['b8c6']]],
        ]]);
    }

    /** Les leçons du service en anglais : seule « deux » est traduite. */
    public function english(): TranslatedLessons
    {
        return new TranslatedLessons($this->library, ['deux' => ['slug' => 'two', 'texts' => [
            'Deux étapes' => 'Two steps', 'Ouverture' => 'Opening', 'Développe' => 'Develop', 'Un cavalier vers le centre' => 'A knight towards the centre',
        ]]]);
    }

    /** Une question de promotion : e8=D. */
    public static function promo(): Lesson
    {
        return Lesson::fromArray(['id' => 'promo', 'kind' => 'piege', 'title' => 'Promotion', 'summary' => 'S', 'fen' => '8/4P3/8/8/8/8/8/k6K w - - 0 1', 'steps' => [
            ['text' => 'Promeus', 'find' => ['accept' => ['e7e8q'], 'hint' => 'Une dame']],
        ]]);
    }

    /** Une seule étape d'explication. */
    public static function texte(): Lesson
    {
        return Lesson::fromArray(['id' => 'texte', 'kind' => 'partie', 'title' => 'Texte', 'summary' => 'S', 'fen' => self::START, 'steps' => [
            ['text' => 'Lis-moi'],
        ]]);
    }

    public function service(): AcademyService
    {
        $frames = LessonFrames::standard();

        return new AcademyService($this->library, $this->progress, $frames, new AcademyViews($frames), $this->access(), $this->clock);
    }

    public function editor(): LessonEditor
    {
        return new LessonEditor(
            $this->lessons,
            LessonForm::standard(),
            LessonCheck::standard(),
            LessonFrames::standard(),
            $this->access(),
            new RecordingAdminJournal(),
            $this->clock,
            new ImmediateTransactionRunner(),
        );
    }

    private function access(): Access
    {
        $members = new InMemoryMembers(MemberFactory::user(self::ALICE, 'alice'), MemberFactory::guest(self::GUEST), MemberFactory::admin(self::ADMIN));

        return new Access($this->session, $members);
    }
}
