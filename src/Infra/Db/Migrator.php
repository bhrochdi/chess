<?php

declare(strict_types=1);

namespace LeCercle\Infra\Db;

use InvalidArgumentException;
use PDO;
use PDOException;
use RuntimeException;

/**
 * Applique dans l'ordre les migrations pas encore enregistrées. Le DDL MySQL
 * valide implicitement : aucune transaction n'est ouverte, une migration en
 * échec n'est pas enregistrée et arrête l'exécution.
 */
final class Migrator
{
    public function __construct(
        private readonly PDO $pdo,
        private readonly string $directory,
        private readonly string $table = 'schema_migrations',
    ) {
        if (preg_match('/\A[a-z_]{1,64}\z/', $table) !== 1) {
            throw new InvalidArgumentException("Nom de table de migrations invalide : $table");
        }
    }

    /**
     * @return list<string> noms des migrations appliquées par cet appel
     */
    public function migrate(): array
    {
        $migrations = MigrationDirectory::load($this->directory);
        $this->pdo->exec(match (Driver::of($this->pdo)) {
            Driver::Mysql => "CREATE TABLE IF NOT EXISTS `$this->table` (
                name VARCHAR(190) NOT NULL PRIMARY KEY,
                applied_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
            Driver::Sqlite => "CREATE TABLE IF NOT EXISTS `$this->table` (
                name TEXT NOT NULL PRIMARY KEY,
                applied_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
            )",
        });
        $done = $this->pdo->query("SELECT name FROM `$this->table`");
        $done = $done === false ? [] : $done->fetchAll(PDO::FETCH_COLUMN);
        $record = $this->pdo->prepare("INSERT INTO `$this->table` (name) VALUES (:name)");

        $applied = [];
        foreach ($migrations as $migration) {
            if (\in_array($migration->name, $done, true)) {
                continue;
            }
            try {
                foreach ($migration->statements as $statement) {
                    $this->pdo->exec($statement);
                }
            } catch (PDOException $e) {
                throw new RuntimeException("Migration $migration->name en échec : {$e->getMessage()}", 0, $e);
            }
            $record->execute(['name' => $migration->name]);
            $applied[] = $migration->name;
        }

        return $applied;
    }

    /**
     * SQLite seulement : applique les migrations manquantes si le numéro de
     * schéma du fichier (PRAGMA user_version, lu sans toucher aux tables) est
     * en retard sur le dossier. Appelé à chaque connexion, il remplace
     * bin/migrate.php là où l'on ne peut pas lancer de commande (mutualisé
     * sans SSH). Le DDL de SQLite est transactionnel : une migration en échec
     * ne laisse rien derrière elle, et deux requêtes simultanées ne migrent
     * qu'une fois.
     *
     * @return list<string> noms des migrations appliquées par cet appel
     */
    public function migrateIfBehind(): array
    {
        if (Driver::of($this->pdo) !== Driver::Sqlite) {
            throw new RuntimeException('Mise à niveau automatique réservée à SQLite : lancer php bin/migrate.php.');
        }
        $latest = MigrationDirectory::latestNumber($this->directory);
        if ($this->schemaVersion() >= $latest) {
            return [];
        }

        $this->pdo->beginTransaction();
        try {
            // Une requête concurrente a pu migrer pendant l'attente du verrou. Après
            // bin/migrate.php, rien n'est à appliquer : seul le numéro est posé.
            $applied = $this->schemaVersion() >= $latest ? [] : $this->migrate();
            $this->pdo->exec('PRAGMA user_version = ' . $latest);
            $this->pdo->commit();
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        return $applied;
    }

    private function schemaVersion(): int
    {
        $stmt = $this->pdo->query('PRAGMA user_version');

        return $stmt === false ? 0 : (int) $stmt->fetchColumn();
    }
}
