<?php

declare(strict_types=1);

namespace LeCercle\Tests\Unit\Academy;

use LeCercle\Academy\AcademyService;
use LeCercle\Academy\Lesson;
use LeCercle\Academy\Progress;
use LeCercle\Shared\ForbiddenException;
use LeCercle\Shared\NotFoundException;
use LeCercle\Shared\ValidationException;
use PHPUnit\Framework\TestCase;

final class AcademyServiceTest extends TestCase
{
    private AcademyFixture $f;
    private AcademyService $service;

    protected function setUp(): void
    {
        $this->f = new AcademyFixture();
        $this->service = $this->f->service();
    }

    private function refused(\Closure $call, string $message): void
    {
        try {
            $call();
            self::fail("Refus attendu : $message");
        } catch (ValidationException $e) {
            self::assertSame($message, $e->getMessage());
        }
    }

    public function testVisitorIsRefused(): void
    {
        $this->f->session->logOut();
        $this->expectException(ForbiddenException::class);
        $this->expectExceptionMessage('Connexion requise.');
        $this->service->summary();
    }

    public function testCatalogueIsOpenToVisitorsAndGuestsWithoutProgress(): void
    {
        $this->service->answer('promo', 0, 'e7e8q');
        $this->f->session->logOut();
        $visitor = $this->service->catalogue();
        $this->f->session->logIn(AcademyFixture::GUEST);

        self::assertSame(['deux', 'promo', 'texte'], array_column($visitor, 'id'));
        self::assertSame(['nouveau', 'nouveau', 'nouveau'], array_column($visitor, 'status'));
        self::assertSame([0, 0, 0], array_column($visitor, 'stepReached'));
        self::assertSame($visitor, $this->service->catalogue());
    }

    public function testGuestIsRefused(): void
    {
        $this->f->session->logIn(AcademyFixture::GUEST);
        $this->expectException(ForbiddenException::class);
        $this->expectExceptionMessage('Crée un compte pour suivre l\'Académie.');
        $this->service->open('deux');
    }

    public function testCatalogueStatuses(): void
    {
        $this->service->open('deux');
        $this->service->answer('promo', 0, 'e7e8q');

        $catalogue = $this->service->catalogue();
        self::assertSame(['deux', 'promo', 'texte'], array_column($catalogue, 'id'));
        self::assertSame(['en-cours', 'termine', 'nouveau'], array_column($catalogue, 'status'));
        self::assertSame([2, 1, 1], array_column($catalogue, 'steps'));
        self::assertSame(['cours', 'piege', 'partie'], array_column($catalogue, 'kind'));
        self::assertSame('Deux étapes', $catalogue[0]['title']);
    }

    public function testOpenCreatesProgressAndShowsStepZero(): void
    {
        $view = $this->service->open('deux');

        self::assertSame(0, $view['index']);
        self::assertSame(2, $view['count']);
        self::assertNotNull($this->f->progress->find(AcademyFixture::ALICE, 'deux'));
    }

    public function testOpenUnknownLessonIsNotFound(): void
    {
        $this->expectException(NotFoundException::class);
        $this->expectExceptionMessage('Leçon introuvable.');
        $this->service->open('absente');
    }

    public function testAdvanceUnlocksNextStep(): void
    {
        $view = $this->service->advance('deux', 0);

        self::assertSame(1, $view['index']);
        self::assertSame(1, $this->f->progress->find(AcademyFixture::ALICE, 'deux')?->stepReached);
        self::assertSame(0, $this->service->step('deux', 0)['index']);
    }

    public function testAdvanceRefusedOnQuestion(): void
    {
        $this->service->advance('deux', 0);
        $this->refused(fn() => $this->service->advance('deux', 1), 'Trouve d\'abord le coup.');
    }

    public function testAdvanceRefusedBehindCurrent(): void
    {
        $this->service->advance('deux', 0);
        $this->refused(fn() => $this->service->advance('deux', 0), 'Étape non disponible.');
    }

    public function testAdvanceOnLastExplanationFinishes(): void
    {
        $view = $this->service->advance('texte', 0);

        self::assertTrue($view['finished']);
        self::assertSame(0, $view['index']);
    }

