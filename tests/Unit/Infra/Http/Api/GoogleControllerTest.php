<?php

declare(strict_types=1);

namespace LeCercle\Tests\Unit\Infra\Http\Api;

use LeCercle\Infra\Http\Api\GoogleController;
use LeCercle\Infra\User\GoogleClient;
use LeCercle\Shared\Access;
use LeCercle\Shared\Role;
use LeCercle\Tests\Support\FakeSession;
use LeCercle\Tests\Support\FixedClock;
use LeCercle\Tests\Support\FixedGameStats;
use LeCercle\Tests\Support\ImmediateTransactionRunner;
use LeCercle\Tests\Support\InMemoryEmailTokens;
use LeCercle\Tests\Support\InMemoryGoogleAccounts;
use LeCercle\Tests\Support\InMemoryLoginAttempts;
use LeCercle\Tests\Support\InMemoryThrottle;
use LeCercle\Tests\Support\InMemoryUserRepository;
use LeCercle\Tests\Support\PlainPasswordHasher;
use LeCercle\Tests\Support\RecordingConfirmationMailer;
use LeCercle\Tests\Support\UserRepositoryMembers;
use LeCercle\User\AuthService;
use LeCercle\User\GoogleLogin;
use LeCercle\User\User;
use LeCercle\User\UserViews;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Aller et retour de api/google.php, Google remplacé par une réponse écrite d'avance. */
final class GoogleControllerTest extends TestCase
{
    private const ADDRESS = '203.0.113.9';

    private InMemoryUserRepository $users;
    private InMemoryGoogleAccounts $accounts;
    private InMemoryThrottle $throttle;
    private FakeSession $session;
    private FixedClock $clock;
    private GoogleLogin $login;

    /** @var list<string> */
    private array $log = [];

    /** Ce que Google répond à l'échange du code ; le nonce est celui de l'aller. */
    private string $answer = '';

    protected function setUp(): void
    {
        $this->users = new InMemoryUserRepository();
        $this->accounts = new InMemoryGoogleAccounts();
        $this->throttle = new InMemoryThrottle();
        $this->session = new FakeSession();
        $this->clock = new FixedClock(new \DateTimeImmutable('2026-12-24 12:00:00', new \DateTimeZone('UTC')));
        $views = new UserViews(new FixedGameStats());
        $attempts = new InMemoryLoginAttempts();
        $access = new Access($this->session, new UserRepositoryMembers($this->users));
        $auth = new AuthService($this->users, new PlainPasswordHasher(), $this->session, $access, $this->clock, new ImmediateTransactionRunner(), $views, $attempts, $this->throttle, new InMemoryEmailTokens(), new RecordingConfirmationMailer());
        $this->login = new GoogleLogin($this->users, $this->accounts, $auth, $this->session, $this->clock, new ImmediateTransactionRunner(), $views, $attempts, $this->throttle);
    }

    private function controller(bool $configured = true): GoogleController
    {
        $client = new GoogleClient('client-1', 'secret-1', 'https://le-cercle.space/api/google.php', $this->clock, fn(): string => $this->answer);

        return new GoogleController($configured ? $client : null, fn(): GoogleLogin => $this->login, $this->throttle, $this->clock, self::ADDRESS, function (string $line): void {
            $this->log[] = $line;
        });
    }

    /**
     * L'aller, puis le retour de ce même navigateur.
     *
     * @param array<string, string> $query
     * @return array{string, string}
     */
    private function roundTrip(array $query = ['code' => 'code-1'], string $lang = 'fr', string $email = 'ana@gmail.com'): array
    {
        [$url, $cookie] = $this->controller()->handle(['debut' => '1', 'lang' => $lang], null);
        parse_str((string) parse_url($url, PHP_URL_QUERY), $sent);
        self::assertIsString($sent['state']);
        $claims = ['iss' => 'accounts.google.com', 'aud' => 'client-1', 'sub' => 'g1', 'nonce' => $sent['nonce'], 'exp' => $this->clock->now()->getTimestamp() + 60, 'email' => $email, 'email_verified' => true];
        $this->answer = json_encode(['id_token' => 'x.' . GoogleClient::base64Url(json_encode($claims, JSON_THROW_ON_ERROR)) . '.y'], JSON_THROW_ON_ERROR);

        return $this->controller()->handle(['state' => $sent['state']] + $query, $cookie);
    }

    private function account(bool $suspended = false): void
    {
        $this->users->add(User::registered('u1', 'ana', 'ana@gmail.com', 'plain:x', Role::User, $this->clock->now(), true)->withSuspended($suspended));
    }

