<?php

declare(strict_types=1);

// Copie les données SQLite locales vers une base MySQL distante neuve.

require __DIR__ . '/../vendor/autoload.php';

use LeCercle\Infra\Db\DbConfig;
use LeCercle\Infra\Db\Driver;
use LeCercle\Infra\Db\PdoFactory;
use LeCercle\Infra\Db\SqliteToMysqlMigrator;

$options = [];
foreach (array_slice($argv, 1) as $argument) {
    if (preg_match('/\A--(source|target-config)=(.+)\z/', $argument, $match) !== 1) {
        fwrite(STDERR, "Usage : php bin/migrate-sqlite-to-mysql.php --source=CHEMIN.sqlite --target-config=CHEMIN.php\n");
        exit(2);
    }
    $options[$match[1]] = $match[2];
}

if (!isset($options['source'], $options['target-config']) || !is_file($options['source']) || !is_file($options['target-config'])) {
    fwrite(STDERR, "Usage : php bin/migrate-sqlite-to-mysql.php --source=CHEMIN.sqlite --target-config=CHEMIN.php\n");
    exit(2);
}

try {
    $targetConfig = DbConfig::fromFile($options['target-config']);
    if ($targetConfig->driver !== Driver::Mysql) {
        throw new RuntimeException('La configuration cible doit utiliser MySQL.');
    }

    fwrite(STDOUT, "Ce transfert crée le schéma et copie les données vers une base MySQL vide.\n");
    fwrite(STDOUT, "Tapez TRANSFERER pour continuer : ");
    $confirmation = trim((string) fgets(STDIN));
    if ($confirmation !== 'TRANSFERER') {
        fwrite(STDOUT, "Transfert annulé.\n");
        exit(1);
    }

    $counts = (new SqliteToMysqlMigrator(
        PdoFactory::create(DbConfig::sqlite($options['source'])),
        PdoFactory::create($targetConfig),
    ))->migrate();

    $total = array_sum($counts);
    fwrite(STDOUT, "Transfert terminé : $total ligne(s) dans " . count($counts) . " table(s).\n");
    foreach ($counts as $table => $count) {
        fwrite(STDOUT, "  $table : $count\n");
    }
} catch (Throwable $e) {
    fwrite(STDERR, $e->getMessage() . "\n");
    exit(1);
}
