<?php

declare(strict_types=1);

/*
 * Prépare Le Cercle pour un hébergement mutualisé OVH (sans SSH).
 *
 *   php deploy/ovh/package.php              installation complète
 *   php deploy/ovh/package.php --depuis=503 mise à jour : migrations après 503
 *
 * Produit, dans build/ (ignoré par git) :
 *   build/ovh/           à envoyer par FTP dans le dossier racine du site ;
 *   build/ovh-base.sql   MySQL seulement : à importer dans phpMyAdmin (jamais
 *                        envoyé par FTP). Sous SQLite, rien à importer : le
 *                        site crée et met à niveau sa base tout seul.
 *
 * Le paquet ne contient aucun identifiant : api/config.php se crée à partir de
 * deploy/ovh/config.ovh.example.php (SQLite par défaut). Un api/config.php
 * déjà placé dans build/ovh/ est conservé d'une construction à l'autre.
 */

use LeCercle\Infra\Db\MigrationDirectory;
use LeCercle\Infra\Db\PdoFactory;

$root = dirname(__DIR__, 2);
require $root . '/vendor/autoload.php';

$since = null;
foreach (array_slice($argv, 1) as $arg) {
    if (preg_match('/\A--depuis=(\d{3})\z/', $arg, $m) === 1) {
        $since = $m[1];
    } else {
        fwrite(STDERR, "Option inconnue : $arg\nusage : php deploy/ovh/package.php [--depuis=NNN]\n");
        exit(2);
    }
}

$out = $root . '/build/ovh';
$configFile = $out . '/api/config.php';
$keptConfig = is_file($configFile) ? file_get_contents($configFile) : null;

removeTree($out);
mkdir($out, 0o755, true);

// Code servi ou chargé par PHP. Les config*.php locaux (identifiants WampServer) ne partent jamais.
copyTree($root . '/public', $out . '/public');
copyTree($root . '/api', $out . '/api', static fn(string $name): bool => preg_match('/\Aconfig.*\.php\z/i', $name) !== 1);
copyTree($root . '/src', $out . '/src');
copyTree($root . '/sql', $out . '/sql');
copyTree($root . '/bin', $out . '/bin');
copyTree($root . '/content/blog', $out . '/content/blog');
copyTree($root . '/content/share', $out . '/content/share');
copy($root . '/LICENSE', $out . '/LICENSE');

copy(__DIR__ . '/.htaccess', $out . '/.htaccess');
copy(__DIR__ . '/.ovhconfig', $out . '/.ovhconfig');
copy(__DIR__ . '/public.htaccess', $out . '/public/.htaccess');

if ($keptConfig !== null && $keptConfig !== false) {
    file_put_contents($configFile, $keptConfig);
}

// Autoloader seul : aucune dépendance Composer à l'exécution.
copy($root . '/composer.json', $out . '/composer.json');
copy($root . '/composer.lock', $out . '/composer.lock');
passthru('composer install --no-dev --optimize-autoloader --no-interaction --no-progress --working-dir=' . escapeshellarg($out), $status);
unlink($out . '/composer.json');
unlink($out . '/composer.lock');
if ($status !== 0) {
    fwrite(STDERR, "composer install a échoué.\n");
    exit(1);
}

// Script SQL : le travail de bin/migrate.php, pour phpMyAdmin.
$sql = [
    '-- Le Cercle : ' . ($since === null ? 'installation complète' : "migrations après $since"),
    '-- Généré par deploy/ovh/package.php le ' . gmdate('Y-m-d H:i') . ' UTC. À importer dans phpMyAdmin.',
    '',
    "SET NAMES utf8mb4;",
    "SET time_zone = '+00:00';",
    "SET sql_mode = '" . PdoFactory::SQL_MODE . "';",
    '',
    'CREATE TABLE IF NOT EXISTS `schema_migrations` (
    name VARCHAR(190) NOT NULL PRIMARY KEY,
    applied_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;',
];
$names = [];
foreach (MigrationDirectory::load($root . '/sql/migrations') as $migration) {
    if ($since !== null && strcmp(substr($migration->name, 0, 3), $since) <= 0) {
        continue;
    }
    $sql[] = '';
    $sql[] = "-- $migration->name";
    foreach ($migration->statements as $statement) {
        $sql[] = $statement . ';';
    }
    $sql[] = "INSERT INTO `schema_migrations` (name) VALUES ('$migration->name');";
    $names[] = $migration->name;
}
file_put_contents($root . '/build/ovh-base.sql', implode("\n", $sql) . "\n");

echo "\nPaquet prêt : build/ovh/\n";
echo 'Script SQL pour MySQL : build/ovh-base.sql (' . count($names) . " migration(s)" . ($names === [] ? '' : ', ' . $names[0] . ' → ' . end($names)) . ")\n";
echo "Avec SQLite, rien à importer : la base se crée à la première visite.\n";
if (!is_file($configFile)) {
    echo "À faire : copier deploy/ovh/config.ovh.example.php vers build/ovh/api/config.php et le remplir.\n";
}

/**
 * @param (callable(string): bool)|null $keep filtre sur le nom des fichiers
 */
function copyTree(string $from, string $to, ?callable $keep = null): void
{
    mkdir($to, 0o755, true);
    $items = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($from, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::SELF_FIRST,
    );
    foreach ($items as $item) {
        /** @var SplFileInfo $item */
        $target = $to . '/' . substr($item->getPathname(), strlen($from) + 1);
        if ($item->isDir()) {
            is_dir($target) || mkdir($target, 0o755, true);
        } elseif ($keep === null || $keep($item->getFilename())) {
            copy($item->getPathname(), $target);
        }
    }
}

function removeTree(string $dir): void
{
    if (!is_dir($dir)) {
        return;
    }
    $items = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST,
    );
    foreach ($items as $item) {
        /** @var SplFileInfo $item */
        $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
    }
    rmdir($dir);
}