    public function testStepAboveReachedIsRefused(): void
    {
        $this->refused(fn() => $this->service->step('deux', 1), 'Étape non disponible.');
        $this->refused(fn() => $this->service->step('deux', -1), 'Étape non disponible.');
        $this->refused(fn() => $this->service->answer('deux', 1, 'g1f3'), 'Étape non disponible.');
        $this->refused(fn() => $this->service->hint('deux', 1), 'Étape non disponible.');
        $this->refused(fn() => $this->service->solution('deux', 1), 'Étape non disponible.');
    }

    public function testHintOnlyOnQuestions(): void
    {
        $this->refused(fn() => $this->service->hint('deux', 0), 'Étape non disponible.');
        $this->service->advance('deux', 0);
        self::assertSame(['hint' => 'Un cavalier vers le centre'], $this->service->hint('deux', 1));
    }

    public function testWrongAnswerCountsAndCorrectAnswerSolves(): void
    {
        $this->service->advance('deux', 0);

        $wrong = $this->service->answer('deux', 1, 'd2d4');
        self::assertFalse($wrong['correct']);
        self::assertSame(1, $wrong['step']['wrongAnswers']);
        self::assertFalse($wrong['step']['solved']);

        $right = $this->service->answer('deux', 1, 'g1f3');
        self::assertTrue($right['correct']);
        self::assertTrue($right['step']['solved']);
        self::assertTrue($right['step']['finished']);
    }

    public function testIllegalUciIsRejected(): void
    {
        $this->service->advance('deux', 0);
        $this->refused(fn() => $this->service->answer('deux', 1, 'e1e5'), 'Coup illégal.');
        self::assertSame(0, $this->f->progress->find(AcademyFixture::ALICE, 'deux')?->wrongAnswers);
    }

    public function testPromotionAnswerNeedsLetter(): void
    {
        $this->refused(fn() => $this->service->answer('promo', 0, 'e7e8'), 'Coup illégal.');
        self::assertFalse($this->service->answer('promo', 0, 'e7e8n')['correct']);
        self::assertTrue($this->service->answer('promo', 0, 'e7e8q')['correct']);
    }

    public function testSolutionOnlyAfterThreeWrongAnswers(): void
    {
        $this->service->answer('promo', 0, 'e7e8n');
        $this->service->answer('promo', 0, 'e7e8r');
        $this->refused(fn() => $this->service->solution('promo', 0), 'La solution s\'affiche après trois essais.');
        $this->service->answer('promo', 0, 'e7e8b');

        $view = $this->service->solution('promo', 0);
        self::assertTrue($view['solved']);
        self::assertTrue($view['finished']);
    }

    public function testSolutionSurvivesNewServiceInstance(): void
    {
        foreach (['e7e8n', 'e7e8r', 'e7e8b'] as $uci) {
            $this->service->answer('promo', 0, $uci);
        }

        $view = $this->f->service()->open('promo');
        self::assertTrue($view['solutionAvailable']);
        self::assertTrue($this->f->service()->solution('promo', 0)['solved']);
    }

    public function testSolutionCountsInProgress(): void
    {
        foreach (['e7e8n', 'e7e8r', 'e7e8b'] as $uci) {
            $this->service->answer('promo', 0, $uci);
        }
        $this->service->solution('promo', 0);

        self::assertSame(1, $this->f->progress->find(AcademyFixture::ALICE, 'promo')?->solutionsShown);
    }

    public function testRestartKeepsFinishedStatus(): void
    {
        $this->service->answer('promo', 0, 'e7e8q');

        $view = $this->service->restart('promo');
        self::assertSame(0, $view['index']);
        self::assertFalse($view['solved']);
        self::assertSame('termine', $this->service->catalogue()[1]['status']);
        self::assertSame(['finished' => 1, 'total' => 3], $this->service->summary());
    }

    public function testSummaryIgnoresRemovedLessons(): void
    {
        $at = new \DateTimeImmutable('2026-12-01 10:00:00', new \DateTimeZone('UTC'));
        $this->f->progress->save(new Progress(AcademyFixture::ALICE, 'retiree', 2, 0, 0, $at, $at, $at));

        self::assertSame(['finished' => 0, 'total' => 3], $this->service->summary());
        self::assertSame(['nouveau', 'nouveau', 'nouveau'], array_column($this->service->catalogue(), 'status'));
    }

