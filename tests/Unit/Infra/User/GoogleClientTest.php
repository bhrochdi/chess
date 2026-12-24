<?php

declare(strict_types=1);

namespace LeCercle\Tests\Unit\Infra\User;

use LeCercle\Infra\User\GoogleClient;
use LeCercle\Tests\Support\FixedClock;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class GoogleClientTest extends TestCase
{
    private const RETURN = 'https://le-cercle.space/api/google.php';

    /** @var array{string, array<string, string>}|null */
    private ?array $sent = null;

    private function client(string $answer = ''): GoogleClient
    {
        $clock = new FixedClock(new \DateTimeImmutable('2026-12-24 12:00:00', new \DateTimeZone('UTC')));

        return new GoogleClient('client-1', 'secret-1', self::RETURN, $clock, function (string $url, array $fields) use ($answer): string {
            $this->sent = [$url, $fields];

            return $answer;
        });
    }

    /** @param array<string, mixed> $changes */
    private static function answer(array $changes = []): string
    {
        $claims = array_merge([
            'iss' => 'https://accounts.google.com', 'aud' => 'client-1', 'sub' => '1234567890', 'nonce' => 'n1',
            'exp' => (new \DateTimeImmutable('2026-12-24 13:00:00', new \DateTimeZone('UTC')))->getTimestamp(),
            'email' => 'ana@gmail.com', 'email_verified' => true,
        ], $changes);
        $part = static fn(array $data): string => GoogleClient::base64Url(json_encode($data, JSON_THROW_ON_ERROR));

        return json_encode(['id_token' => $part(['alg' => 'RS256']) . '.' . $part($claims) . '.signature'], JSON_THROW_ON_ERROR);
    }

    public function testTheAddressSentToGoogle(): void
    {
        $url = $this->client()->authorizationUrl('s1', 'n1', 'verificateur', 'en');

        self::assertStringStartsWith('https://accounts.google.com/o/oauth2/v2/auth?', $url);
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
        self::assertSame([
            'client_id' => 'client-1', 'redirect_uri' => self::RETURN, 'response_type' => 'code', 'scope' => 'openid email',
            'state' => 's1', 'nonce' => 'n1',
            'code_challenge' => GoogleClient::base64Url(hash('sha256', 'verificateur', true)), 'code_challenge_method' => 'S256',
            'prompt' => 'select_account', 'hl' => 'en',
        ], $query);
        self::assertStringNotContainsString('secret-1', $url);
        self::assertStringNotContainsString('verificateur', $url);
    }

    /** Vecteur de la RFC 7636, annexe B. */
    public function testTheChallengeFollowsTheStandard(): void
    {
        self::assertStringContainsString(
            '&code_challenge=E9Melhoa2OwvFrEMTJguCHaoeK1t8URWbuGJSstw-cM&',
            $this->client()->authorizationUrl('s', 'n', 'dBjftJeZ4CVP-mB92K27uhbUJU1p1r_wW1gFWFOEjXk', 'fr'),
        );
    }

    public function testTheCodeIsExchangedForTheIdentity(): void
    {
        $identity = $this->client(self::answer())->identity('code-1', 'n1', 'v1');

        self::assertSame(['1234567890', 'ana@gmail.com', true], [$identity->id, $identity->email, $identity->ownsMailbox]);
        self::assertSame(['https://oauth2.googleapis.com/token', [
            'client_id' => 'client-1', 'client_secret' => 'secret-1', 'code' => 'code-1', 'code_verifier' => 'v1',
            'grant_type' => 'authorization_code', 'redirect_uri' => self::RETURN,
        ]], $this->sent);
    }

    /** @return iterable<string, array{array<string, mixed>, bool}> */
    public static function mailboxes(): iterable
    {
        yield 'Gmail' => [['email' => 'Ana@GMAIL.com'], true];
        yield 'organisation chez Google' => [['email' => 'ana@club.fr', 'hd' => 'club.fr'], true];
        yield 'autre fournisseur' => [['email' => 'ana@club.fr'], false];
        yield 'domaine qui imite Gmail' => [['email' => 'ana@faux-gmail.com'], false];
        yield 'organisation vide' => [['email' => 'ana@club.fr', 'hd' => ''], false];
    }

    /** @param array<string, mixed> $claims */
    #[DataProvider('mailboxes')]
    public function testGoogleOwnsOnlyItsOwnMailboxes(array $claims, bool $expected): void
    {
        self::assertSame($expected, $this->client(self::answer($claims))->identity('c', 'n1', 'v')->ownsMailbox);
    }

    /** @return iterable<string, array{array<string, mixed>, string}> */
    public static function badTokens(): iterable
    {
        yield 'émetteur' => [['iss' => 'https://accounts.example.com'], 'émetteur'];
        yield 'jeton d’un autre site' => [['aud' => 'client-2'], 'destinataire'];
        yield 'plusieurs destinataires' => [['aud' => ['client-1', 'client-2']], 'destinataire'];
        yield 'échu' => [['exp' => 1_600_000_000], 'échéance'];
        yield 'sans échéance' => [['exp' => null], 'échéance'];
        yield 'rejoué' => [['nonce' => 'n2'], 'demande d’origine'];
        yield 'sans demande' => [['nonce' => null], 'demande d’origine'];
        yield 'sans identifiant' => [['sub' => ''], 'identifiant'];
        yield 'adresse non vérifiée' => [['email_verified' => false], 'adresse non vérifiée'];
        yield 'adresse absente' => [['email' => null], 'adresse non vérifiée'];
    }

    /** @param array<string, mixed> $claims */
    #[DataProvider('badTokens')]
    public function testATokenNotMeantForUsIsRefused(array $claims, string $fault): void
    {
        $this->expectExceptionObject(new \RuntimeException('Jeton de Google refusé : ' . $fault));
        $this->client(self::answer($claims))->identity('c', 'n1', 'v');
    }

    /** @return iterable<string, array{string, string}> */
    public static function badAnswers(): iterable
    {
        yield 'code refusé' => ['{"error":"invalid_grant","error_description":"Bad Request"}', 'Google a refusé le code : invalid_grant'];
        yield 'page HTML' => ['<html>', 'Google a refusé le code : réponse illisible'];
        yield 'jeton illisible' => ['{"id_token":"abc"}', 'Jeton de Google illisible.'];
    }

    #[DataProvider('badAnswers')]
    public function testTheReasonOfARefusalIsLoggable(string $answer, string $message): void
    {
        $this->expectExceptionObject(new \RuntimeException($message));
        $this->client($answer)->identity('c', 'n1', 'v');
    }
}
