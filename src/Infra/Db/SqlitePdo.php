<?php

declare(strict_types=1);

namespace LeCercle\Infra\Db;

use PDO;
use PDOException;

/**
 * Connexion SQLite qui se comporte comme la connexion MySQL pour le reste du code.
 *
 * - Transactions ouvertes en BEGIN IMMEDIATE : le verrou d'écriture de la base
 *   est pris dès le début, comme le FOR UPDATE de MySQL, et une transaction
 *   concurrente attend son tour (busy_timeout) au lieu d'échouer en plein
 *   travail. PDO ne connaît que BEGIN : l'état de la transaction est donc tenu ici.
 * - Clés étrangères appliquées (ON DELETE CASCADE), désactivées par défaut sous SQLite.
 * - Collation « unicode_ci » et LOWER() Unicode : pseudos, e-mails et noms de
 *   salons et de tournois se comparent sans casse ni accents, comme sous
 *   utf8mb4_unicode_ci. Toute connexion qui lit ces colonnes doit passer par ici.
 *
 * Le journal reste en mode « delete » : le mode WAL exige une mémoire partagée
 * que les disques réseau des hébergements mutualisés ne garantissent pas.
 */
final class SqlitePdo extends PDO
{
    public const BUSY_TIMEOUT_MS = 10_000;

    private bool $open = false;

    public function __construct(string $path, int $busyTimeoutMs = self::BUSY_TIMEOUT_MS)
    {
        $dir = \dirname($path);
        if ($path !== ':memory:' && !is_dir($dir) && !@mkdir($dir, 0o700, true) && !is_dir($dir)) {
            throw new PDOException("Dossier de la base SQLite impossible à créer : $dir");
        }
        parent::__construct('sqlite:' . $path, null, null, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_TIMEOUT => max(1, intdiv($busyTimeoutMs, 1000)),
        ]);
        $this->exec('PRAGMA busy_timeout = ' . max(0, $busyTimeoutMs));
        $this->exec('PRAGMA foreign_keys = ON');
        $this->sqliteCreateCollation('unicode_ci', static fn(string $a, string $b): int => strcmp(self::fold($a), self::fold($b)));
        $this->sqliteCreateFunction(
            'lower',
            static fn(mixed $value): ?string => $value === null ? null : mb_strtolower((string) $value, 'UTF-8'),
            1,
            PDO::SQLITE_DETERMINISTIC,
        );
    }

    /** Forme de comparaison : minuscules, sans accents ni espaces finaux (comme utf8mb4_unicode_ci). */
    public static function fold(string $text): string
    {
        if (class_exists(\Normalizer::class)) {
            $decomposed = \Normalizer::normalize($text, \Normalizer::FORM_D);
            if (\is_string($decomposed)) {
                $text = preg_replace('/\p{Mn}+/u', '', $decomposed) ?? $text;
            }
        }

        return mb_strtolower(rtrim($text, ' '), 'UTF-8');
    }

    public function beginTransaction(): bool
    {
        if ($this->open) {
            throw new PDOException('There is already an active transaction');
        }
        $this->exec('BEGIN IMMEDIATE');
        $this->open = true;

        return true;
    }

    public function commit(): bool
    {
        if (!$this->open) {
            throw new PDOException('There is no active transaction');
        }
        // En échec (base occupée trop longtemps), la transaction reste ouverte : l'appelant l'annule.
        $this->exec('COMMIT');
        $this->open = false;

        return true;
    }

    public function rollBack(): bool
    {
        if (!$this->open) {
            throw new PDOException('There is no active transaction');
        }
        $this->open = false;
        try {
            $this->exec('ROLLBACK');
        } catch (PDOException $e) {
            // SQLite annule de lui-même après certaines erreurs : rien à défaire.
            if (!str_contains($e->getMessage(), 'no transaction is active')) {
                throw $e;
            }
        }

        return true;
    }

    public function inTransaction(): bool
    {
        return $this->open;
    }
}
