<?php

declare(strict_types=1);

namespace LeCercle\Tests\Integration;

use LeCercle\Infra\Db\DbConfig;
use LeCercle\Infra\Db\Driver;
use LeCercle\Infra\Db\Migrator;
use LeCercle\Infra\Db\PdoFactory;
use PDO;
use RuntimeException;

/**
 * Accès à la base des tests d'intégration. Refuse toute base dont le nom ne se
 * termine pas par « _test » : les tests vident les tables.
 *
 * MySQL par défaut (DB_HOST…, base DB_TEST_NAME ou le_cercle_test). Avec
 * DB_DRIVER=sqlite, fichier DB_PATH ou, à défaut, le_cercle_test.sqlite dans
 * le dossier temporaire, recréé au premier accès de chaque exécution.
 */
final class TestDatabase
{
    private static ?PDO $pdo = null;

    public static function driver(): Driver
    {
        return getenv('DB_DRIVER') === Driver::Sqlite->value ? Driver::Sqlite : Driver::Mysql;
    }

    public static function config(): DbConfig
    {
        if (self::driver() === Driver::Sqlite) {
            $path = getenv('DB_PATH') ?: sys_get_temp_dir() . '/le_cercle_test.sqlite';
            if (preg_match('/_test\.sqlite\z/', $path) !== 1) {
                throw new RuntimeException("Base de test refusée « $path » : le fichier doit se terminer par _test.sqlite.");
            }

            return DbConfig::sqlite($path);
        }

        $config = DbConfig::fromEnvironment(getenv());
        if ($config === null) {
            throw new RuntimeException('DB_HOST non défini : lancer les tests d\'intégration via Docker, ou avec DB_DRIVER=sqlite.');
        }

        $name = getenv('DB_TEST_NAME') ?: 'le_cercle_test';
        if (preg_match('/\A[A-Za-z0-9_]+_test\z/', $name) !== 1) {
            throw new RuntimeException("Base de test refusée « $name » : le nom doit se terminer par _test.");
        }

        return $config->withName($name);
    }

    public static function pdo(): PDO
    {
        if (self::$pdo === null) {
            $config = self::config();
            if ($config->driver === Driver::Sqlite) {
                // Schéma toujours neuf : un fichier laissé par une exécution précédente est remplacé.
                foreach (['', '-journal'] as $suffix) {
                    if (is_file($config->path . $suffix)) {
                        unlink($config->path . $suffix);
                    }
                }
            }
            $pdo = PdoFactory::create($config);
            (new Migrator($pdo, $config->driver->migrationsDirectory()))->migrate();
            self::$pdo = $pdo;
        }

        return self::$pdo;
    }
}
