<?php

declare(strict_types=1);

namespace LeCercle\Infra\Admin;

use LeCercle\Infra\Db\Driver;
use LeCercle\Shared\ValidationException;

/** La seule dimension persistante est une catégorie de largeur, par jour UTC. */
final readonly class PdoAudience
{
    public function __construct(private \PDO $pdo) {}

    public function countVisit(string $screen, \DateTimeImmutable $now): void
    {
        if (!\in_array($screen, ['mobile', 'tablet', 'desktop'], true)) {
            throw new ValidationException('Catégorie d’écran invalide.');
        }
        $this->pdo->prepare('DELETE FROM audience_daily WHERE visit_day < ?')
            ->execute([$now->modify('-29 days')->format('Y-m-d')]);
        $sql = 'INSERT INTO audience_daily (visit_day, screen, visits) VALUES (?, ?, 1) ' . match (Driver::of($this->pdo)) {
            Driver::Mysql => 'ON DUPLICATE KEY UPDATE visits = visits + 1',
            Driver::Sqlite => 'ON CONFLICT(visit_day, screen) DO UPDATE SET visits = visits + 1',
        };
        $this->pdo->prepare($sql)->execute([$now->format('Y-m-d'), $screen]);
    }
}
