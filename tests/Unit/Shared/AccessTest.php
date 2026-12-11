<?php

declare(strict_types=1);

namespace LeCercle\Tests\Unit\Shared;

use LeCercle\Shared\Access;
use LeCercle\Shared\ForbiddenException;
use LeCercle\Shared\Member;
use LeCercle\Shared\Role;
use LeCercle\Tests\Support\FakeSession;
use LeCercle\Tests\Support\InMemoryMembers;
use LeCercle\Tests\Support\MemberFactory;
use PHPUnit\Framework\TestCase;

final class AccessTest extends TestCase
{
    private function access(?string $sessionId, Member ...$members): Access
    {
        return new Access(new FakeSession($sessionId), new InMemoryMembers(...$members));
    }

    public function testViewerIsNullWithoutSession(): void
    {
        self::assertNull($this->access(null, MemberFactory::user())->viewer());
    }

    public function testViewerIsNullWhenSessionNamesADeletedUser(): void
    {
        $access = $this->access('u0000000000ff', MemberFactory::user());

        self::assertNull($access->viewer());
        $this->expectException(ForbiddenException::class);
        $this->expectExceptionMessage('Connexion requise.');
        $access->member();
    }

    public function testMemberReturnsTheLoggedInMember(): void
    {
        $access = $this->access('u000000000001', MemberFactory::user());

        self::assertSame('alice', $access->member()->pseudo);
    }

    public function testConfirmedMemberRefusesAnAddressStillToConfirm(): void
    {
        $pending = $this->access('u000000000004', MemberFactory::pending());

        self::assertSame('dave', $pending->member()->pseudo, 'member() reste permis : lire, jouer, discuter au salon');
        $this->expectException(ForbiddenException::class);
        $this->expectExceptionMessage(Access::EMAIL_PENDING);
        $pending->confirmedMember();
    }

    public function testConfirmedMemberAcceptsConfirmedAccountsAndGuests(): void
    {
        self::assertSame('alice', $this->access('u000000000001', MemberFactory::user())->confirmedMember()->pseudo);
        self::assertTrue($this->access('u000000000003', MemberFactory::guest())->confirmedMember()->guest);
    }

    public function testConfirmedMemberKeepsTheOtherRefusals(): void
    {
        $this->expectException(ForbiddenException::class);
        $this->expectExceptionMessage(Access::SUSPENDED);
        $this->access('u000000000002', MemberFactory::suspended())->confirmedMember();
    }

    public function testSuspendedMemberIsRefused(): void
    {
        $access = $this->access('u000000000002', MemberFactory::suspended());

        self::assertSame('bob', $access->viewer()?->pseudo);
        $this->expectException(ForbiddenException::class);
        $this->expectExceptionMessage('Compte suspendu par l’administration.');
        $access->member();
    }

    public function testAdminRequiresTheAdminRole(): void
    {
        $user = $this->access('u000000000001', MemberFactory::user());
        try {
            $user->admin();
            self::fail('ForbiddenException attendue');
        } catch (ForbiddenException $e) {
            self::assertSame('Action réservée aux administrateurs.', $e->getMessage());
        }

        $admin = $this->access('u000000000009', MemberFactory::admin());
        self::assertSame('u000000000009', $admin->admin()->id);
    }

    public function testSuspendedAdminIsRefused(): void
    {
        $access = $this->access('u9', new Member('u9', 'root', Role::Admin, true, false));

        $this->expectException(ForbiddenException::class);
        $this->expectExceptionMessage('Compte suspendu par l’administration.');
        $access->admin();
    }
}
