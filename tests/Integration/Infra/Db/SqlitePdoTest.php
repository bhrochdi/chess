<?php

declare(strict_types=1);

namespace LeCercle\Tests\Integration\Infra\Db;

use LeCercle\Infra\Db\SqlitePdo;
use LeCercle\Infra\Db\UniqueViolation;
use PDOException;
use PHPUnit\Framework\TestCase;

/**
 * Connexion SQLite, quel que soit le moteur des autres tests d'intégration :
 * un fichier temporaire propre à chaque test, deux connexions pour les verrous.
 */
final class SqlitePdoTest extends TestCase
{
    private string $dir;
    private string $path;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/le_cercle_sqlitepdo_' . bin2hex(random_bytes(4));
        $this->path = $this->dir . '/base.sqlite';
    }

    protected function tearDown(): void
    {
        foreach (glob($this->dir . '/*') ?: [] as $file) {
            unlink($file);
        }
        if (is_dir($this->dir)) {
            rmdir($this->dir);
        }
    }

    public function testCreatesTheDirectoryOfTheDatabase(): void
    {
        new SqlitePdo($this->path);

        self::assertFileExists($this->path);
    }

    public function testTransactionReservesTheWholeDatabaseUntilCommit(): void
    {
        $a = new SqlitePdo($this->path);
        $a->exec('CREATE TABLE t (v INTEGER NOT NULL)');
        $b = new SqlitePdo($this->path, 0);

        self::assertTrue($a->beginTransaction());
        self::assertTrue($a->inTransaction());
        $a->exec('INSERT INTO t (v) VALUES (1)');
        try {
            $b->beginTransaction();
            self::fail('La seconde transaction aurait dû trouver la base réservée.');
        } catch (PDOException $e) {
            self::assertStringContainsString('database is locked', $e->getMessage());
        }
        self::assertFalse($b->inTransaction());
        // Les lectures ne sont pas bloquées et ne voient pas le travail en cours.
        self::assertSame(0, (int) self::scalar($b, 'SELECT COUNT(*) FROM t'));

        $a->commit();
        self::assertFalse($a->inTransaction());
        self::assertTrue($b->beginTransaction());
        self::assertSame(1, (int) self::scalar($b, 'SELECT COUNT(*) FROM t'));
        $b->rollBack();
    }

    public function testRollBackUndoesTheWork(): void
    {
        $pdo = new SqlitePdo($this->path);
        $pdo->exec('CREATE TABLE t (v INTEGER NOT NULL)');

        $pdo->beginTransaction();
        $pdo->exec('INSERT INTO t (v) VALUES (1)');
        $pdo->rollBack();

        self::assertFalse($pdo->inTransaction());
        self::assertSame(0, (int) self::scalar($pdo, 'SELECT COUNT(*) FROM t'));
    }

    public function testTransactionStateMismatchesThrowLikePdo(): void
    {
        $pdo = new SqlitePdo($this->path);

        foreach ([$pdo->commit(...), $pdo->rollBack(...)] as $call) {
            try {
                $call();
                self::fail('Aucune transaction ouverte : PDOException attendue.');
            } catch (PDOException $e) {
                self::assertSame('There is no active transaction', $e->getMessage());
            }
        }

        $pdo->beginTransaction();
        $this->expectExceptionMessage('There is already an active transaction');
        $pdo->beginTransaction();
    }

    public function testUnicodeCollationIgnoresCaseAccentsAndTrailingSpaces(): void
    {
        $pdo = new SqlitePdo($this->path);
        $pdo->exec('CREATE TABLE t (name TEXT NOT NULL COLLATE unicode_ci)');
        $pdo->exec('CREATE UNIQUE INDEX uniq_t_name ON t (name)');
        $pdo->exec("INSERT INTO t (name) VALUES ('Élan'), ('zèbre'), ('Abricot')");

        $found = $pdo->prepare('SELECT name FROM t WHERE name = ?');
        $found->execute(['ELAN ']);
        self::assertSame('Élan', $found->fetchColumn());
        self::assertSame(['Abricot', 'Élan', 'zèbre'], self::column($pdo, 'SELECT name FROM t ORDER BY name'));

        try {
            $pdo->exec("INSERT INTO t (name) VALUES ('elan')");
            self::fail('« elan » double « Élan » sous unicode_ci.');
        } catch (PDOException $e) {
            self::assertTrue(UniqueViolation::of($e, 'uniq_t_name', 't.name'));
        }
    }

    public function testLowerHandlesNonAsciiLetters(): void
    {
        $pdo = new SqlitePdo($this->path);

        self::assertSame('école ça', self::scalar($pdo, "SELECT LOWER('ÉCOLE ÇA')"));
        self::assertNull(self::scalar($pdo, 'SELECT LOWER(NULL)'));
    }

    public function testForeignKeysAreEnforced(): void
    {
        $pdo = new SqlitePdo($this->path);
        $pdo->exec('CREATE TABLE p (id TEXT PRIMARY KEY)');
        $pdo->exec('CREATE TABLE c (p_id TEXT NOT NULL REFERENCES p (id) ON DELETE CASCADE)');
        $pdo->exec("INSERT INTO p (id) VALUES ('a')");
        $pdo->exec("INSERT INTO c (p_id) VALUES ('a')");

        $pdo->exec("DELETE FROM p WHERE id = 'a'");
        self::assertSame(0, (int) self::scalar($pdo, 'SELECT COUNT(*) FROM c'));

        $this->expectException(PDOException::class);
        $pdo->exec("INSERT INTO c (p_id) VALUES ('absent')");
    }

    public function testFold(): void
    {
        self::assertSame('general', SqlitePdo::fold('Général  '));
        self::assertSame('strasse', SqlitePdo::fold('STRASSE'));
        self::assertSame(' a', SqlitePdo::fold(' A'));
    }
    private static function scalar(\PDO $pdo, string $sql): mixed
    {
        $stmt = $pdo->query($sql);
        self::assertNotFalse($stmt);

        return $stmt->fetchColumn();
    }

    /** @return list<mixed> */
    private static function column(\PDO $pdo, string $sql): array
    {
        $stmt = $pdo->query($sql);
        self::assertNotFalse($stmt);

        return array_values($stmt->fetchAll(\PDO::FETCH_COLUMN));
    }
}
