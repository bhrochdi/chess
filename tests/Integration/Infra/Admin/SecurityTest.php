<?php

declare(strict_types=1);

namespace LeCercle\Tests\Integration\Infra\Admin;

use LeCercle\Admin\SecurityService;
use LeCercle\Infra\Admin\PdoAdminJournal;
use LeCercle\Infra\Admin\PdoAudience;
use LeCercle\Infra\Admin\PdoSecurityStore;
use LeCercle\Infra\Db\PdoTransactionRunner;
use LeCercle\Infra\Session\SessionVersions;
use LeCercle\Infra\User\PdoLoginAttempts;
use LeCercle\Infra\User\PdoMembers;
use LeCercle\Infra\User\PdoUserRepository;
use LeCercle\Shared\Access;
use LeCercle\Shared\ConflictException;
use LeCercle\Shared\ForbiddenException;
use LeCercle\Shared\Millis;
use LeCercle\Shared\Role;
use LeCercle\Tests\Integration\DatabaseTestCase;
use LeCercle\Tests\Support\FakeSession;
use LeCercle\Tests\Support\FixedClock;
use LeCercle\Shared\LoginPolicy;
use LeCercle\User\User;

final class SecurityTest extends DatabaseTestCase
{
    private FixedClock $clock;
    private FakeSession $session;
    private SecurityService $security;
    private PdoLoginAttempts $attempts;

    protected function setUp(): void
    {
        parent::setUp();
        $pdo = self::pdo();
        $this->clock = new FixedClock(new \DateTimeImmutable('2026-12-05 09:00:00 UTC'));
        $users = new PdoUserRepository($pdo);
        $users->add(User::registered('u1', 'Alice', 'alice@example.org', 'hash', Role::Admin, $this->clock->now()));
        $users->add(User::registered('u2', 'Bob', 'bob@example.org', 'hash', Role::User, $this->clock->now()));
        $this->session = new FakeSession('u1');
        $this->attempts = new PdoLoginAttempts($pdo);
        $members = new PdoMembers($pdo);
        $this->security = new SecurityService(
            new Access($this->session, $members),
            $members,
            $this->clock,
            new PdoAdminJournal($pdo, $this->clock),
            new PdoTransactionRunner($pdo),
            new PdoSecurityStore($pdo),
            '192.0.2.1',
        );
    }

    private function source(string $ip, int $n = 5): string
    {
        $key = LoginPolicy::addressKey($ip);
        for ($i = 0; $i < $n; ++$i) {
            $this->attempts->record($key, Millis::of($this->clock->now()));
        }

        return $this->security->dashboard()['sources'][0]['source'];
    }

    public function testCountsExcludeIdentifierKeysAndExpire(): void
    {
        $this->source('192.0.2.2');
        $this->attempts->record('id:' . hash('sha256', 'alice'), Millis::of($this->clock->now()));
        $data = $this->security->dashboard();
        self::assertSame(5, $data['failures']);
        self::assertSame(5, $data['recent']);
        self::assertSame(1, $data['distinctSources']);
        $json = json_encode($data, JSON_THROW_ON_ERROR);
        self::assertStringNotContainsString('192.0.2.', $json);
        self::assertStringNotContainsString(LoginPolicy::addressKey('192.0.2.2'), $json);
        $this->clock->advanceMs(LoginPolicy::WINDOW_MS);
        self::assertSame(0, $this->security->dashboard()['recent']);
        $this->clock->advanceMs(PdoLoginAttempts::KEEP_MS);
        self::assertSame([], $this->security->dashboard()['sources']);
    }

    public function testBlockExpiresAndUnblockDoesNotClearFailures(): void
    {
        $source = $this->source('192.0.2.2');
        $key = LoginPolicy::addressKey('192.0.2.2');
        $now = Millis::of($this->clock->now());
        $this->security->changeBlock($source, true);
        self::assertSame(1, $this->security->dashboard()['blocked']);
        self::assertTrue($this->attempts->blocked($key, $now));
        self::assertFalse($this->attempts->blocked($key, $now + 3_600_000));
        $this->security->changeBlock($source, false);
        self::assertFalse($this->attempts->blocked($key, $now));
        self::assertSame(5, $this->attempts->failuresSince($key, $now));
        $stmt = self::pdo()->query('SELECT COUNT(*) FROM admin_log');
        self::assertNotFalse($stmt);
        self::assertSame(2, (int) $stmt->fetchColumn());
    }

    public function testCannotBlockOwnAddress(): void
    {
        $source = $this->source('192.0.2.1');
        $this->expectException(ConflictException::class);
        $this->security->changeBlock($source, true);
    }

    public function testCannotBlockIsolatedFailure(): void
    {
        $source = $this->source('192.0.2.2', 1);
        $this->expectException(ConflictException::class);
        $this->security->changeBlock($source, true);
    }

    public function testDashboardAndMutationsRequireAdmin(): void
    {
        $source = $this->source('192.0.2.2');
        foreach (['u2', null] as $id) {
            $id === null ? $this->session->logOut() : $this->session->logIn($id);
            foreach ([
                fn() => $this->security->dashboard(),
                fn() => $this->security->changeBlock($source, true),
                fn() => $this->security->revoke('u1'),
            ] as $action) {
                try {
                    $action();
                    self::fail('Action non autorisée.');
                } catch (ForbiddenException $e) {
                    self::assertNotSame('', $e->getMessage());
                }
            }
        }
    }

    public function testOnlyTargetSessionsRevoked(): void
    {
        $versions = new SessionVersions(self::pdo());
        $this->security->revoke('u2');
        self::assertSame(1, $versions->current('u2'));
        self::assertSame(0, $versions->current('u1'));
        $this->expectException(ConflictException::class);
        $this->security->revoke('u1');
    }

    public function testAudienceRollsOverAtSevenDays(): void
    {
        $audience = new PdoAudience(self::pdo());
        $audience->countVisit('mobile', $this->clock->now()->modify('-7 days'));
        $audience->countVisit('tablet', $this->clock->now()->modify('-6 days'));
        $audience->countVisit('desktop', $this->clock->now());
        $audience->countVisit('desktop', $this->clock->now());
        self::assertSame(['mobile' => 0, 'tablet' => 1, 'desktop' => 2], $this->security->dashboard()['audience']);
    }
}
