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
            ->handle('POST', $json, fn() => (new AcademyController($this->f->service()))->routes());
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
        [$status, $body] = $this->call('{"action":"catalogue"}');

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
}
