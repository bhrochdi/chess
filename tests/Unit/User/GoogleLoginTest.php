<?php

declare(strict_types=1);

namespace LeCercle\Tests\Unit\User;

use LeCercle\Shared\ConflictException;
use LeCercle\Shared\ForbiddenException;
use LeCercle\Shared\LoginPolicy;
use LeCercle\Shared\Role;
use LeCercle\Shared\TooManyRequestsException;
use LeCercle\Shared\ValidationException;
use LeCercle\Tests\Support\FixedGameStats;
use LeCercle\Tests\Support\ImmediateTransactionRunner;
use LeCercle\Tests\Support\InMemoryGoogleAccounts;
use LeCercle\Tests\Support\InMemoryThrottle;
use LeCercle\User\AuthService;
use LeCercle\User\GoogleIdentity;
use LeCercle\User\GoogleLogin;
use LeCercle\User\Provider;
use LeCercle\User\User;
use LeCercle\User\UserRepository;
use LeCercle\User\UserViews;
use PHPUnit\Framework\Attributes\DataProvider;

final class GoogleLoginTest extends AuthServiceTestCase
{
    private const ADDRESS = '203.0.113.9';

    private InMemoryGoogleAccounts $accounts;
    private InMemoryThrottle $throttle;
    private GoogleLogin $google;

    protected function setUp(): void
    {
        parent::setUp();
        $this->accounts = new InMemoryGoogleAccounts();
        $this->throttle = new InMemoryThrottle();
        $this->google = $this->login($this->users);
    }

    private function login(UserRepository $users): GoogleLogin
    {
        return new GoogleLogin(
            $users,
            $this->accounts,
            $this->auth,
            $this->session,
            $this->clock,
            new ImmediateTransactionRunner(),
            new UserViews(new FixedGameStats()),
            $this->attempts,
            $this->throttle,
        );
    }

    private function account(string $id, string $email, bool $confirmed = true): User
    {
        $user = User::registered($id, 'joueur_' . $id, $email, 'plain:secret1', Role::User, $this->clock->now(), $confirmed);
        $this->users->add($user);

        return $user;
    }

    private static function gmail(string $id = 'g1', string $email = 'ana@gmail.com'): GoogleIdentity
    {
        return new GoogleIdentity($id, $email, true);
    }

    private function heldToken(GoogleIdentity $identity): string
    {
        $token = $this->google->enter($identity, self::ADDRESS);
        self::assertIsString($token);
        self::assertNull($this->session->id(), 'pas encore connecté');

        return $token;
    }

    public function testANewAddressOnlyNeedsAPseudo(): void
    {
        $this->account('u1', 'premier@x.fr');
        $token = $this->heldToken(self::gmail(email: 'Ana@Gmail.com'));
        self::assertSame(['email' => 'ana@gmail.com', 'exists' => false], $this->google->pending($token));

        $view = $this->google->signUp($token, ' ana ', self::ADDRESS);

        self::assertSame(['ana', 'ana@gmail.com', 'google', 'user', false], [$view['pseudo'], $view['email'], $view['provider'], $view['role'], $view['emailPending']]);
        self::assertSame($view['id'], $this->session->id());
        $user = $this->users->find((string) $view['id']);
        self::assertNotNull($user);
        self::assertSame([Provider::Google, null], [$user->provider, $user->passwordHash]);
        self::assertSame(['g1' => $user->id], $this->accounts->links);
        self::assertSame([], $this->mailer->sent, 'Google a déjà vérifié cette adresse');
    }

    public function testTheNextTimeGoogleIsEnough(): void
    {
        $view = $this->google->signUp($this->heldToken(self::gmail()), 'ana');
        $this->session->logOut();

        // Même identifiant, adresse changée chez Google depuis : c'est l'identifiant qui compte.
        self::assertNull($this->google->enter(self::gmail(email: 'ana.nouvelle@gmail.com')));
        self::assertSame($view['id'], $this->session->id());
    }

    public function testTheFirstAccountOfTheSiteIsItsAdministrator(): void
    {
        self::assertSame('admin', $this->google->signUp($this->heldToken(self::gmail()), 'ana')['role']);
    }

    public function testAConfirmedAccountIsLinkedAtOnce(): void
    {
        $this->account('u1', 'ana@gmail.com');

        self::assertNull($this->google->enter(self::gmail()));
        self::assertSame('u1', $this->session->id());
        self::assertSame(['g1' => 'u1'], $this->accounts->links);
    }

    /** @return iterable<string, array{string, bool, bool}> adresse, confirmée au club, boîte tenue par Google */
    public static function doubtfulAccounts(): iterable
    {
        yield 'adresse jamais confirmée : quelqu’un d’autre a pu l’inscrire' => ['ana@gmail.com', false, true];
        yield 'boîte d’un autre fournisseur : elle a pu changer de mains' => ['ana@x.fr', true, false];
    }

