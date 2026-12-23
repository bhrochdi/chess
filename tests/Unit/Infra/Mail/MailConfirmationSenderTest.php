<?php

declare(strict_types=1);

namespace LeCercle\Tests\Unit\Infra\Mail;

use LeCercle\Infra\Mail\MailConfirmationSender;
use LeCercle\Infra\Mail\SiteMail;
use LeCercle\Infra\Pages\SiteUrl;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class MailConfirmationSenderTest extends TestCase
{
    private const TOKEN = '0123456789abcdef0123456789abcdef0123456789abcdef';

    /** @var list<array{to: string, subject: string, body: string, headers: string}> */
    private array $sent = [];

    private function sender(string $base = 'https://le-cercle.space', bool $ok = true): MailConfirmationSender
    {
        return new MailConfirmationSender(new SiteMail(new SiteUrl($base), function (string $to, string $subject, string $body, string $headers) use ($ok): bool {
            $this->sent[] = compact('to', 'subject', 'body', 'headers');

            return $ok;
        }));
    }

    public function testTheMessageCarriesTheConfirmationLinkOfTheSite(): void
    {
        self::assertTrue($this->sender()->send('alice@x.fr', 'alice', self::TOKEN));

        self::assertCount(1, $this->sent);
        self::assertSame('alice@x.fr', $this->sent[0]['to']);
        self::assertStringContainsString('Bonjour alice,', $this->sent[0]['body']);
        self::assertStringContainsString('https://le-cercle.space/?confirmer=' . self::TOKEN, $this->sent[0]['body']);
        self::assertStringContainsString('48 heures', $this->sent[0]['body']);
    }

    public function testTheSubjectIsEncodedForNonAsciiCharacters(): void
    {
        $this->sender()->send('alice@x.fr', 'alice', self::TOKEN);

        self::assertMatchesRegularExpression('/\A=\?UTF-8\?B\?[A-Za-z0-9+\/=]+\?=\z/', $this->sent[0]['subject']);
        self::assertSame('Confirme ton adresse e-mail · Le Cercle', base64_decode(substr($this->sent[0]['subject'], 10, -2), true));
    }

    public function testTheSenderIsNoReplyOnTheSiteDomainAndTheMessageIsUtf8Text(): void
    {
        $this->sender('http://localhost:8080')->send('alice@x.fr', 'alice', self::TOKEN);

        self::assertStringContainsString('From: Le Cercle <no-reply@localhost>', $this->sent[0]['headers']);
        self::assertStringContainsString('Content-Type: text/plain; charset=UTF-8', $this->sent[0]['headers']);
        self::assertStringContainsString('http://localhost:8080/?confirmer=', $this->sent[0]['body']);
    }

    public function testRefusalByTheMailServiceIsReported(): void
    {
        self::assertFalse($this->sender(ok: false)->send('alice@x.fr', 'alice', self::TOKEN));
    }

    /** @return iterable<string, array{string}> */
    public static function dangerousAddresses(): iterable
    {
        yield 'deux destinataires' => ['a,victime@y.fr'];
        yield 'chevrons' => ['<a@x.fr>'];
        yield 'saut de ligne' => ["a@x.fr\r\nBcc: victime@y.fr"];
        yield 'sans domaine' => ['alice'];
    }

    #[DataProvider('dangerousAddresses')]
    public function testAnAddressThatCouldReachOtherRecipientsIsNeverSent(string $to): void
    {
        self::assertFalse($this->sender()->send($to, 'alice', self::TOKEN));
        self::assertSame([], $this->sent);
    }

    public function testAMalformedTokenIsNeverSent(): void
    {
        self::assertFalse($this->sender()->send('alice@x.fr', 'alice', "abc\r\nBcc: x"));
        self::assertSame([], $this->sent);
    }
}
