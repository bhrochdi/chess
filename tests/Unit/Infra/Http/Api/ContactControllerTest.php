<?php

declare(strict_types=1);

namespace LeCercle\Tests\Unit\Infra\Http\Api;

use LeCercle\Contact\ContactService;
use LeCercle\Infra\Http\Api\ContactController;
use LeCercle\Infra\Http\ExceptionMapper;
use LeCercle\Infra\Http\HttpKernel;
use LeCercle\Shared\Millis;
use LeCercle\Tests\Support\FixedClock;
use LeCercle\Tests\Support\InMemoryThrottle;
use LeCercle\Tests\Support\RecordingContactMailer;
use PHPUnit\Framework\TestCase;

final class ContactControllerTest extends TestCase
{
    private RecordingContactMailer $mailer;
    private InMemoryThrottle $throttle;

    protected function setUp(): void
    {
        $this->mailer = new RecordingContactMailer();
        $this->throttle = new InMemoryThrottle();
    }

    /** @return array{int, array<string, mixed>} */
    private function call(string $json): array
    {
        $service = new ContactService($this->mailer, $this->throttle, new FixedClock(Millis::toDateTime(1_794_477_600_000)));
        $response = (new HttpKernel(new ExceptionMapper(fn() => null)))
            ->handle('POST', $json, fn() => (new ContactController($service, '1.2.3.4'))->routes());

        return [$response->status, json_decode($response->json, true, 512, JSON_THROW_ON_ERROR)];
    }

    /** @param array<string, string> $override */
    private static function body(array $override = []): string
    {
        return json_encode(array_merge([
            'action' => 'send',
            'name' => 'Alice',
            'email' => 'alice@x.fr',
            'topic' => 'question',
            'message' => 'Bonjour, une question sur les cadences.',
        ], $override), JSON_THROW_ON_ERROR);
    }

    public function testSendAnswersSent(): void
    {
        [$status, $body] = $this->call(self::body());

        self::assertSame(200, $status);
        self::assertSame(['ok' => true, 'sent' => true], $body);
        self::assertCount(1, $this->mailer->sent);
    }

    public function testInvalidEmailIs422(): void
    {
        [$status, $body] = $this->call(self::body(['email' => 'non']));

        self::assertSame(422, $status);
        self::assertSame(ContactService::INVALID_EMAIL, $body['error']);
    }

    public function testMissingFieldIs422(): void
    {
        [$status, $body] = $this->call('{"action":"send","name":"Alice","email":"alice@x.fr","topic":"question"}');

        self::assertSame(422, $status);
        self::assertSame('Paramètre « message » manquant ou invalide.', $body['error']);
    }

    public function testTheTrapFieldIsReadAndSendsNothing(): void
    {
        [$status, $body] = $this->call(self::body(['website' => 'http://spam.example']));

        self::assertSame(200, $status);
        self::assertSame(['ok' => true, 'sent' => true], $body);
        self::assertSame([], $this->mailer->sent);
    }

    public function testTheClientAddressIsThrottled(): void
    {
        for ($i = 0; $i < ContactService::MAX_PER_ADDRESS; $i++) {
            $this->call(self::body());
        }
        [$status, $body] = $this->call(self::body());

        self::assertSame(429, $status);
        self::assertSame(ContactService::TOO_MANY, $body['error']);
        self::assertContains('contact:1.2.3.4', $this->throttle->keys());
    }

    public function testRefusedDeliveryIsReportedAsNotSent(): void
    {
        $this->mailer->deliver = false;

        self::assertSame(['ok' => true, 'sent' => false], $this->call(self::body())[1]);
    }
}
