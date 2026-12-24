<?php

declare(strict_types=1);

namespace LeCercle\Tests\Unit\Infra\Session;

use LeCercle\Infra\Session\PhpSession;
use LeCercle\Shared\ForbiddenException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;

/** Chaque test tourne dans son propre processus : la session PHP est globale. */
#[RunTestsInSeparateProcesses]
final class PhpSessionTest extends TestCase
{
    protected function setUp(): void
    {
        $savePath = \dirname(__DIR__, 4) . '/build/phpunit-sessions';
        if (!is_dir($savePath)) {
            mkdir($savePath, 0o777, true);
        }
        ini_set('session.use_cookies', '0');
        ini_set('session.cache_limiter', '');
        ini_set('session.save_path', $savePath);
    }

    public function testReadsTheUserIdWrittenByAuthPhp(): void
    {
        self::assertSame('u42', self::storeThenRead('u42'));
    }

    public function testNoSessionMeansNoUser(): void
    {
        $session = new PhpSession();

        self::assertNull($session->id());
        $this->expectException(ForbiddenException::class);
        $this->expectExceptionMessage('Connexion requise.');
        $session->requireId();
    }

    /** @return iterable<string, array{mixed}> */
    public static function invalidIds(): iterable
    {
        yield 'chaîne vide' => [''];
        yield 'entier' => [42];
        yield 'tableau' => [['x']];
    }

    #[DataProvider('invalidIds')]
    public function testNonStringOrEmptyIdIsNoUser(mixed $stored): void
    {
        self::assertNull(self::storeThenRead($stored));
    }

    public function testRequireIdReturnsTheUser(): void
    {
        self::storeThenRead('u42');

        self::assertSame('u42', (new PhpSession())->requireId());
    }

    public function testLogInRegeneratesTheIdAndStoresTheUser(): void
    {
        session_id('fixe0000');
        (new PhpSession())->logIn('u7');

        self::assertNotSame('fixe0000', session_id());
        self::assertSame(PHP_SESSION_NONE, session_status());
        self::assertSame('u7', (new PhpSession())->id());
    }

    public function testTheCookieIsNotSecureByDefault(): void
    {
        (new PhpSession())->logIn('u7');

        self::assertFalse(session_get_cookie_params()['secure']);
    }

    public function testTheCookieIsSecureWhenAskedFor(): void
    {
        (new PhpSession(secure: true))->logIn('u7');

        $params = session_get_cookie_params();
        self::assertTrue($params['secure']);
        self::assertTrue($params['httponly']);
        self::assertSame('Lax', $params['samesite']);
    }

    public function testLogOutForgetsTheUser(): void
    {
        $session = new PhpSession();
        $session->logIn('u7');
        $session->logOut();

        self::assertNull((new PhpSession())->id());
    }

    /**
     * Une requête partie avec l'ancien cookie, traitée après la connexion : si la lecture envoyait un cookie, il
     * remplacerait dans le navigateur celui de la session qui vient de s'ouvrir.
     */
    public function testReadingNeverSendsACookie(): void
    {
        ini_set('session.use_cookies', '1');
        $_COOKIE[(string) session_name()] = 'disparue00000000000000000';

        self::assertNull((new PhpSession())->id());
        self::assertFalse((bool) ini_get('session.use_cookies'));
    }

    #[DataProvider('activity')]
    public function testAnUnknownSessionLeavesNothingBehind(bool $activity): void
    {
        $savePath = (string) ini_get('session.save_path') . '/inconnue-' . bin2hex(random_bytes(4));
        mkdir($savePath);
        ini_set('session.save_path', $savePath);
        $_COOKIE[(string) session_name()] = 'disparue00000000000000000';

        try {
            $session = new PhpSession(activity: $activity);
            self::assertNull($session->id());
            self::assertNull($session->id(), 'relue dans la même requête');
            self::assertSame(PHP_SESSION_NONE, session_status());
            // Sous Windows, un antivirus qui lit le fichier peut retarder sa suppression d'un instant.
            for ($i = 0; $i < 40 && glob($savePath . '/sess_*') !== []; $i++) {
                usleep(50_000);
            }
            self::assertSame([], glob($savePath . '/sess_*'), 'aucun fichier de session');
        } finally {
            array_map(unlink(...), glob($savePath . '/sess_*') ?: []);
            rmdir($savePath);
        }
    }

    /** @return iterable<string, array{bool}> */
    public static function activity(): iterable
    {
        yield 'relecture automatique' => [false];
        yield 'joueur actif' => [true];
    }

    public function testAMalformedCookieIsNoUser(): void
    {
        foreach (['', '../../etc/passwd', "a b<'\"", str_repeat('x', 5_000), ['tableau']] as $sent) {
            $_COOKIE[(string) session_name()] = $sent;
            self::assertNull((new PhpSession())->id());
        }
    }

    /** La connexion, elle, doit envoyer son cookie, même après une lecture dans la même requête. */
    public function testLogInSendsItsCookieAfterARead(): void
    {
        $_COOKIE[(string) session_name()] = 'disparue00000000000000000';
        $session = new PhpSession();
        self::assertNull($session->id());
        $session->logIn('u7');

        self::assertTrue((bool) ini_get('session.use_cookies'));
        self::assertSame('u7', $session->id());
    }

    /** Écrit la clé comme le fait api/auth.php, puis relit avec PhpSession. */
    private static function storeThenRead(mixed $stored): ?string
    {
        session_start();
        $_SESSION['user_id'] = $stored;
        $sid = session_id();
        session_write_close();
        $_SESSION = [];

        session_id((string) $sid);

        return (new PhpSession())->id();
    }

    public function testIdleAndAbsoluteTimeouts(): void
    {
        $state = ['issued_at' => 100, 'last_activity' => 200];
        self::assertTrue(PhpSession::fresh($state, 1999));
        self::assertFalse(PhpSession::fresh($state, 2000));
        self::assertFalse(PhpSession::fresh(['issued_at' => 100, 'last_activity' => 43290], 43300));
        self::assertFalse(PhpSession::fresh([], 100));
    }

    public function testRevokedSessionLosesAccess(): void
    {
        $session = new PhpSession(version: static fn(string $id): int => 3);
        $session->logIn('u7');
        self::assertSame('u7', $session->id());
        self::assertNull((new PhpSession(version: static fn(string $id): int => 4))->id());
        self::assertNull((new PhpSession(version: static fn(string $id): ?int => null))->id());
    }
}