    #[DataProvider('doubtfulAccounts')]
    public function testADoubtfulAccountAsksForItsPasswordOnce(string $email, bool $confirmed, bool $ownsMailbox): void
    {
        $this->account('u1', $email, $confirmed);
        $identity = new GoogleIdentity('g1', $email, $ownsMailbox);
        $token = $this->heldToken($identity);
        self::assertSame(['email' => $email, 'exists' => true], $this->google->pending($token));
        self::assertSame([], $this->accounts->links);

        $view = $this->google->linkWithPassword($token, 'secret1', self::ADDRESS);

        self::assertSame(['u1', false], [$view['id'], $view['emailPending']]);
        self::assertSame(['g1' => 'u1'], $this->accounts->links);
        $this->session->logOut();
        self::assertNull($this->google->enter($identity));
        self::assertSame('u1', $this->session->id());
    }

    public function testAWrongPasswordLinksNothingAndCountsAsAFailedLogin(): void
    {
        $this->account('u1', 'ana@gmail.com', false);
        $token = $this->heldToken(self::gmail());
        for ($i = 0; $i < 5; $i++) {
            try {
                $this->google->linkWithPassword($token, 'mauvais', self::ADDRESS);
                self::fail('mot de passe accepté');
            } catch (ForbiddenException $e) {
                self::assertSame(AuthService::BAD_CREDENTIALS, $e->getMessage());
            }
        }
        self::assertSame([], $this->accounts->links);
        self::assertNull($this->session->id());

        $this->expectException(TooManyRequestsException::class);
        $this->google->linkWithPassword($token, 'secret1', self::ADDRESS);
    }

    public function testAnAccentDoesNotMakeTwoAddressesTheSame(): void
    {
        // MySQL tient « ana » et « aná » pour égaux : la recherche peut rendre le compte d'un autre.
        $users = $this->createStub(UserRepository::class);
        $users->method('findByLogin')->willReturn(User::registered('u1', 'autre', 'aná@gmail.com', 'plain:x', Role::User, $this->clock->now(), true));

        self::assertIsString($this->login($users)->enter(self::gmail()));
        self::assertSame([], $this->accounts->links);
        self::assertNull($this->session->id());
    }

    public function testAnAccountHasOneGoogleOnly(): void
    {
        $this->account('u1', 'ana@gmail.com');
        $this->accounts->links = ['g0' => 'u1'];

        $this->expectExceptionObject(new ConflictException(GoogleLogin::OTHER_GOOGLE));
        $this->google->enter(self::gmail());
    }

    public function testASuspendedAccountStaysOutside(): void
    {
        $this->users->add($this->account('u1', 'ana@gmail.com')->withSuspended(true));

        $this->expectException(ForbiddenException::class);
        try {
            $this->google->enter(self::gmail());
        } finally {
            self::assertNull($this->session->id());
            self::assertSame([], $this->accounts->links);
        }
    }

    public function testABlockedConnectionStaysOutside(): void
    {
        $this->attempts->blockedKey = LoginPolicy::addressKey(self::ADDRESS);

        $this->expectExceptionObject(new TooManyRequestsException(AuthService::ADDRESS_BLOCKED));
        $this->google->enter(self::gmail(), self::ADDRESS);
    }

    public function testATakenPseudoDoesNotSpendTheToken(): void
    {
        $this->account('u1', 'premier@x.fr');
        $token = $this->heldToken(self::gmail());
        try {
            $this->google->signUp($token, 'joueur_u1');
            self::fail('pseudo pris accepté');
        } catch (ConflictException $e) {
            self::assertSame('Ce pseudo est déjà pris.', $e->getMessage());
        }

        self::assertSame('ana', $this->google->signUp($token, 'ana')['pseudo']);
    }

    public function testTheTokenServesOnce(): void
    {
        $token = $this->heldToken(self::gmail());
        $this->google->signUp($token, 'ana');

        $this->expectExceptionObject(new ValidationException(GoogleLogin::EXPIRED));
        $this->google->signUp($token, 'ana2');
    }

    public function testTheTokenLastsFifteenMinutes(): void
    {
        $token = $this->heldToken(self::gmail());
        $this->clock->advanceMs(15 * 60_000);
        self::assertSame('ana@gmail.com', $this->google->pending($token)['email']);
        $this->clock->advanceMs(1);

        $this->expectExceptionObject(new ValidationException(GoogleLogin::EXPIRED));
        $this->google->signUp($token, 'ana');
    }

    public function testAnythingElseThanATokenIsRefused(): void
    {
        $this->expectExceptionObject(new ValidationException(GoogleLogin::EXPIRED));
        $this->google->pending('pas-un-jeton');
    }

    public function testSignUpsShareTheLimitOfRegistrations(): void
    {
        for ($i = 0; $i < AuthService::MAX_REGISTRATIONS_PER_ADDRESS; $i++) {
            $this->throttle->allow('register:' . self::ADDRESS, 1000, AuthService::ACCOUNTS_WINDOW_MS, (int) $this->clock->now()->format('Uv'));
        }

        $this->expectExceptionObject(new TooManyRequestsException(AuthService::TOO_MANY_REGISTRATIONS));
        $this->google->signUp($this->heldToken(self::gmail()), 'ana', self::ADDRESS);
    }
}
