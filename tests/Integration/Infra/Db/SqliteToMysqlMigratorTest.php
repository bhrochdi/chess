<?php

declare(strict_types=1);

namespace LeCercle\Tests\Integration\Infra\Db;

use LeCercle\Infra\Db\Driver;
use LeCercle\Infra\Db\MigrationDirectory;
use LeCercle\Infra\Db\Migrator;
use LeCercle\Infra\Db\SqlitePdo;
use LeCercle\Infra\Db\SqliteToMysqlMigrator;
use LeCercle\Tests\Integration\DatabaseTestCase;
use RuntimeException;

final class SqliteToMysqlMigratorTest extends DatabaseTestCase
{
    public function testCopiesRowsFromCurrentSqliteSchema(): void
    {
        self::requireMysql('transfert SQLite vers MySQL');
        $source = self::source();
        $source->exec(
            "INSERT INTO users (id, pseudo, provider, role, banned, created_at)
             VALUES ('migrate-test', 'migrationTest', 'local', 'user', 0, 1700000000)",
        );

        $counts = (new SqliteToMysqlMigrator($source, self::pdo()))->migrate();

        self::assertSame(1, $counts['users']);
        $statement = self::pdo()->query("SELECT pseudo FROM users WHERE id = 'migrate-test'");
        self::assertNotFalse($statement);
        self::assertSame('migrationTest', $statement->fetchColumn());
    }

    public function testRefusesNonEmptyMysqlTarget(): void
    {
        self::requireMysql('transfert SQLite vers MySQL');
        self::pdo()->exec(
            "INSERT INTO users (id, pseudo, provider, role, banned, created_at)
             VALUES ('existing-test', 'existingTest', 'local', 'user', 0, 1700000000)",
        );

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('La base MySQL cible contient déjà des données');
        (new SqliteToMysqlMigrator(self::source(), self::pdo()))->migrate();
    }

    public function testReplacesRowsSeededByMigrationsInAFreshTarget(): void
    {
        self::requireMysql('transfert SQLite vers MySQL');
        // Base neuve : le setUp a vidé les tables, on remet ce que les migrations y insèrent.
        self::withoutForeignKeys(static function (): void {
            foreach (MigrationDirectory::load(Driver::Mysql->migrationsDirectory()) as $migration) {
                foreach ($migration->statements as $statement) {
                    if (preg_match('/^\s*INSERT\s+(?:IGNORE\s+)?INTO\s+`?(rooms|academy_\w+)`?/im', $statement) === 1) {
                        self::pdo()->exec($statement);
                    }
                }
            }
        });
        self::assertSame(1, (int) self::value(self::pdo(), 'SELECT COUNT(*) FROM rooms'));
        $source = self::source();
        $source->exec("UPDATE rooms SET description = 'Modifiée sur OVH' WHERE id = 'general'");

        $counts = (new SqliteToMysqlMigrator($source, self::pdo()))->migrate();

        self::assertSame((int) self::value($source, 'SELECT COUNT(*) FROM academy_steps'), $counts['academy_steps']);
        self::assertSame(1, $counts['rooms']);
        self::assertSame('Modifiée sur OVH', self::value(self::pdo(), "SELECT description FROM rooms WHERE id = 'general'"));
    }

    private static function value(\PDO $pdo, string $sql): mixed
    {
        $statement = $pdo->query($sql);
        self::assertNotFalse($statement);

        return $statement->fetchColumn();
    }

    private static function source(): SqlitePdo
    {
        $source = new SqlitePdo(':memory:');
        (new Migrator($source, Driver::Sqlite->migrationsDirectory()))->migrateIfBehind();

        return $source;
    }
}
