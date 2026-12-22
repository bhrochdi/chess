<?php

declare(strict_types=1);

namespace LeCercle\Tests\Integration\Infra\Puzzle;

use LeCercle\Infra\Puzzle\PdoSolveRepository;
use LeCercle\Infra\User\PdoUserRepository;
use LeCercle\Shared\Role;
use LeCercle\Tests\Integration\DatabaseTestCase;
use LeCercle\User\User;

final class PdoSolveRepositoryTest extends DatabaseTestCase
{
    private function repo(): PdoSolveRepository
    {
        $users = new PdoUserRepository(self::pdo());
        $now = new \DateTimeImmutable('2026-12-22 10:00:00', new \DateTimeZone('UTC'));
        $users->add(User::registered('u000000000001', 'alice', 'a@x.fr', 'h', Role::User, $now));
        $users->add(User::registered('u000000000002', 'bob', 'b@x.fr', 'h', Role::User, $now));

        return new PdoSolveRepository(self::pdo());
    }

    public function testRecordsEachDayOnceAndListsNewestFirst(): void
    {
        $repo = $this->repo();
        $at = new \DateTimeImmutable('2026-12-22 10:00:00', new \DateTimeZone('UTC'));

        $repo->record('u000000000001', '2026-12-20', $at);
        $repo->record('u000000000001', '2026-12-22', $at);
        $repo->record('u000000000001', '2026-12-22', $at->modify('+1 hour'));
        $repo->record('u000000000002', '2026-12-21', $at);

        self::assertSame(['2026-12-22', '2026-12-20'], $repo->days('u000000000001', 10));
        self::assertSame(['2026-12-22'], $repo->days('u000000000001', 1));
        self::assertSame(['2026-12-21'], $repo->days('u000000000002', 10));
        self::assertSame([], $repo->days('u000000000001', 0));
    }

    public function testSolvesDisappearWithTheAccount(): void
    {
        $repo = $this->repo();
        $repo->record('u000000000001', '2026-12-22', new \DateTimeImmutable('2026-12-22 10:00:00', new \DateTimeZone('UTC')));

        (new PdoUserRepository(self::pdo()))->delete('u000000000001');

        self::assertSame([], $repo->days('u000000000001', 10));
    }
}