    public function testOpenRemovedLessonIsNotFound(): void
    {
        $at = new \DateTimeImmutable('2026-12-01 10:00:00', new \DateTimeZone('UTC'));
        $this->f->progress->save(new Progress(AcademyFixture::ALICE, 'retiree', 1, 0, 0, $at, $at, null));

        $this->expectException(NotFoundException::class);
        $this->service->open('retiree');
    }

    /** Une leçon raccourcie sous l'étape atteinte : le membre reprend à la dernière étape et peut finir. */
    public function testShrunkLessonCanStillBeFinished(): void
    {
        $t = $this->f->clock->now();
        $this->f->progress->save(new Progress(AcademyFixture::ALICE, 'texte', 7, 2, 0, $t, $t, null));

        self::assertSame(0, $this->service->open('texte')['index']);
        self::assertTrue($this->service->advance('texte', 0)['finished']);
    }

    /** Une leçon dépubliée disparaît pour le membre ; sa progression reste. */
    public function testUnpublishedLessonHiddenProgressKept(): void
    {
        $t = $this->f->clock->now();
        $kept = new Progress(AcademyFixture::ALICE, 'retiree', 1, 0, 0, $t, $t, null);
        $this->f->progress->save($kept);

        try {
            $this->service->open('retiree');
            self::fail('Leçon introuvable attendue.');
        } catch (NotFoundException $e) {
            self::assertSame('Leçon introuvable.', $e->getMessage());
        }
        self::assertEquals($kept, $this->f->progress->find(AcademyFixture::ALICE, 'retiree'));
        self::assertNotContains('retiree', array_column($this->service->catalogue(), 'id'));
    }

    public function testAdminOpensDraftMemberDoesNot(): void
    {
        $t = AcademyFixture::texte();
        $this->f->library->addDraft(new Lesson('brouillon', $t->kind, $t->title, $t->summary, $t->fen, $t->orientation, $t->steps));

        try {
            $this->service->open('brouillon');
            self::fail('Un membre ne voit pas un brouillon.');
        } catch (NotFoundException) {
        }
        $this->f->session->logIn(AcademyFixture::ADMIN);
        self::assertSame('brouillon', $this->service->open('brouillon')['lessonId']);
    }

    /** La carte d'une leçon montre la position de sa première question, jamais la réponse. */
    public function testCatalogueGivesFirstQuestionPosition(): void
    {
        $deux = $this->service->catalogue()[0];

        self::assertSame('rnbqkbnr/pppp1ppp/8/4p3/4P3/8/PPPP1PPP/RNBQKBNR w KQkq e6 0 2', $deux['fen']);
        self::assertSame('white', $deux['orientation']);
    }

    public function testCatalogueFenOfLessonWithoutQuestion(): void
    {
        $texte = $this->service->catalogue()[2];

        self::assertSame('texte', $texte['id']);
        self::assertSame(AcademyFixture::START, $texte['fen']);
    }

    /** La langue ne change que les textes : la progression est la même, et le catalogue nomme la page traduite. */
    public function testAnotherLanguageChangesOnlyTheTexts(): void
    {
        $this->f->library->addTranslation('en', $this->f->english());
        $english = $this->service->in('en');

        self::assertSame(['two', null, null], array_column($english->catalogue(), 'slug'));
        self::assertSame(['Two steps', 'Promotion', 'Texte'], array_column($english->catalogue(), 'title'));
        self::assertSame([null, null, null], array_column($this->service->catalogue(), 'slug'));

        self::assertSame('Opening', $english->open('deux')['text']);
        $step = $english->advance('deux', 0);
        self::assertSame(['Two steps', 'Develop'], [$step['title'], $step['text']]);
        self::assertSame('A knight towards the centre', $english->hint('deux', 1)['hint']);
        self::assertSame('Un cavalier vers le centre', $this->service->hint('deux', 1)['hint']);
        self::assertTrue($english->answer('deux', 1, 'g1f3')['correct']);
        self::assertSame('Développe', $this->service->open('deux')['text']);
        self::assertSame(1, $this->service->summary()['finished']);
        self::assertSame($this->service->catalogue(), $this->service->in('de')->catalogue(), 'langue inconnue');
    }
}
