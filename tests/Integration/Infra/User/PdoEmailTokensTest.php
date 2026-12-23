<?php

declare(strict_types=1);

namespace LeCercle\Tests\Integration\Infra\User;

use LeCercle\Infra\User\PdoEmailTokens;
use LeCercle\Infra\User\PdoUserRepository;
use LeCercle\Shared\Role;
use LeCercle\Tests\Integration\DatabaseTestCase;
use LeCercle\Tests\Support\FixedClock;
use LeCercle\User\User;

final class PdoEmailTokensTest extends DatabaseTestCase
{
    private FixedClock $clock;
    private PdoEmailTokens $tokens;

    protected function setUp(): void
    {
        parent::setUp();
        $this->clock = new FixedClock(new \DateTimeImmutable('2026-12-10 12:00:00', new \DateTimeZone('UTC')));
        $this->tokens = new PdoEmailTokens(self::pdo(), $this->clock);
        $users = new PdoUserRepository(self::pdo());
        foreach (['u000000000001' => 'alice', 'u000000000002' => 'bob'] as $id => $pseudo) {
            $users->add(User::registered($id, $pseudo, "$pseudo@x.fr", 'h', Role::User, $this->clock->now()));
        }
    }

    private static function storedTokens(): int
    {
        $stmt = self::pdo()->query('SELECT COUNT(*) FROM email_confirmations');
        self::assertNotFalse($stmt);

        return (int) $stmt->fetchColumn();
    }

    private function in(string $interval): \DateTimeImmutable
    {
        return $this->clock->now()->add(new \DateInterval($interval));
    }

    public function testIssueReturnsAnOpaqueTokenWhoseHashAloneIsStored(): void
    {
        $token = $this->tokens->issue('u000000000001', $this->in('P2D'));

        self::assertMatchesRegularExpression('/\A[0-9a-f]{48}\z/', $token);
        $stmt = self::pdo()->query('SELECT token_hash FROM email_confirmations');
        self::assertNotFalse($stmt);
        $stored = $stmt->fetchAll(\PDO::FETCH_COLUMN);
        self::assertSame([hash('sha256', $token)], $stored);
    }

    public function testConsumeGivesTheAccountOnceThenForgetsTheToken(): void
    {
        $token = $this->tokens->issue('u000000000001', $this->in('P2D'));

        self::assertSame('u000000000001', $this->tokens->consume($token, $this->clock->now()));
        self::assertNull($this->tokens->consume($token, $this->clock->now()));
    }

    public function testAnExpiredTokenIsRefusedAndRemoved(): void
    {
        $token = $this->tokens->issue('u000000000001', $this->in('PT1H'));

        self::assertNull($this->tokens->consume($token, $this->in('PT2H')));
        self::assertSame(0, self::storedTokens());
    }

    public function testAnUnknownTokenIsRefused(): void
    {
        self::assertNull($this->tokens->consume(str_repeat('a', 48), $this->clock->now()));
    }

    public function testANewTokenReplacesTheOldOneOfTheSameAccountOnly(): void
    {
        $old = $this->tokens->issue('u000000000001', $this->in('P2D'));
        $other = $this->tokens->issue('u000000000002', $this->in('P2D'));
        $new = $this->tokens->issue('u000000000001', $this->in('P2D'));

        self::assertNull($this->tokens->consume($old, $this->clock->now()));
        self::assertSame('u000000000001', $this->tokens->consume($new, $this->clock->now()));
        self::assertSame('u000000000002', $this->tokens->consume($other, $this->clock->now()));
    }

    public function testIssuingPurgesTheExpiredTokensOfOtherAccounts(): void
    {
        $stale = $this->tokens->issue('u000000000002', $this->in('PT1H'));
        $this->clock->advanceMs(2 * 3_600_000);

        $this->tokens->issue('u000000000001', $this->in('P2D'));

        self::assertNull($this->tokens->consume($stale, $this->in('PT0S')));
        self::assertSame(1, self::storedTokens());
    }

    public function testDeletingTheAccountDeletesItsTokens(): void
    {
        $this->tokens->issue('u000000000001', $this->in('P2D'));
        $resets = new PdoEmailTokens(self::pdo(), $this->clock, PdoEmailTokens::PASSWORD_RESETS);
        $reset = $resets->issue('u000000000001', $this->in('PT1H'));

        (new PdoUserRepository(self::pdo()))->delete('u000000000001');

        self::assertSame(0, self::storedTokens());
        self::assertNull($resets->consume($reset, $this->clock->now()));
    }

    /** Un lien de confirmation ne permet pas de changer le mot de passe, ni l'inverse. */
    public function testPasswordResetsHaveTheirOwnTable(): void
    {
        $resets = new PdoEmailTokens(self::pdo(), $this->clock, PdoEmailTokens::PASSWORD_RESETS);
        $confirmation = $this->tokens->issue('u000000000001', $this->in('P2D'));
        $reset = $resets->issue('u000000000001', $this->in('PT1H'));

        self::assertNull($resets->consume($confirmation, $this->clock->now()));
        self::assertNull($this->tokens->consume($reset, $this->clock->now()));
        self::assertSame('u000000000001', $resets->consume($reset, $this->clock->now()));
        self::assertNull($resets->consume($reset, $this->clock->now()));
        self::assertSame(1, self::storedTokens(), 'la confirmation attend toujours');
    }
}
