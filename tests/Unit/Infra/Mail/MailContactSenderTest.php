<?php

declare(strict_types=1);

namespace LeCercle\Tests\Unit\Infra\Mail;

use LeCercle\Contact\ContactMessage;
use LeCercle\Contact\ContactTopic;
use LeCercle\Infra\Mail\MailContactSender;
use LeCercle\Infra\Pages\SiteUrl;
use PHPUnit\Framework\TestCase;

final class MailContactSenderTest extends TestCase
{
    /** @var list<array{to: string, subject: string, body: string, headers: string}> */
    private array $sent = [];

    private function sender(string $base = 'https://le-cercle.space', bool $ok = true): MailContactSender
    {
        return new MailContactSender(new SiteUrl($base), mail: function (string $to, string $subject, string $body, string $headers) use ($ok): bool {
            $this->sent[] = compact('to', 'subject', 'body', 'headers');

            return $ok;
        });
    }

    private static function message(string $name = 'Élise', string $email = 'elise@x.fr'): ContactMessage
    {
        return new ContactMessage($name, $email, ContactTopic::Bug, "La pendule s'arrête.\nMerci !", new \DateTimeImmutable('2026-12-15 15:40:00 UTC'));
    }

    public function testTheMessageGoesToTheClubAddressWithTheVisitorDetails(): void
    {
        self::assertTrue($this->sender()->send(self::message()));

        self::assertCount(1, $this->sent);
        self::assertSame('contact@le-cercle.space', $this->sent[0]['to']);
        self::assertStringContainsString('Nom    : Élise', $this->sent[0]['body']);
        self::assertStringContainsString('E-mail : elise@x.fr', $this->sent[0]['body']);
        self::assertStringContainsString('Sujet  : Signaler un problème', $this->sent[0]['body']);
        self::assertStringContainsString('15/12/2026 15:40 UTC', $this->sent[0]['body']);
        self::assertStringContainsString("La pendule s'arrête.\nMerci !", $this->sent[0]['body']);
    }

    public function testTheSubjectNamesTheTopicAndIsEncoded(): void
    {
        $this->sender()->send(self::message());

        self::assertMatchesRegularExpression('/\A=\?UTF-8\?B\?[A-Za-z0-9+\/=]+\?=\z/', $this->sent[0]['subject']);
        self::assertSame('[Le Cercle] Signaler un problème — Élise', base64_decode(substr($this->sent[0]['subject'], 10, -2), true));
    }

    public function testRepliesGoToTheVisitorAndTheSenderIsNoReplyOnTheSiteDomain(): void
    {
        $this->sender('http://localhost:8080')->send(self::message());

        self::assertStringContainsString('From: Le Cercle <no-reply@localhost>', $this->sent[0]['headers']);
        self::assertStringContainsString('Reply-To: =?UTF-8?B?' . base64_encode('Élise') . '?= <elise@x.fr>', $this->sent[0]['headers']);
        self::assertStringContainsString('Content-Type: text/plain; charset=UTF-8', $this->sent[0]['headers']);
    }

    public function testTheRecipientCanBeChanged(): void
    {
        (new MailContactSender(new SiteUrl('https://le-cercle.space'), 'club@exemple.fr', function (string $to): bool {
            $this->sent[] = ['to' => $to, 'subject' => '', 'body' => '', 'headers' => ''];

            return true;
        }))->send(self::message());

        self::assertSame('club@exemple.fr', $this->sent[0]['to']);
    }

    public function testUnsafeHeaderValuesAreNeverSent(): void
    {
        self::assertFalse($this->sender()->send(self::message(email: "a@x.fr\r\nBcc: b@y.fr")));
        self::assertFalse($this->sender()->send(self::message(name: "Élise\r\nBcc: b@y.fr")));
        self::assertSame([], $this->sent);
    }

    public function testRefusalByTheMailServiceIsReported(): void
    {
        self::assertFalse($this->sender(ok: false)->send(self::message()));
    }
}
