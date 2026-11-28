<?php

declare(strict_types=1);

namespace LeCercle\Tests\Integration\Infra\Db;

use LeCercle\Infra\Db\Driver;
use LeCercle\Infra\Db\Migrator;
use LeCercle\Tests\Integration\DatabaseTestCase;
use LeCercle\Tests\Integration\TestDatabase;
use PDO;
use RuntimeException;

final class MigratorTest extends DatabaseTestCase
{
    private const FIXTURES = __DIR__ . '/fixtures';
    private const TABLE = 'schema_migrations_it';

    protected function setUp(): void
    {
        parent::setUp();
        $pdo = self::pdo();
        foreach (self::fixtureTables() as $table) {
            $pdo->exec("DROP TABLE `$table`");
        }
        $pdo->exec('DROP TABLE IF EXISTS ' . self::TABLE);
    }

    public function testAppliesInOrderThenIsIdempotent(): void
    {
        $migrator = new Migrator(self::pdo(), self::FIXTURES . '/migrations-ok', self::TABLE);

        self::assertSame(['001-create', '002-insert'], $migrator->migrate());
        self::assertSame([], $migrator->migrate());
        self::assertSame([1], self::column('SELECT COUNT(*) FROM it_fixture_a'));
    }

    public function testFailedMigrationIsNotRecordedAndStopsTheRun(): void
    {
        $migrator = new Migrator(self::pdo(), self::FIXTURES . '/migrations-failing', self::TABLE);

        try {
            $migrator->migrate();
            self::fail('La migration 002 aurait dû échouer.');
        } catch (RuntimeException $e) {
            self::assertStringContainsString('Migration 002-broken en échec', $e->getMessage());
            self::assertInstanceOf(\PDOException::class, $e->getPrevious());
        }

        self::assertSame(['001-ok'], self::column('SELECT name FROM ' . self::TABLE . ' ORDER BY name'));
        self::assertNotContains('it_fixture_c', self::fixtureTables());
    }

    public function testRejectsAnInvalidTableName(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new Migrator(self::pdo(), self::FIXTURES . '/migrations-ok', 'migrations; DROP TABLE users');
    }

    public function testCliExitsOneOnFailure(): void
    {
        if (TestDatabase::driver() === Driver::Sqlite) {
            // Le dossier de la base ne peut pas être créé : un fichier ordinaire en tient la place.
            [$code, , $stderr] = self::runCli(['DB_PATH' => __FILE__ . '/base_test.sqlite']);

            self::assertSame(1, $code);
            self::assertStringContainsString('Dossier de la base SQLite impossible à créer', $stderr);

            return;
        }
        [$code, , $stderr] = self::runCli(['DB_PASS' => 'mot-de-passe-faux']);

        self::assertSame(1, $code);
        // Code d'erreur et non texte : le refus survient avant la session, donc
        // dans la langue du serveur (« Accès refusé » avec lc_messages=fr_FR).
        self::assertStringContainsString('[1045]', $stderr);
    }

    public function testMigrateIfBehindAppliesOnceThenOnlyReadsTheSchemaVersion(): void
    {
        if (TestDatabase::driver() !== Driver::Sqlite) {
            $this->expectException(RuntimeException::class);
            (new Migrator(self::pdo(), self::FIXTURES . '/migrations-ok', self::TABLE))->migrateIfBehind();

            return;
        }
        $version = self::column('PRAGMA user_version')[0];
        try {
            self::pdo()->exec('PRAGMA user_version = 0');
            $migrator = new Migrator(self::pdo(), self::FIXTURES . '/migrations-ok', self::TABLE);

            self::assertSame(['001-create', '002-insert'], $migrator->migrateIfBehind());
            self::assertSame([2], self::column('PRAGMA user_version'));
            self::assertFalse(self::pdo()->inTransaction());

            // Numéro à jour : la table de suivi n'est plus lue, une migration effacée n'est pas rejouée.
            self::pdo()->exec('DELETE FROM ' . self::TABLE);
            self::assertSame([], $migrator->migrateIfBehind());
            self::assertSame([1], self::column('SELECT COUNT(*) FROM it_fixture_a'));
        } finally {
            self::pdo()->exec('PRAGMA user_version = ' . (int) $version);
        }
    }

    public function testMigrateIfBehindRollsBackAFailedMigration(): void
    {
        self::requireSqlite('DDL transactionnel');
        $version = self::column('PRAGMA user_version')[0];
        try {
            self::pdo()->exec('PRAGMA user_version = 0');
            $migrator = new Migrator(self::pdo(), self::FIXTURES . '/migrations-failing', self::TABLE);
            try {
                $migrator->migrateIfBehind();
                self::fail('La migration 002 aurait dû échouer.');
            } catch (RuntimeException $e) {
                self::assertStringContainsString('Migration 002-broken en échec', $e->getMessage());
            }

            // Tout est annulé, 001 comprise, et le numéro de schéma n'a pas bougé.
            self::assertFalse(self::pdo()->inTransaction());
            self::assertSame([], self::fixtureTables());
            self::assertSame([0], self::column('PRAGMA user_version'));
        } finally {
            self::pdo()->exec('PRAGMA user_version = ' . (int) $version);
        }
    }

    public function testCliReportsAnUpToDateDatabase(): void
    {
        TestDatabase::pdo();
        [$code, $stdout] = self::runCli([]);

        self::assertSame(0, $code);
        self::assertSame("Base à jour.\n", $stdout);
    }

    /**
     * @param array<string, string> $overrides
     *
     * @return array{int, string, string} code de sortie, sortie standard, sortie d'erreur
     */
    private static function runCli(array $overrides): array
    {
        $config = TestDatabase::config();
        $base = $config->driver === Driver::Sqlite ? ['DB_PATH' => $config->path] : ['DB_NAME' => $config->name];
        $env = array_merge(getenv(), $base, $overrides);
        $process = proc_open(
            [PHP_BINARY, \dirname(__DIR__, 4) . '/bin/migrate.php'],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
            null,
            $env,
        );
        self::assertIsResource($process);
        $stdout = (string) stream_get_contents($pipes[1]);
        $stderr = (string) stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);

        return [proc_close($process), $stdout, $stderr];
    }

    /** @return list<string> tables créées par les migrations de fixtures */
    private static function fixtureTables(): array
    {
        return array_values(array_filter(self::tableNames(), static fn(string $t): bool => str_starts_with($t, 'it_fixture_')));
    }

    /** @return list<mixed> */
    private static function column(string $sql): array
    {
        $statement = self::pdo()->query($sql);
        self::assertNotFalse($statement);

        return array_values($statement->fetchAll(PDO::FETCH_COLUMN));
    }
}
