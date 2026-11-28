<?php

declare(strict_types=1);

// Applique les migrations de sql/migrations : php bin/migrate.php

require __DIR__ . '/../vendor/autoload.php';

use LeCercle\Infra\Db\DbConfig;
use LeCercle\Infra\Db\Migrator;
use LeCercle\Infra\Db\PdoFactory;

try {
    $config = DbConfig::load(getenv(), __DIR__ . '/../api/config.php');
    // sql/migrations (MySQL) ou sql/migrations-sqlite ; sous SQLite, le site migre aussi tout seul.
    $applied = (new Migrator(PdoFactory::create($config), $config->driver->migrationsDirectory()))->migrate();
    foreach ($applied as $name) {
        echo "Appliquée : $name\n";
    }
    if ($applied === []) {
        echo "Base à jour.\n";
    }
} catch (Throwable $e) {
    fwrite(STDERR, $e->getMessage() . "\n");
    exit(1);
}
