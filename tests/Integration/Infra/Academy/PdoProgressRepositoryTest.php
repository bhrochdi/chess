<?php

declare(strict_types=1);

namespace LeCercle\Tests\Integration\Infra\Academy;

use LeCercle\Academy\Progress;
use LeCercle\Infra\Academy\PdoProgressRepository;
use LeCercle\Infra\User\PdoUserRepository;
use LeCercle\Tests\Integration\DatabaseTestCase;

final class PdoProgressRepositoryTest extends DatabaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $insertUser = self::pdo()->prepare(
            'INSERT INTO users (id, pseudo, email, provider, role, pass_hash, banned, created_at)
             VALUES (?, ?, ?, ?, ?, NULL, 0, ?)',
        );
        foreach (['alice', 'bob'] as $id) {
            $insertUser->execute([$id, $id, $id . '@x.fr', 'local', 'user', 1794477601500]);
        }
    }

    private function repo(): PdoProgressRepository
    {
        return new PdoProgressRepository(self::pdo());
    }

    private static function at(string $time): \DateTimeImmutable
    {
        return new \DateTimeImmutable("2026-12-03 $time", new \DateTimeZone('UTC'));
    }

    public function testSaveFindRoundTrip(): void
    {
        $p = new Progress('alice', 'piege-de-legal', 3, 2, 1, self::at('10:00:00.123'), self::at('10:05:00.456'), self::at('10:06:00.789'));
        $this->repo()->save($p);

        self::assertEquals($p, $this->repo()->find('alice', 'piege-de-legal'));
        self::assertNull($this->repo()->find('alice', 'autre'));
        self::assertNull($this->repo()->find('bob', 'piege-de-legal'));
    }

    public function testSaveUpdatesExistingRow(): void
    {
        $repo = $this->repo();
        $repo->save(Progress::start('alice', 'lecon', self::at('10:00:00.000')));
        $later = Progress::start('alice', 'lecon', self::at('10:00:00.000'))->wrong(self::at('10:01:00.000'))->unlockNext(1, self::at('10:02:00.000'));
        $repo->save($later);

        self::assertEquals($later, $repo->find('alice', 'lecon'));
        self::assertCount(1, $repo->forUser('alice'));
    }

    public function testForUserListsOnlyThatUser(): void
    {
        $repo = $this->repo();
        $repo->save(Progress::start('alice', 'a', self::at('10:00:00.000')));
        $repo->save(Progress::start('alice', 'b', self::at('10:00:00.000')));
        $repo->save(Progress::start('bob', 'a', self::at('10:00:00.000')));

        $ids = array_map(static fn(Progress $p): string => $p->lessonId, $repo->forUser('alice'));
        sort($ids);
        self::assertSame(['a', 'b'], $ids);
    }

    public function testRowsGoWithTheUser(): void
    {
        $this->repo()->save(Progress::start('alice', 'a', self::at('10:00:00.000')));
        (new PdoUserRepository(self::pdo()))->delete('alice');

        self::assertSame([], $this->repo()->forUser('alice'));
    }
}
