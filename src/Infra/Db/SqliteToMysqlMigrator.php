<?php

declare(strict_types=1);

namespace LeCercle\Infra\Db;

use InvalidArgumentException;
use PDO;
use PDOStatement;
use RuntimeException;
use Throwable;

/**
 * Copie les données d'une base SQLite complète vers une base MySQL vierge.
 */
final class SqliteToMysqlMigrator
{
    private const BATCH_SIZE = 100;

    /**
     * Tables que les migrations remplissent elles-mêmes (salon « general », contenu de
     * l'académie) : une base neuve n'y est jamais vide. La source en a sa propre copie,
     * peut-être modifiée depuis par l'administration : la cible est vidée puis recopiée.
     */
    private const SEEDED_TABLES = ['rooms', 'academy_lessons', 'academy_steps'];

    public function __construct(
        private readonly PDO $source,
        private readonly PDO $target,
    ) {
        if (Driver::of($source) !== Driver::Sqlite || Driver::of($target) !== Driver::Mysql) {
            throw new InvalidArgumentException('Le transfert requiert une source SQLite et une cible MySQL.');
        }
    }

    /**
     * Crée le schéma MySQL, copie les tables et vérifie les nombres de lignes.
     *
     * @return array<string, int> nombre de lignes copiées par table
     */
    public function migrate(): array
    {
        $latest = MigrationDirectory::latestNumber(Driver::Sqlite->migrationsDirectory());
        $version = (int) self::query($this->source, 'PRAGMA user_version')->fetchColumn();
        if ($version !== $latest) {
            throw new RuntimeException("La base SQLite est au schéma $version ; le schéma attendu est $latest. Visitez le site OVH pour le mettre à jour avant le transfert.");
        }

        $this->assertTargetIsFresh();

        (new Migrator($this->target, Driver::Mysql->migrationsDirectory()))->migrate();

        $sourceTables = $this->sqliteTables();
        $targetTables = $this->mysqlTables();
        $missingTables = array_values(array_diff($sourceTables, $targetTables));
        if ($missingTables !== []) {
            throw new RuntimeException('Tables absentes du schéma MySQL : ' . implode(', ', $missingTables) . '.');
        }

        $this->assertTargetIsFresh();

        foreach ($sourceTables as $table) {
            if ($this->sqliteColumns($table) !== $this->mysqlColumns($table)) {
                throw new RuntimeException("Les colonnes de la table $table diffèrent entre SQLite et MySQL.");
            }
        }

        return $this->copyTables($sourceTables);
    }

    /** Refuse une cible qui contient autre chose que les lignes insérées par les migrations. */
    private function assertTargetIsFresh(): void
    {
        foreach (array_diff($this->mysqlTables(), ['schema_migrations'], self::SEEDED_TABLES) as $table) {
            if ($this->rowCount($this->target, $table) !== 0) {
                throw new RuntimeException("La base MySQL cible contient déjà des données (table $table) ; le transfert est annulé.");
            }
        }
    }

    /**
     * @param list<string> $tables
     *
     * @return array<string, int>
     */
    private function copyTables(array $tables): array
    {
        $this->target->exec('SET FOREIGN_KEY_CHECKS = 0');
        try {
            $this->target->beginTransaction();
            foreach (array_intersect(self::SEEDED_TABLES, $tables) as $table) {
                $this->target->exec('DELETE FROM ' . self::quoteIdentifier($table));
            }
            $counts = [];
            foreach ($tables as $table) {
                $columns = $this->sqliteColumns($table);
                $counts[$table] = $this->copyTable($table, $columns);
                if ($counts[$table] !== $this->rowCount($this->target, $table)) {
                    throw new RuntimeException("Vérification du nombre de lignes échouée pour $table.");
                }
            }
            $this->target->commit();

            return $counts;
        } catch (Throwable $e) {
            if ($this->target->inTransaction()) {
                $this->target->rollBack();
            }
            throw $e;
        } finally {
            $this->target->exec('SET FOREIGN_KEY_CHECKS = 1');
        }
    }

