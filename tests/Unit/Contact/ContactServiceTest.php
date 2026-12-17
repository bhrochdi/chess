<?php

declare(strict_types=1);

namespace LeCercle\Tests\Unit\Contact;

use LeCercle\Contact\ContactService;
use LeCercle\Contact\ContactTopic;
use LeCercle\Shared\Millis;
use LeCercle\Shared\TooManyRequestsException;
use LeCercle\Shared\ValidationException;
use LeCercle\Tests\Support\FixedClock;
use LeCercle\Tests\Support\InMemoryThrottle;
use LeCercle\Tests\Support\RecordingContactMailer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ContactServiceTest extends TestCase
{
    private const NOW = 1_794_477_600_000;
    private const TEXT = 'Bonjour, comment rejoindre un tournoi ?';

    private RecordingContactMailer $mailer;
    private InMemoryThrottle $throttle;
    private FixedClock $clock;

    protected function setUp(): void
    {
        $this->mailer = new RecordingContactMailer();
        $this->throttle = new InMemoryThrottle();
        $this->clock = new FixedClock(Millis::toDateTime(self::NOW));
    }

    private function service(): ContactService
    {
        return new ContactService($this->mailer, $this->throttle, $this->clock);
    }

    public function testAValidMessageIsHandedToTheMailer(): void
    {
        self::assertSame(['sent' => true], $this->service()->send('  Alice ', 'alice@x.fr', 'tournoi', self::TEXT, '1.2.3.4'));

        self::assertCount(1, $this->mailer->sent);
        $message = $this->mailer->sent[0];
        self::assertSame('Alice', $message->name);
        self::assertSame('alice@x.fr', $message->email);
        self::assertSame(ContactTopic::Tournament, $message->topic);
        self::assertSame(self::TEXT, $message->text);
        self::assertSame(self::NOW, Millis::of($message->sentAt));
    }

    public function testRefusalByTheMailServiceIsReported(): void
    {
        $this->mailer->deliver = false;

        self::assertSame(['sent' => false], $this->service()->send('Alice', 'alice@x.fr', 'question', self::TEXT));
    }

    public function testTheNameIsKeptOnASingleLine(): void
    {
        $this->service()->send("Alice\r\nBcc: x@y.fr", 'alice@x.fr', 'autre', self::TEXT);

        self::assertSame('Alice Bcc: x@y.fr', $this->mailer->sent[0]->name);
    }

    public function testLineEndingsAreUnifiedAndControlCharactersRemoved(): void
    {
        $this->service()->send('Alice', 'alice@x.fr', 'bug', "Ligne un\r\nLigne\x07 deux\rfin\tok");

        self::assertSame("Ligne un\nLigne deux\nfin\tok", $this->mailer->sent[0]->text);
    }

    /** @return iterable<string, array{string, string, string, string, string}> */
    public static function invalidInputs(): iterable
    {
        yield 'nom trop court' => ['A', 'alice@x.fr', 'question', self::TEXT, ContactService::INVALID_NAME];
        yield 'nom trop long' => [str_repeat('é', 81), 'alice@x.fr', 'question', self::TEXT, ContactService::INVALID_NAME];
        yield 'nom en UTF-8 invalide' => ["Al\xC3", 'alice@x.fr', 'question', self::TEXT, ContactService::INVALID_NAME];
        yield 'e-mail invalide' => ['Alice', 'pas-une-adresse', 'question', self::TEXT, ContactService::INVALID_EMAIL];
        yield 'e-mail à deux destinataires' => ['Alice', 'a@x.fr, b@y.fr', 'question', self::TEXT, ContactService::INVALID_EMAIL];
        yield 'e-mail avec en-tête' => ['Alice', "a@x.fr\r\nBcc: b@y.fr", 'question', self::TEXT, ContactService::INVALID_EMAIL];
        yield 'sujet inconnu' => ['Alice', 'alice@x.fr', 'spam', self::TEXT, ContactService::INVALID_TOPIC];
        yield 'message trop court' => ['Alice', 'alice@x.fr', 'question', '  court  ', ContactService::INVALID_TEXT];
        yield 'message trop long' => ['Alice', 'alice@x.fr', 'question', str_repeat('a', 5001), ContactService::INVALID_TEXT];
    }

    #[DataProvider('invalidInputs')]
    public function testInvalidInputIsRefusedWithoutSending(string $name, string $email, string $topic, string $text, string $error): void
    {
        try {
            $this->service()->send($name, $email, $topic, $text, '1.2.3.4');
            self::fail('ValidationException attendue');
        } catch (ValidationException $e) {
            self::assertSame($error, $e->getMessage());
        }
        self::assertSame([], $this->mailer->sent);
        self::assertSame([], $this->throttle->keys());
    }

    public function testAFilledTrapAnswersLikeASuccessWithoutSendingOrCounting(): void
    {
        self::assertSame(['sent' => true], $this->service()->send('Bot', 'nope', 'x', '', '1.2.3.4', 'http://spam.example'));

        self::assertSame([], $this->mailer->sent);
        self::assertSame([], $this->throttle->keys());
    }

    public function testSendsAreLimitedPerClientAddress(): void
    {
        for ($i = 0; $i < ContactService::MAX_PER_ADDRESS; $i++) {
            $this->service()->send('Alice', 'alice@x.fr', 'question', self::TEXT, '1.2.3.4');
        }
        try {
            $this->service()->send('Alice', 'alice@x.fr', 'question', self::TEXT, '1.2.3.4');
            self::fail('TooManyRequestsException attendue');
        } catch (TooManyRequestsException $e) {
            self::assertSame(ContactService::TOO_MANY, $e->getMessage());
        }
        self::assertCount(ContactService::MAX_PER_ADDRESS, $this->mailer->sent);

        // Une autre connexion peut encore écrire.
        $this->service()->send('Bob', 'bob@x.fr', 'question', self::TEXT, '5.6.7.8');
        self::assertCount(ContactService::MAX_PER_ADDRESS + 1, $this->mailer->sent);
    }

    public function testTheLimitResetsAfterTheWindow(): void
    {
        for ($i = 0; $i < ContactService::MAX_PER_ADDRESS; $i++) {
            $this->service()->send('Alice', 'alice@x.fr', 'question', self::TEXT, '1.2.3.4');
        }
        $this->clock = new FixedClock(Millis::toDateTime(self::NOW + ContactService::WINDOW_MS));

        self::assertSame(['sent' => true], $this->service()->send('Alice', 'alice@x.fr', 'question', self::TEXT, '1.2.3.4'));
    }

    public function testSendsAreLimitedForTheWholeSite(): void
    {
        for ($i = 0; $i < ContactService::MAX_PER_SITE; $i++) {
            $this->service()->send('Alice', 'alice@x.fr', 'question', self::TEXT, '10.0.' . intdiv($i, 250) . '.' . ($i % 250));
        }

        $this->expectException(TooManyRequestsException::class);
        $this->expectExceptionMessage(ContactService::SITE_BUSY);
        $this->service()->send('Alice', 'alice@x.fr', 'question', self::TEXT, '9.9.9.9');
    }
}
