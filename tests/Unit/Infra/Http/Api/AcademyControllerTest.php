<?php

declare(strict_types=1);

namespace LeCercle\Tests\Unit\Infra\Http\Api;

use LeCercle\Infra\Http\Api\AcademyController;
use LeCercle\Infra\Http\ExceptionMapper;
use LeCercle\Infra\Http\HttpKernel;
use LeCercle\Infra\Http\JsonResponse;
use LeCercle\Tests\Unit\Academy\AcademyFixture;
use PHPUnit\Framework\TestCase;

final class AcademyControllerTest extends TestCase
{
    private AcademyFixture $f;

    protected function setUp(): void
    {
        $this->f = new AcademyFixture();
    }

    private function respond(string $json): JsonResponse
    {
        return (new HttpKernel(new ExceptionMapper(fn() => null)))
            ->handle('POST', $json, fn() => (new AcademyController($this->f->service(), $this->f->editor()))->routes());
    }

    /** @return array{int, array<string, mixed>} */
    private function call(string $json): array
    {
        $response = $this->respond($json);

        return [$response->status, json_decode($response->json, true, 512, JSON_THROW_ON_ERROR)];
    }

    public function testCatalogueAndSummary(): void
    {
        [$status, $body] = $this->call('{"action":"catalogue"}');
        self::assertSame(200, $status);
        self::assertSame(['deux', 'promo', 'texte'], array_column($body['lessons'], 'id'));

        [, $body] = $this->call('{"action":"summary"}');
        self::assertSame(['finished' => 0, 'total' => 3], $body['summary']);
    }

    public function testGuestIsForbidden(): void
    {
        $this->f->session->logIn(AcademyFixture::GUEST);
        [$status] = $this->call('{"action":"catalogue"}');
        self::assertSame(200, $status);

        [$status, $body] = $this->call('{"action":"open","lessonId":"deux"}');
        self::assertSame(403, $status);
        self::assertSame('Crée un compte pour suivre l\'Académie.', $body['error']);
    }

    public function testOpenStepAdvance(): void
    {
        [, $body] = $this->call('{"action":"open","lessonId":"deux"}');
        self::assertSame(0, $body['step']['index']);
        self::assertStringContainsString('"legalMoves":[]', $this->respond('{"action":"step","lessonId":"deux","index":0}')->json);

        [, $body] = $this->call('{"action":"advance","lessonId":"deux","index":0}');
        self::assertSame(1, $body['step']['index']);
    }

    public function testAnswerHintSolution(): void
    {
        $this->call('{"action":"advance","lessonId":"deux","index":0}');

        [, $body] = $this->call('{"action":"hint","lessonId":"deux","index":1}');
        self::assertSame('Un cavalier vers le centre', $body['hint']);

        [, $body] = $this->call('{"action":"answer","lessonId":"deux","index":1,"uci":"d2d4"}');
        self::assertFalse($body['correct']);
        self::assertSame(1, $body['step']['wrongAnswers']);

        [$status, $body] = $this->call('{"action":"solution","lessonId":"deux","index":1}');
        self::assertSame(422, $status);
        self::assertSame('La solution s\'affiche après trois essais.', $body['error']);

        [, $body] = $this->call('{"action":"answer","lessonId":"deux","index":1,"uci":"g1f3"}');
        self::assertTrue($body['correct']);
    }

    public function testRestart(): void
    {
        [, $body] = $this->call('{"action":"restart","lessonId":"texte"}');

        self::assertSame(0, $body['step']['index']);
    }