    /**
     * @param list<string> $columns
     */
    private function copyTable(string $table, array $columns): int
    {
        $quotedColumns = implode(', ', array_map(self::quoteIdentifier(...), $columns));
        $select = self::query($this->source, 'SELECT ' . $quotedColumns . ' FROM ' . self::quoteIdentifier($table));
        $copied = 0;
        $batch = [];

        while (($row = $select->fetch(PDO::FETCH_NUM)) !== false) {
            $batch[] = $row;
            if (count($batch) === self::BATCH_SIZE) {
                $this->insertBatch($table, $columns, $batch);
                $copied += count($batch);
                $batch = [];
            }
        }
        if ($batch !== []) {
            $this->insertBatch($table, $columns, $batch);
            $copied += count($batch);
        }

        return $copied;
    }

    /**
     * @param list<string>              $columns
     * @param list<list<mixed>>         $rows
     */
    private function insertBatch(string $table, array $columns, array $rows): void
    {
        $quotedColumns = implode(', ', array_map(self::quoteIdentifier(...), $columns));
        $rowPlaceholder = '(' . implode(', ', array_fill(0, count($columns), '?')) . ')';
        $sql = 'INSERT INTO ' . self::quoteIdentifier($table) . ' (' . $quotedColumns . ') VALUES '
            . implode(', ', array_fill(0, count($rows), $rowPlaceholder));
        $values = array_merge(...$rows);
        $this->target->prepare($sql)->execute($values);
    }

    /**
     * @return list<string>
     */
    private function sqliteTables(): array
    {
        $statement = self::query(
            $this->source,
            "SELECT name FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite\\_%' ESCAPE '\\' AND name != 'schema_migrations' ORDER BY name",
        );

        return array_values(array_map(strval(...), $statement->fetchAll(PDO::FETCH_COLUMN)));
    }

    /**
     * @return list<string>
     */
    private function mysqlTables(): array
    {
        $statement = self::query(
            $this->target,
            "SELECT table_name FROM information_schema.tables WHERE table_schema = DATABASE() AND table_type = 'BASE TABLE' ORDER BY table_name",
        );

        return array_values(array_map(strval(...), $statement->fetchAll(PDO::FETCH_COLUMN)));
    }

    /**
     * @return list<string>
     */
    private function sqliteColumns(string $table): array
    {
        $this->assertIdentifier($table);
        $statement = self::query($this->source, 'PRAGMA table_info(' . self::quoteIdentifier($table) . ')');

        return array_values(array_map(strval(...), $statement->fetchAll(PDO::FETCH_COLUMN, 1)));
    }

    /**
     * @return list<string>
     */
    private function mysqlColumns(string $table): array
    {
        $statement = self::query($this->target, 'SHOW COLUMNS FROM ' . self::quoteIdentifier($table));

        return array_values(array_map(strval(...), $statement->fetchAll(PDO::FETCH_COLUMN)));
    }

    private function rowCount(PDO $pdo, string $table): int
    {
        return (int) self::query($pdo, 'SELECT COUNT(*) FROM ' . self::quoteIdentifier($table))->fetchColumn();
    }

    private static function query(PDO $pdo, string $sql): PDOStatement
    {
        $statement = $pdo->query($sql);
        if ($statement === false) {
            throw new RuntimeException('Requête refusée par la base : ' . $sql);
        }

        return $statement;
    }

    private static function quoteIdentifier(string $identifier): string
    {
        self::assertIdentifier($identifier);

        return '`' . $identifier . '`';
    }

    private static function assertIdentifier(string $identifier): void
    {
        if (preg_match('/\A[A-Za-z0-9_]+\z/', $identifier) !== 1) {
            throw new InvalidArgumentException('Identifiant de table ou de colonne invalide.');
        }
    }
}
