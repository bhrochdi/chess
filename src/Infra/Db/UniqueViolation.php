<?php

declare(strict_types=1);

namespace LeCercle\Infra\Db;

use PDOException;

/**
 * Reconnaît la violation d'une clé unique, quel que soit le moteur. Le nom de
 * la clé est lu en fin de message (MySQL : « … for key 'users.uniq_pseudo' »,
 * SQLite : « UNIQUE constraint failed: users.pseudo ») : la valeur dupliquée,
 * citée plus tôt dans le message MySQL, ne peut pas l'imiter.
 */
final class UniqueViolation
{
    private const MYSQL_DUPLICATE = 1062;
    private const SQLITE_CONSTRAINT = 19;

    /**
     * Vrai si $e viole la clé unique nommée $key sous MySQL, qui porte sur
     * $columns (« table.colonne », séparées par « , ») sous SQLite.
     */
    public static function of(PDOException $e, string $key, string $columns): bool
    {
        $message = (string) ($e->errorInfo[2] ?? '');

        return match ($e->errorInfo[1] ?? null) {
            self::MYSQL_DUPLICATE => preg_match("/for key '(?:\\w+\\.)?" . preg_quote($key, '/') . "'\\z/", $message) === 1,
            self::SQLITE_CONSTRAINT => $message === 'UNIQUE constraint failed: ' . $columns,
            default => false,
        };
    }

    /** Vrai pour la violation de n'importe quelle clé unique ou primaire. */
    public static function any(PDOException $e): bool
    {
        return match ($e->errorInfo[1] ?? null) {
            self::MYSQL_DUPLICATE => true,
            self::SQLITE_CONSTRAINT => str_starts_with((string) ($e->errorInfo[2] ?? ''), 'UNIQUE constraint failed: '),
            default => false,
        };
    }
}
