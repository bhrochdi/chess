<?php

declare(strict_types=1);

namespace LeCercle\Tests\Integration\Infra;

use LeCercle\Infra\Admin\PdoAdminJournal;
use LeCercle\Infra\Db\DbConfig;
use LeCercle\Infra\Db\Driver;
use LeCercle\Infra\Db\MigrationDirectory;
use LeCercle\Infra\Db\PdoThrottle;
use LeCercle\Infra\Db\PdoTransactionRunner;
use LeCercle\Infra\Db\SqlitePdo;
use LeCercle\Infra\Infrastructure;
use LeCercle\Infra\Session\PhpSession;
use LeCercle\Infra\SystemClock;
use LeCercle\Infra\User\PdoMembers;
use LeCercle\Tests\Integration\TestDatabase;
use PHPUnit\Framework\Attributes\BackupGlobals;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[BackupGlobals(false)]
final class InfrastructureTest extends TestCase
{
    private const VARIABLES = ['DB_HOST', 'DB_DRIVER'];

    /** @var array<string, string|false> */
    private array $saved = [];

    protected function setUp(): void
    {
        foreach (self::VARIABLES as $name) {
            $this->saved[$name] = getenv($name);
        }
    }

    protected function tearDown(): void
    {
        foreach ($this->saved as $name => $value) {
            putenv($value === false ? $name : "$name=$value");
        }
    }

    public function testSqliteFirstConnectionCreatesTheSchema(): void
    {
        $path = sys_get_temp_dir() . '/le_cercle_infra_' . bin2hex(random_bytes(4)) . '/base.sqlite';
        try {
            $pdo = (new Infrastructure(static fn() => DbConfig::sqlite($path)))->pdo();

            self::assertInstanceOf(SqlitePdo::class, $pdo);
            $version = $pdo->query('PRAGMA user_version');
            self::assertNotFalse($version);
            self::assertSame(MigrationDirectory::latestNumber(Driver::Sqlite->migrationsDirectory()), (int) $version->fetchColumn());
            $room = $pdo->query("SELECT name FROM rooms WHERE id = 'general'");
            self::assertNotFalse($room);
            self::assertSame('Général', $room->fetchColumn());

            // Connexion suivante : schéma à jour, rien n'est rejoué.
            $again = (new Infrastructure(static fn() => DbConfig::sqlite($path)))->pdo();
            $count = $again->query('SELECT COUNT(*) FROM schema_migrations');
            self::assertNotFalse($count);
            self::assertSame(\count(MigrationDirectory::load(Driver::Sqlite->migrationsDirectory())), (int) $count->fetchColumn());
        } finally {
            unset($pdo, $again);
            @unlink($path);
            @rmdir(\dirname($path));
        }
    }

    public function testBuildsEachServiceOnceAndLazily(): void
    {
        $infra = new Infrastructure(static fn() => TestDatabase::config());

        self::assertSame($infra->pdo(), $infra->pdo());
        self::assertInstanceOf(SystemClock::class, $infra->clock());
        self::assertSame($infra->clock(), $infra->clock());
        self::assertInstanceOf(PhpSession::class, $infra->session());
        self::assertInstanceOf(PdoTransactionRunner::class, $infra->transactions());
        self::assertSame($infra->transactions(), $infra->transactions());
    }

    public function testBuildsSharedContracts(): void
    {
        $infra = new Infrastructure(static fn() => TestDatabase::config());

        self::assertInstanceOf(PdoMembers::class, $infra->members());
        self::assertSame($infra->members(), $infra->members());
        self::assertNull($infra->access()->viewer());
        self::assertSame($infra->access(), $infra->access());
        self::assertInstanceOf(PdoAdminJournal::class, $infra->adminJournal());
        self::assertSame($infra->adminJournal(), $infra->adminJournal());
        self::assertInstanceOf(PdoThrottle::class, $infra->throttle());
        self::assertSame($infra->throttle(), $infra->throttle());
    }

    public function testMissingConfigurationFailsOnFirstPdoNotOnConstruction(): void
    {
        putenv('DB_HOST');
        putenv('DB_DRIVER');
        $infra = Infrastructure::fromGlobals('/nonexistent');

        $this->expectException(RuntimeException::class);
        $infra->pdo();
    }
}
