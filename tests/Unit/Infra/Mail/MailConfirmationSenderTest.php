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
        self::assertTrue($this->sender()->send('alice@x.fr', 'alice', self::TOKEN, 'fr'));

        self::assertCount(1, $this->sent);
        self::assertSame('alice@x.fr', $this->sent[0]['to']);
        self::assertSame(
            "Bonjour alice,\n\n"
            . "Bienvenue au Cercle ! Pour confirmer ton adresse e-mail et ouvrir les messages privés et les tournois, "
            . "ouvre ce lien (valable 48 heures) :\n\n"
            . 'https://le-cercle.space/?confirmer=' . self::TOKEN . "\n\n"
            . "Si tu n'as pas créé de compte sur https://le-cercle.space, ignore simplement ce message.\n",
            $this->sent[0]['body'],
        );
    }

    public function testAnEnglishPageGetsAnEnglishMessageWhoseLinkOpensTheSiteInEnglish(): void
    {
        self::assertTrue($this->sender()->send('alice@x.fr', 'alice', self::TOKEN, 'en'));

        self::assertSame('Confirm your email address · Le Cercle', base64_decode(substr($this->sent[0]['subject'], 10, -2), true));
        self::assertSame(
            "Hello alice,\n\n"
            . "Welcome to Le Cercle! To confirm your email address and unlock private messages and tournaments, "
            . "follow this link (valid for 48 hours):\n\n"
            . 'https://le-cercle.space/?lang=en&confirmer=' . self::TOKEN . "\n\n"
            . "If you haven’t created an account on https://le-cercle.space, simply ignore this message.\n",
            $this->sent[0]['body'],
        );
    }

    public function testAnUnknownLanguageGetsTheFrenchMessage(): void
    {
        foreach (['', 'de', "en\r\nBcc: x"] as $lang) {
            $this->sender()->send('alice@x.fr', 'alice', self::TOKEN, $lang);
        }

        self::assertCount(3, $this->sent);
        foreach ($this->sent as $mail) {
            self::assertStringStartsWith('Bonjour alice,', $mail['body']);
        }
    }

    public function testTheSubjectIsEncodedForNonAsciiCharacters(): void
    {
        $this->sender()->send('alice@x.fr', 'alice', self::TOKEN, 'fr');

        self::assertMatchesRegularExpression('/\A=\?UTF-8\?B\?[A-Za-z0-9+\/=]+\?=\z/', $this->sent[0]['subject']);
        self::assertSame('Confirme ton adresse e-mail · Le Cercle', base64_decode(substr($this->sent[0]['subject'], 10, -2), true));
    }

    public function testTheSenderIsNoReplyOnTheSiteDomainAndTheMessageIsUtf8Text(): void
    {
        $this->sender('http://localhost:8080')->send('alice@x.fr', 'alice', self::TOKEN, 'fr');

        self::assertStringContainsString('From: Le Cercle <no-reply@localhost>', $this->sent[0]['headers']);
        self::assertStringContainsString('Content-Type: text/plain; charset=UTF-8', $this->sent[0]['headers']);
        self::assertStringContainsString('http://localhost:8080/?confirmer=', $this->sent[0]['body']);
    }

    public function testRefusalByTheMailServiceIsReported(): void
    {
        self::assertFalse($this->sender(ok: false)->send('alice@x.fr', 'alice', self::TOKEN, 'fr'));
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
        self::assertFalse($this->sender()->send($to, 'alice', self::TOKEN, 'fr'));
        self::assertSame([], $this->sent);
    }

    public function testAMalformedTokenIsNeverSent(): void
    {
        self::assertFalse($this->sender()->send('alice@x.fr', 'alice', "abc\r\nBcc: x", 'fr'));
        self::assertSame([], $this->sent);
    }
}
