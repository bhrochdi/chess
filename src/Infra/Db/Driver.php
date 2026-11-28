<?php

declare(strict_types=1);

namespace LeCercle\Infra\Db;

use PDO;

/**
 * Moteur de base de données. MySQL est la cible d'origine ; SQLite tient dans
 * un fichier et sert les hébergements sans serveur de base (mutualisé OVH).
 * Les écarts de SQL entre les deux restent dans Infra et passent par ici.
 */
enum Driver: string
{
    case Mysql = 'mysql';
    case Sqlite = 'sqlite';

    public static function of(PDO $pdo): self
    {
        return self::from((string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
    }

    /**
     * Verrou de lecture à ajouter à un SELECT dans une transaction. SQLite n'a
     * pas de verrou de ligne : SqlitePdo ouvre chaque transaction en
     * BEGIN IMMEDIATE, qui réserve d'emblée l'écriture sur toute la base.
     *
     * @return ''|' FOR UPDATE'
     */
    public function forUpdate(): string
    {
        return $this === self::Mysql ? ' FOR UPDATE' : '';
    }

    /** Migrations du moteur : sql/migrations (MySQL) ou sql/migrations-sqlite. */
    public function migrationsDirectory(): string
    {
        return \dirname(__DIR__, 3) . ($this === self::Mysql ? '/sql/migrations' : '/sql/migrations-sqlite');
    }
}
