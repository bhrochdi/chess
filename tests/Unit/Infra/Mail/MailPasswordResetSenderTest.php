<?php

declare(strict_types=1);

namespace LeCercle\Tests\Unit\Infra\Mail;

use LeCercle\Infra\Mail\MailPasswordResetSender;
use LeCercle\Infra\Mail\SiteMail;
use LeCercle\Infra\Pages\SiteUrl;
use PHPUnit\Framework\TestCase;

final class MailPasswordResetSenderTest extends TestCase
{
    private const TOKEN = '0123456789abcdef0123456789abcdef0123456789abcdef';

    /** @var list<array{to: string, subject: string, body: string}> */
    private array $sent = [];

    private function sender(): MailPasswordResetSender
    {
        return new MailPasswordResetSender(new SiteMail(new SiteUrl('https://le-cercle.space'), function (string $to, string $subject, string $body, string $headers): bool {
            $this->sent[] = compact('to', 'subject', 'body');

            return true;
        }));
    }

    public function testTheTokenTravelsInTheFragmentOfTheLink(): void
    {
        self::assertTrue($this->sender()->send('alice@x.fr', 'alice', self::TOKEN));

        self::assertSame('alice@x.fr', $this->sent[0]['to']);
        self::assertSame('Choisis un nouveau mot de passe · Le Cercle', base64_decode(substr($this->sent[0]['subject'], 10, -2), true));
        self::assertStringContainsString('Bonjour alice,', $this->sent[0]['body']);
        self::assertStringContainsString("\nhttps://le-cercle.space/#/mot-de-passe/" . self::TOKEN . "\n", $this->sent[0]['body']);
        self::assertStringContainsString('une heure', $this->sent[0]['body']);
    }

    public function testAMalformedTokenOrAddressIsNeverSent(): void
    {
        self::assertFalse($this->sender()->send('alice@x.fr', 'alice', "abc\r\nBcc: x"));
        self::assertFalse($this->sender()->send('a,victime@y.fr', 'alice', self::TOKEN));
        self::assertSame([], $this->sent);
    }
}
