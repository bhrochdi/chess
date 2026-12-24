<?php

declare(strict_types=1);

namespace LeCercle\Tests\Integration\Infra\User;

use LeCercle\Infra\User\PdoGoogleAccounts;
use LeCercle\Infra\User\PdoUserRepository;
use LeCercle\Shared\ConflictException;
use LeCercle\Shared\Role;
use LeCercle\Tests\Integration\DatabaseTestCase;
use LeCercle\User\GoogleIdentity;
use LeCercle\User\User;

final class PdoGoogleAccountsTest extends DatabaseTestCase
{
    private \DateTimeImmutable $now;
    private PdoUserRepository $users;
    private PdoGoogleAccounts $accounts;

    protected function setUp(): void
    {
        parent::setUp();
        $this->now = new \DateTimeImmutable('2026-12-24 12:00:00', new \DateTimeZone('UTC'));
        $this->users = new PdoUserRepository(self::pdo());
        $this->accounts = new PdoGoogleAccounts(self::pdo());
        $this->users->add(User::withGoogle('u000000000001', 'alice', 'alice@gmail.com', Role::User, $this->now));
        $this->users->add(User::registered('u000000000002', 'bob', 'bob@x.fr', 'h', Role::User, $this->now));
    }

    private static function holds(): int
    {
        $stmt = self::pdo()->query('SELECT COUNT(*) FROM google_holds');
        self::assertNotFalse($stmt);

        return (int) $stmt->fetchColumn();
    }

    public function testAnAccountMadeWithGoogleIsReadBack(): void
    {
        self::assertEquals(
            User::withGoogle('u000000000001', 'alice', 'alice@gmail.com', Role::User, $this->now),
            $this->users->find('u000000000001'),
        );
    }

    public function testTheLinkIsFoundFromBothSides(): void
    {
        self::assertNull($this->accounts->userIdOf('123'));
        self::assertFalse($this->accounts->isLinked('u000000000001'));

        $this->accounts->link('u000000000001', '123', $this->now);

        self::assertSame('u000000000001', $this->accounts->userIdOf('123'));
        self::assertTrue($this->accounts->isLinked('u000000000001'));
        self::assertFalse($this->accounts->isLinked('u000000000002'));
    }

    public function testGoogleIdentifiersAreCaseSensitive(): void
    {
        $this->accounts->link('u000000000001', 'abc', $this->now);

        self::assertNull($this->accounts->userIdOf('ABC'));
        $this->accounts->link('u000000000002', 'ABC', $this->now);
        self::assertSame('u000000000002', $this->accounts->userIdOf('ABC'));
    }

    public function testTheBaseRefusesASecondLink(): void
    {
        $this->accounts->link('u000000000001', '123', $this->now);
        foreach ([['u000000000002', '123'], ['u000000000001', '456']] as [$user, $google]) {
            try {
                $this->accounts->link($user, $google, $this->now);
                self::fail("second lien accepté : $user, $google");
            } catch (ConflictException) {
                self::assertSame('u000000000001', $this->accounts->userIdOf('123'));
            }
        }
    }

    public function testDeletingTheAccountErasesTheLink(): void
    {
        $this->accounts->link('u000000000001', '123', $this->now);
        $this->users->delete('u000000000001');

        self::assertNull($this->accounts->userIdOf('123'));
    }

    public function testAHoldKeepsTheIdentityUnderAHashedTokenUntilItIsSpent(): void
    {
        $until = $this->now->modify('+15 minutes');
        $token = $this->accounts->hold(new GoogleIdentity('123', 'ana@gmail.com', true), $this->now, $until);

        self::assertMatchesRegularExpression('/\A[0-9a-f]{48}\z/', $token);
        $stmt = self::pdo()->query('SELECT token_hash FROM google_holds');
        self::assertNotFalse($stmt);
        self::assertSame([hash('sha256', $token)], $stmt->fetchAll(\PDO::FETCH_COLUMN));
        self::assertEquals(new GoogleIdentity('123', 'ana@gmail.com'), $this->accounts->held($token, $until));
        self::assertNull($this->accounts->held($token, $until->modify('+1 millisecond')));
        self::assertNull($this->accounts->held(str_repeat('0', 48), $this->now));

        self::assertTrue($this->accounts->release($token));
        self::assertFalse($this->accounts->release($token));
        self::assertNull($this->accounts->held($token, $this->now));
    }

    public function testANewHoldReplacesTheOneOfTheSameGoogleAndSweepsTheExpired(): void
    {
        $until = $this->now->modify('+15 minutes');
        $first = $this->accounts->hold(new GoogleIdentity('123', 'ana@gmail.com'), $this->now, $until);
        $this->accounts->hold(new GoogleIdentity('456', 'bea@gmail.com'), $this->now, $until);
        $this->accounts->hold(new GoogleIdentity('123', 'ana@gmail.com'), $this->now, $until->modify('+1 hour'));

        self::assertNull($this->accounts->held($first, $this->now));
        self::assertSame(2, self::holds());

        $this->accounts->hold(new GoogleIdentity('789', 'cle@gmail.com'), $until->modify('+1 minute'), $until->modify('+1 hour'));
        self::assertSame(2, self::holds(), 'celle de 456 est échue');
    }
}
