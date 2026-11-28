<?php

declare(strict_types=1);

namespace LeCercle\Tests\Integration;

use LeCercle\Infra\Db\Driver;
use PDO;
use PHPUnit\Framework\TestCase;

/**
 * Base des tests qui touchent la base (MySQL, ou SQLite avec DB_DRIVER=sqlite) :
 * toutes les lignes sont effacées avant chaque test (sauf les tables de suivi
 * des migrations).
 */
abstract class DatabaseTestCase extends TestCase
{
    protected static function pdo(): PDO
    {
        return TestDatabase::pdo();
    }

    /** Pour un test qui vérifie un comportement propre à MySQL (verrou de ligne, NOWAIT…). */
    protected static function requireMysql(string $why): void
    {
        if (TestDatabase::driver() !== Driver::Mysql) {
            self::markTestSkipped("Propre à MySQL : $why");
        }
    }

    /** Pour un test qui vérifie un comportement propre à SQLite. */
    protected static function requireSqlite(string $why): void
    {
        if (TestDatabase::driver() !== Driver::Sqlite) {
            self::markTestSkipped("Propre à SQLite : $why");
        }
    }

    /** @return list<string> tables de la base de test, quel que soit le moteur */
    protected static function tableNames(): array
    {
        $stmt = self::pdo()->query(TestDatabase::driver() === Driver::Sqlite
            ? "SELECT name FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite\\_%' ESCAPE '\\'"
            : "SELECT table_name FROM information_schema.tables
               WHERE table_schema = DATABASE() AND table_type = 'BASE TABLE'", );
        self::assertNotFalse($stmt);

        return array_values(array_map(strval(...), $stmt->fetchAll(PDO::FETCH_COLUMN)));
    }

    /** @return list<string> colonnes d'une table, quel que soit le moteur */
    protected static function columnNames(string $table): array
    {
        $sqlite = TestDatabase::driver() === Driver::Sqlite;
        $stmt = self::pdo()->prepare($sqlite
            ? 'SELECT name FROM pragma_table_info(?)'
            : 'SELECT column_name FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = ? ORDER BY ordinal_position');
        $stmt->execute([$table]);

        return array_values(array_map(strval(...), $stmt->fetchAll(PDO::FETCH_COLUMN)));
    }

    /** Clés étrangères suspendues pendant $work (vidage ou suppression de tables). */
    protected static function withoutForeignKeys(\Closure $work): void
    {
        $sqlite = TestDatabase::driver() === Driver::Sqlite;
        self::pdo()->exec($sqlite ? 'PRAGMA foreign_keys = OFF' : 'SET FOREIGN_KEY_CHECKS = 0');
        try {
            $work();
        } finally {
            self::pdo()->exec($sqlite ? 'PRAGMA foreign_keys = ON' : 'SET FOREIGN_KEY_CHECKS = 1');
        }
    }

    protected function setUp(): void
    {
        self::withoutForeignKeys(static function (): void {
            foreach (self::tableNames() as $table) {
                if (!str_starts_with($table, 'schema_migrations')) {
                    self::pdo()->exec("DELETE FROM `$table`");
                }
            }
        });
    }
}