    /** Chaque action de lecture suit la langue annoncée ; les messages d'erreur restent en français, traduits par la page. */
    public function testLessonsInTheLanguageOfThePage(): void
    {
        $this->f->library->addTranslation('en', $this->f->english());
        $texts = [];
        foreach ([
            ['open', []], ['advance', ['index' => 0]], ['step', ['index' => 0]],
            ...array_fill(0, 3, ['answer', ['index' => 1, 'uci' => 'd2d4']]),
            ['solution', ['index' => 1]], ['restart', []],
        ] as [$action, $payload]) {
            [$status, $body] = $this->call(json_encode(['action' => $action, 'lessonId' => 'deux', 'lang' => 'en'] + $payload, JSON_THROW_ON_ERROR));
            self::assertSame(200, $status, $action);
            $texts[$action] = $body['step']['title'] . ' / ' . $body['step']['text'];
        }
        self::assertSame([
            'open' => 'Two steps / Opening', 'advance' => 'Two steps / Develop', 'step' => 'Two steps / Opening', 'answer' => 'Two steps / Develop',
            'solution' => 'Two steps / Develop', 'restart' => 'Two steps / Opening',
        ], $texts);

        [, $body] = $this->call('{"action":"catalogue","lang":"en"}');
        self::assertSame(['Two steps', 'two'], [$body['lessons'][0]['title'], $body['lessons'][0]['slug']]);
        [, $body] = $this->call('{"action":"hint","lessonId":"promo","index":0,"lang":"en"}');
        self::assertSame('Une dame', $body['hint'], 'leçon sans traduction');
        [$status, $body] = $this->call('{"action":"open","lessonId":"absente","lang":"en"}');
        self::assertSame([404, 'Leçon introuvable.'], [$status, $body['error']]);
        [$status] = $this->call('{"action":"catalogue","lang":["en"]}');
        self::assertSame(422, $status);
    }

    public function testUnknownLessonIs404(): void
    {
        [$status, $body] = $this->call('{"action":"open","lessonId":"absente"}');

        self::assertSame(404, $status);
        self::assertSame('Leçon introuvable.', $body['error']);
    }

    public function testIndexMustBeAnInteger(): void
    {
        [$status] = $this->call('{"action":"step","lessonId":"deux","index":"0"}');

        self::assertSame(422, $status);
    }

    public function testAdminActionsRefusedToMembers(): void
    {
        foreach (['adminList', 'create', 'preview', 'delete'] as $action) {
            [$status, $body] = $this->call(json_encode(['action' => $action, 'lessonId' => 'x', 'lesson' => []], JSON_THROW_ON_ERROR));
            self::assertSame(403, $status, $action);
            self::assertSame('Action réservée aux administrateurs.', $body['error']);
        }
    }

    public function testAdminCreatesThenLists(): void
    {
        $this->f->session->logIn(AcademyFixture::ADMIN);
        $lesson = ['kind' => 'cours', 'title' => 'Essai', 'summary' => 'S', 'fen' => AcademyFixture::START, 'orientation' => 'white',
            'steps' => [['type' => 'question', 'text' => 'À toi.', 'accept' => 'e4', 'hint' => 'Le pion du roi.', 'reply' => '']]];

        [$status, $body] = $this->call(json_encode(['action' => 'create', 'lesson' => $lesson], JSON_THROW_ON_ERROR));
        self::assertSame(200, $status);
        self::assertSame('essai', $body['lesson']['id']);

        [, $body] = $this->call('{"action":"adminList"}');
        self::assertSame(['essai'], array_column($body['lessons'], 'id'));
    }

    public function testMissingLessonIs422(): void
    {
        $this->f->session->logIn(AcademyFixture::ADMIN);
        [$status, $body] = $this->call('{"action":"create"}');

        self::assertSame(422, $status);
        self::assertSame('Paramètre « lesson » manquant ou invalide.', $body['error']);
    }

    public function testPreviewSendsLegalMovesWithTheirSan(): void
    {
        $this->f->session->logIn(AcademyFixture::ADMIN);
        $lesson = ['kind' => 'cours', 'title' => 'Essai', 'summary' => 'S', 'fen' => AcademyFixture::START, 'orientation' => 'white',
            'steps' => [['type' => 'question', 'text' => 'À toi.', 'accept' => 'e4', 'hint' => 'Le pion du roi.', 'reply' => '']]];

        [$status, $body] = $this->call(json_encode(['action' => 'preview', 'lesson' => $lesson], JSON_THROW_ON_ERROR));

        self::assertSame(200, $status);
        self::assertSame('e4', $body['preview']['steps'][0]['legal']['e2e4']);
        self::assertSame('Nf6', $body['preview']['steps'][0]['replyLegal']['g8f6']);
    }
}
