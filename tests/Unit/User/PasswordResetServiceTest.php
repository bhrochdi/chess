<?php

declare(strict_types=1);

namespace LeCercle\Tests\Unit\User;

use LeCercle\Shared\Access;
use LeCercle\Shared\ConflictException;
use LeCercle\Shared\ForbiddenException;
use LeCercle\Shared\LoginPolicy;
use LeCercle\Shared\Role;
use LeCercle\Shared\TooManyRequestsException;
use LeCercle\Shared\ValidationException;
use LeCercle\Tests\Support\FixedGameStats;
use LeCercle\Tests\Support\ImmediateTransactionRunner;
use LeCercle\Tests\Support\InMemoryThrottle;
use LeCercle\Tests\Support\PlainPasswordHasher;
use LeCercle\User\AuthService;
use LeCercle\User\PasswordResetService;
use LeCercle\User\User;
use LeCercle\User\UserViews;
use PHPUnit\Framework\Attributes\DataProvider;

/** Mot de passe oublié : même réponse pour tous, lien à usage unique, autres sessions fermées. */
final class PasswordResetServiceTest extends AuthServiceTestCase
{
    private const ADDRESS = '198.51.100.7';

    private PasswordResetService $passwords;

    protected function setUp(): void
    {
        parent::setUp();
        $this->passwords = $this->passwords();
        $this->users->add(User::registered('u1', 'alice', 'alice@x.fr', 'plain:ancien-1', Role::User, $this->clock->now(), true));
    }

    private function passwords(bool $mailEnabled = true): PasswordResetService
    {
        return new PasswordResetService(
            $this->users,
            new PlainPasswordHasher(),
            $this->session,
            $this->clock,
            new ImmediateTransactionRunner(),
            new UserViews(new FixedGameStats()),
            $this->attempts,
            new InMemoryThrottle(),
            $this->emailTokens,
            $this->mailer,
            $mailEnabled,
        );
    }

    /** @return iterable<string, array{string}> */
    public static function identifiers(): iterable
    {
        yield 'pseudo' => ['Alice'];
        yield 'adresse' => [' ALICE@x.fr '];
    }

    #[DataProvider('identifiers')]
    public function testTheLinkGoesToTheStoredAddress(string $identifier): void
    {
        $this->passwords->request($identifier, self::ADDRESS);

        self::assertCount(1, $this->mailer->sent);
        self::assertSame('alice@x.fr', $this->mailer->sent[0]['to']);
        self::assertSame('alice', $this->mailer->sent[0]['pseudo']);
    }

    public function testTheMailFollowsTheLanguageOfThePageThatAsksForIt(): void
    {
        $this->passwords->request('alice', self::ADDRESS, 'en');

        self::assertSame('en', $this->mailer->sent[0]['lang']);
    }

    public function testNothingTellsWhetherTheAccountExists(): void
    {
        $this->users->add(User::guest('g1', 'Invite_1', $this->clock->now()));
        $this->users->add(User::registered('u2', 'bob', 'bob@x.fr', 'plain:secret1', Role::User, $this->clock->now())->withSuspended(true));

        foreach (['inconnu', 'personne@x.fr', 'Invite_1', 'bob'] as $identifier) {
            $this->passwords->request($identifier, self::ADDRESS);
        }

        self::assertSame([], $this->mailer->sent, 'ni inconnu, ni invité, ni compte suspendu ne reçoivent de lien, sans erreur');
    }

    public function testAMailThatCannotBeSentIsNotRevealed(): void
    {
        $this->mailer->deliver = false;

        $this->passwords->request('alice');

        self::assertCount(1, $this->mailer->sent);
    }

    public function testTheLinkChangesThePasswordAndLogsIn(): void
    {
        $this->passwords->request('alice');

        $user = $this->passwords->reset($this->mailer->lastToken(), 'nouveau-1');

        self::assertSame('u1', $user['id']);
        self::assertSame('alice@x.fr', $user['email']);
        self::assertSame('u1', $this->session->id());
        self::assertSame(['u1'], $this->users->passwordChanges, 'les autres sessions sont fermées');
        self::assertSame('u1', $this->auth->login('alice', 'nouveau-1')['id']);
        $this->expectException(ForbiddenException::class);
        $this->expectExceptionMessage(AuthService::BAD_CREDENTIALS);
        $this->auth->login('alice', 'ancien-1');
    }

    public function testTheLinkWorksOnlyOnce(): void
    {
        $this->passwords->request('alice');
        $token = $this->mailer->lastToken();
        $this->passwords->reset($token, 'nouveau-1');

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage(PasswordResetService::INVALID_LINK);
        $this->passwords->reset($token, 'nouveau-2');
    }

    public function testTheLinkExpiresAfterAnHour(): void
    {
        $this->passwords->request('alice');
        $this->clock->advanceMs(3_600_000 + 1);

        $this->assertInvalid($this->mailer->lastToken());
        self::assertSame([], $this->users->passwordChanges);
    }

