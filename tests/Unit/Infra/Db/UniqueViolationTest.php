<?php

declare(strict_types=1);

namespace LeCercle\Tests\Unit\Infra\Db;

use LeCercle\Infra\Db\UniqueViolation;
use PDOException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class UniqueViolationTest extends TestCase
{
    /**
     * @param array{string, int, string} $errorInfo
     */
    #[DataProvider('cases')]
    public function testRecognisesTheViolatedKey(array $errorInfo, bool $any, bool $pseudo): void
    {
        $e = new PDOException('erreur');
        $e->errorInfo = $errorInfo;

        self::assertSame($any, UniqueViolation::any($e));
        self::assertSame($pseudo, UniqueViolation::of($e, 'uniq_pseudo', 'users.pseudo'));
    }

    /**
     * @return array<string, array{array{string, int, string}, bool, bool}>
     */
    public static function cases(): array
    {
        return [
            'MySQL, clé du pseudo' => [['23000', 1062, "Duplicate entry 'bob' for key 'users.uniq_pseudo'"], true, true],
            'MySQL 5.7, clé sans table' => [['23000', 1062, "Duplicate entry 'bob' for key 'uniq_pseudo'"], true, true],
            'MySQL, autre clé' => [['23000', 1062, "Duplicate entry 'x' for key 'users.PRIMARY'"], true, false],
            // La valeur dupliquée est citée dans le message : elle ne doit pas passer pour le nom de la clé.
            'MySQL, valeur qui imite la clé' => [['23000', 1062, "Duplicate entry 'for key 'uniq_pseudo'' for key 'users.uniq_email'"], true, false],
            'MySQL, valeur trop longue' => [['22001', 1406, "Data too long for column 'pseudo' at row 1"], false, false],
            'SQLite, colonne du pseudo' => [['23000', 19, 'UNIQUE constraint failed: users.pseudo'], true, true],
            'SQLite, autre colonne' => [['23000', 19, 'UNIQUE constraint failed: users.id'], true, false],
            'SQLite, contrôle de longueur' => [['23000', 19, 'CHECK constraint failed: users'], false, false],
            'SQLite, NOT NULL' => [['23000', 19, 'NOT NULL constraint failed: users.pseudo'], false, false],
            'SQLite, base occupée' => [['HY000', 5, 'database is locked'], false, false],
        ];
    }
}
