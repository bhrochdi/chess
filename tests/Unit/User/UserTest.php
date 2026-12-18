<?php

declare(strict_types=1);

namespace LeCercle\Tests\Unit\User;

use LeCercle\Shared\Role;
use LeCercle\User\Elo;
use LeCercle\User\Provider;
use LeCercle\User\User;
use PHPUnit\Framework\TestCase;

final class UserTest extends TestCase
{
    private \DateTimeImmutable $t0;

    protected function setUp(): void
    {
        $this->t0 = new \DateTimeImmutable('2026-11-12 10:00:00');
    }

    public function testRegistered(): void
    {
        $u = User::registered('u1', 'alice', 'a@x.fr', 'h', Role::User, $this->t0);
        self::assertSame(Provider::Local, $u->provider);
        self::assertFalse($u->suspended);
        self::assertTrue($u->canLogInWithPassword());
        self::assertSame($this->t0, $u->createdAt);
        self::assertNull($u->lastSeenAt);
        self::assertSame(Elo::DEFAULT_RATING, $u->rating);
        self::assertNull($u->bio);
        self::assertNull($u->avatarUrl);
    }

    public function testGuest(): void
    {
        $u = User::guest('u2', 'Invite_ab12cd34', $this->t0);
        self::assertSame(Provider::Guest, $u->provider);
        self::assertSame(Role::User, $u->role);
        self::assertNull($u->email);
        self::assertNull($u->passwordHash);
        self::assertFalse($u->canLogInWithPassword());
    }

    public function testLocalWithoutHashCannotLogIn(): void
    {
        $u = new User('u3', 'bob', 'b@x.fr', Provider::Local, Role::User, null, false, $this->t0);
        self::assertFalse($u->canLogInWithPassword());
    }

    public function testWithersReturnCopies(): void
    {
        $u = User::registered('u1', 'alice', 'a@x.fr', 'h', Role::User, $this->t0);
        self::assertSame(Role::Admin, $u->withRole(Role::Admin)->role);
        self::assertSame(Role::User, $u->role);
        self::assertTrue($u->withSuspended(true)->suspended);
        self::assertFalse($u->suspended);
        self::assertSame('h2', $u->withPasswordHash('h2')->passwordHash);
        self::assertSame('h', $u->passwordHash);
    }

    public function testARegisteredAccountMustConfirmItsAddressUnlessToldOtherwise(): void
    {
        $pending = User::registered('u1', 'alice', 'a@x.fr', 'h', Role::User, $this->t0);
        self::assertTrue($pending->needsEmailConfirmation());
        self::assertNull($pending->emailConfirmedAt);

        $confirmed = User::registered('u1', 'alice', 'a@x.fr', 'h', Role::User, $this->t0, true);
        self::assertFalse($confirmed->needsEmailConfirmation());
        self::assertEquals($this->t0, $confirmed->emailConfirmedAt);
        self::assertFalse(User::guest('u2', 'Invite_ab12cd34', $this->t0)->needsEmailConfirmation());
    }

    public function testTheConfirmationSurvivesTheOtherWithers(): void
    {
        $u = User::registered('u1', 'alice', 'a@x.fr', 'h', Role::User, $this->t0)->withEmailConfirmed($this->t0);

        foreach ([$u->withRole(Role::Admin), $u->withSuspended(true), $u->withPasswordHash('h2')] as $copy) {
            self::assertEquals($this->t0, $copy->emailConfirmedAt);
        }
        self::assertTrue(User::registered('u1', 'alice', 'a@x.fr', 'h', Role::User, $this->t0)->needsEmailConfirmation(), 'copie, pas modification');
    }

    /** Non-régression : un autre champ modifié ne doit ni réinitialiser le classement, ni effacer bio/avatar. */
    public function testRatingAndProfileSurviveTheOtherWithers(): void
    {
        $u = User::registered('u1', 'alice', 'a@x.fr', 'h', Role::User, $this->t0)
            ->withRating(1450)
            ->withProfile('Joueuse du dimanche', 'https://example.com/a.png');

        foreach ([$u->withRole(Role::Admin), $u->withSuspended(true), $u->withPasswordHash('h2'), $u->withEmailConfirmed($this->t0), $u->withIdentity('alicia', 'alicia@x.fr')] as $copy) {
            self::assertSame(1450, $copy->rating);
            self::assertSame('Joueuse du dimanche', $copy->bio);
            self::assertSame('https://example.com/a.png', $copy->avatarUrl);
        }
    }

    public function testWithRatingAndWithProfile(): void
    {
        $u = User::registered('u1', 'alice', 'a@x.fr', 'h', Role::User, $this->t0);
        self::assertSame(1600, $u->withRating(1600)->rating);
        self::assertSame(Elo::DEFAULT_RATING, $u->rating);

        $withProfile = $u->withProfile('bio', 'https://example.com/x.png');
        self::assertSame('bio', $withProfile->bio);
        self::assertSame('https://example.com/x.png', $withProfile->avatarUrl);
        self::assertNull($u->bio);

        self::assertSame(['alicia', 'alicia@x.fr'], [$u->withIdentity('alicia', 'alicia@x.fr')->pseudo, $u->withIdentity('alicia', 'alicia@x.fr')->email]);
    }
}