    public function testANewLinkReplacesTheOldOne(): void
    {
        $this->passwords->request('alice');
        $first = $this->mailer->lastToken();
        $this->passwords->request('alice');

        $this->assertInvalid($first);
        self::assertSame('u1', $this->passwords->reset($this->mailer->lastToken(), 'nouveau-1')['id']);
    }

    /** @return iterable<string, array{string}> */
    public static function badTokens(): iterable
    {
        yield 'vide' => [''];
        yield 'mal formé' => ["' OR '1'='1"];
        yield 'inconnu' => [str_repeat('0', 48)];
    }

    #[DataProvider('badTokens')]
    public function testABadTokenIsRefused(string $token): void
    {
        $this->assertInvalid($token);
        self::assertNull($this->session->id());
    }

    public function testAPasswordTooShortDoesNotSpendTheLink(): void
    {
        $this->passwords->request('alice');
        $token = $this->mailer->lastToken();
        try {
            $this->passwords->reset($token, 'court');
            self::fail('mot de passe trop court accepté');
        } catch (ValidationException $e) {
            self::assertSame('Mot de passe : 6 caractères minimum.', $e->getMessage());
        }

        self::assertSame('u1', $this->passwords->reset($token, 'assez-long')['id']);
    }

    public function testTheLinkAlsoConfirmsThePendingAddress(): void
    {
        $this->users->add(User::registered('u2', 'bob', 'bob@x.fr', 'plain:secret1', Role::User, $this->clock->now()));
        $this->passwords->request('bob');

        $user = $this->passwords->reset($this->mailer->lastToken(), 'nouveau-1');

        self::assertFalse($user['emailPending']);
        self::assertSame('plain:nouveau-1', $this->users->find('u2')?->passwordHash);
    }

    public function testAnAccountSuspendedSinceTheMailKeepsItsPassword(): void
    {
        $this->passwords->request('alice');
        $this->users->save(($this->users->find('u1') ?? throw new \LogicException())->withSuspended(true));

        try {
            $this->passwords->reset($this->mailer->lastToken(), 'nouveau-1');
            self::fail('compte suspendu connecté');
        } catch (ForbiddenException $e) {
            self::assertSame(Access::SUSPENDED, $e->getMessage());
        }
        self::assertNull($this->session->id());
        self::assertSame([], $this->users->passwordChanges);
    }

    public function testResettingUnlocksAnAccountBlockedByFailedLogins(): void
    {
        for ($i = 0; $i < 5; ++$i) {
            $this->attempts->record(LoginPolicy::accountKey('u1'), (int) $this->clock->now()->format('Uv'));
        }
        $this->passwords->request('alice');
        $this->passwords->reset($this->mailer->lastToken(), 'nouveau-1');

        self::assertSame('u1', $this->auth->login('alice', 'nouveau-1')['id']);
    }

    public function testOneAccountReceivesThreeMailsAnHourAtMost(): void
    {
        for ($i = 0; $i < 5; ++$i) {
            $this->passwords->request($i % 2 === 0 ? 'alice' : 'alice@x.fr', "192.0.2.$i");
        }
        self::assertCount(PasswordResetService::MAX_PER_ACCOUNT, $this->mailer->sent, 'sans le dire');

        $this->clock->advanceMs(PasswordResetService::WINDOW_MS + 1);
        $this->passwords->request('alice');
        self::assertCount(PasswordResetService::MAX_PER_ACCOUNT + 1, $this->mailer->sent);
    }

    public function testOneAddressAsksTenTimesAnHourAtMost(): void
    {
        for ($i = 0; $i < PasswordResetService::MAX_PER_ADDRESS; ++$i) {
            $this->passwords->request("inconnu$i", self::ADDRESS);
        }
        $this->passwords->request('inconnu', '192.0.2.1');

        $this->expectException(TooManyRequestsException::class);
        $this->expectExceptionMessage(PasswordResetService::TOO_MANY);
        $this->passwords->request('alice', self::ADDRESS);
    }

    public function testAnAddressBlockedByTheAdministrationAsksForNothing(): void
    {
        $this->attempts->blockedKey = LoginPolicy::addressKey(self::ADDRESS);

        $this->expectException(TooManyRequestsException::class);
        $this->passwords->request('alice', self::ADDRESS);
    }

    public function testAnEmptyIdentifierIsAnInputError(): void
    {
        $this->expectException(ValidationException::class);
        $this->passwords->request('  ');
    }

    public function testASiteWithoutMailSaysSo(): void
    {
        $this->expectException(ConflictException::class);
        $this->expectExceptionMessage(PasswordResetService::NO_MAIL);
        $this->passwords(false)->request('alice');
    }

    private function assertInvalid(string $token): void
    {
        try {
            $this->passwords->reset($token, 'nouveau-1');
            self::fail('lien accepté');
        } catch (ValidationException $e) {
            self::assertSame(PasswordResetService::INVALID_LINK, $e->getMessage());
        }
    }
}