    public function testTheStartKeepsItsSecretsInTheCookieOnly(): void
    {
        [$url, $cookie] = $this->controller()->handle(['debut' => '1', 'lang' => 'en'], null);

        self::assertMatchesRegularExpression('/\A[0-9a-f]{32}\.[0-9a-f]{32}\.[0-9a-f]{64}\.en\z/', $cookie);
        [$state, $nonce, $verifier] = explode('.', $cookie);
        self::assertStringStartsWith('https://accounts.google.com/', $url);
        self::assertStringContainsString("&state=$state&nonce=$nonce&", $url);
        self::assertStringContainsString('&hl=en', $url);
        self::assertStringNotContainsString($verifier, $url);
        self::assertNotSame($cookie, $this->controller()->handle(['debut' => '1'], null)[1], 'secrets tirés à chaque aller');
    }

    public function testAKnownAccountComesBackLoggedIn(): void
    {
        $this->account();

        self::assertSame(['/#/google/ok', ''], $this->roundTrip());
        self::assertSame('u1', $this->session->id());
        self::assertSame([], $this->log);
    }

    public function testANewAddressComesBackWithAToken(): void
    {
        [$location, $cookie] = $this->roundTrip(lang: 'en');

        self::assertMatchesRegularExpression('~\A/\?lang=en#/google/[0-9a-f]{48}\z~', $location);
        self::assertSame('', $cookie, 'le cookie ne sert qu’une fois');
        self::assertSame('ana@gmail.com', $this->login->pending(substr($location, -48))['email']);
        self::assertNull($this->session->id());
    }

    public function testASuspendedAccountIsToldSo(): void
    {
        $this->account(suspended: true);

        self::assertSame('/#/google/suspendu', $this->roundTrip()[0]);
        self::assertNull($this->session->id());
    }

    public function testAnAccountLinkedToAnotherGoogleIsToldSo(): void
    {
        $this->account();
        $this->accounts->links = ['g0' => 'u1'];

        self::assertSame('/#/google/autre', $this->roundTrip()[0]);
        self::assertNull($this->session->id());
    }

    public function testTheVisitorMayGiveUp(): void
    {
        self::assertSame('/#/google/annule', $this->roundTrip(['error' => 'access_denied'])[0]);
        self::assertSame('/#/google/echec', $this->roundTrip(['error' => 'server_error'])[0]);
        self::assertSame([], $this->log);
    }

    /** @return iterable<string, array{array<string, mixed>, mixed}> */
    public static function foreignReturns(): iterable
    {
        $cookie = str_repeat('a', 32) . '.' . str_repeat('b', 32) . '.' . str_repeat('c', 64) . '.fr';
        yield 'sans cookie' => [['state' => str_repeat('a', 32), 'code' => 'c'], null];
        yield 'état d’un autre navigateur' => [['state' => str_repeat('d', 32), 'code' => 'c'], $cookie];
        yield 'sans état' => [['code' => 'c'], $cookie];
        yield 'état en tableau' => [['state' => ['x'], 'code' => 'c'], $cookie];
        yield 'cookie en tableau' => [['state' => str_repeat('a', 32), 'code' => 'c'], ['x']];
        yield 'cookie mal formé' => [['state' => '', 'code' => 'c'], '...fr'];
        yield 'rien' => [[], null];
    }

    /** @param array<string, mixed> $query */
    #[DataProvider('foreignReturns')]
    public function testAReturnThatThisBrowserDidNotStartIsRefused(array $query, mixed $cookie): void
    {
        $this->account();

        self::assertSame(['/#/google/echec', ''], $this->controller()->handle($query, $cookie));
        self::assertNull($this->session->id());
    }

    public function testARefusalOfGoogleIsLoggedWithoutTheCode(): void
    {
        $this->roundTrip();
        [, $cookie] = $this->controller()->handle(['debut' => '1'], null);
        $this->answer = '{"error":"invalid_grant"}';

        self::assertSame('/#/google/echec', $this->controller()->handle(['state' => substr($cookie, 0, 32), 'code' => 'code-secret'], $cookie)[0]);
        self::assertSame(['RuntimeException: Google a refusé le code : invalid_grant'], $this->log);
    }

    public function testWithoutKeysNothingLeavesForGoogle(): void
    {
        self::assertSame(['/#/google/echec', ''], $this->controller(false)->handle(['debut' => '1'], null));
    }

    public function testRoundTripsAreLimitedByAddress(): void
    {
        $this->account();
        for ($i = 0; $i < GoogleController::MAX_PER_ADDRESS; $i++) {
            $this->throttle->allow('google:' . self::ADDRESS, 1000, 3_600_000, (int) $this->clock->now()->format('Uv'));
        }

        self::assertSame('/#/google/echec', $this->roundTrip()[0]);
        self::assertNull($this->session->id());
    }
}
