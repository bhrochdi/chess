<?php

declare(strict_types=1);

namespace LeCercle\Infra\Puzzle;

use LeCercle\Infra\Db\Driver;
use LeCercle\Puzzle\SolveRepository;
use LeCercle\Shared\Millis;

/** Jours résolus du problème du jour, dans la table `puzzle_solves`. */
final class PdoSolveRepository implements SolveRepository
{
    public function __construct(private readonly \PDO $pdo) {}

    public function record(string $userId, string $day, \DateTimeImmutable $at): void
    {
        $insert = match (Driver::of($this->pdo)) {
            Driver::Mysql => 'INSERT IGNORE INTO puzzle_solves (user_id, day, solved_at) VALUES (?, ?, ?)',
            Driver::Sqlite => 'INSERT OR IGNORE INTO puzzle_solves (user_id, day, solved_at) VALUES (?, ?, ?)',
        };
        $this->pdo->prepare($insert)->execute([$userId, $day, Millis::of($at)]);
    }

    public function days(string $userId, int $limit): array
    {
        $stmt = $this->pdo->prepare('SELECT day FROM puzzle_solves WHERE user_id = ? ORDER BY day DESC LIMIT ' . max(0, $limit));
        $stmt->execute([$userId]);

        return array_values(array_map(strval(...), $stmt->fetchAll(\PDO::FETCH_COLUMN)));
    }
}
