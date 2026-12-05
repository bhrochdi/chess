<?php

declare(strict_types=1);

namespace LeCercle\Infra\Academy;

use LeCercle\Academy\Progress;
use LeCercle\Academy\ProgressRepository;
use LeCercle\Infra\Db\Driver;
use LeCercle\Infra\Db\SqlTime;

/** Progression de l'Académie dans la table `academy_progress`. */
final class PdoProgressRepository implements ProgressRepository
{
    private const COLUMNS = 'user_id, lesson_id, step_reached, wrong_answers, solutions_shown, started_at, updated_at, finished_at';

    public function __construct(private readonly \PDO $pdo) {}

    public function find(string $userId, string $lessonId): ?Progress
    {
        $stmt = $this->pdo->prepare('SELECT ' . self::COLUMNS . ' FROM academy_progress WHERE user_id = ? AND lesson_id = ?');
        $stmt->execute([$userId, $lessonId]);
        $row = $stmt->fetch(\PDO::FETCH_ASSOC);

        return \is_array($row) ? self::hydrate($row) : null;
    }

    public function save(Progress $p): void
    {
        $insert = 'INSERT INTO academy_progress (' . self::COLUMNS . ') VALUES (?, ?, ?, ?, ?, ?, ?, ?)';
        $stmt = $this->pdo->prepare(match (Driver::of($this->pdo)) {
            Driver::Mysql => $insert
                . ' ON DUPLICATE KEY UPDATE step_reached = VALUES(step_reached), wrong_answers = VALUES(wrong_answers),'
                . ' solutions_shown = VALUES(solutions_shown), updated_at = VALUES(updated_at), finished_at = VALUES(finished_at)',
            Driver::Sqlite => $insert
                . ' ON CONFLICT (user_id, lesson_id) DO UPDATE SET step_reached = excluded.step_reached,'
                . ' wrong_answers = excluded.wrong_answers, solutions_shown = excluded.solutions_shown,'
                . ' updated_at = excluded.updated_at, finished_at = excluded.finished_at',
        });
        $stmt->execute([
            $p->userId,
            $p->lessonId,
            $p->stepReached,
            $p->wrongAnswers,
            $p->solutionsShown,
            SqlTime::format($p->startedAt),
            SqlTime::format($p->updatedAt),
            $p->finishedAt === null ? null : SqlTime::format($p->finishedAt),
        ]);
    }

    public function forUser(string $userId): array
    {
        $stmt = $this->pdo->prepare('SELECT ' . self::COLUMNS . ' FROM academy_progress WHERE user_id = ?');
        $stmt->execute([$userId]);

        return array_values(array_map(self::hydrate(...), $stmt->fetchAll(\PDO::FETCH_ASSOC)));
    }

    /** @param array<string, mixed> $row */
    private static function hydrate(array $row): Progress
    {
        return new Progress(
            (string) $row['user_id'],
            (string) $row['lesson_id'],
            (int) $row['step_reached'],
            (int) $row['wrong_answers'],
            (int) $row['solutions_shown'],
            SqlTime::parse((string) $row['started_at']),
            SqlTime::parse((string) $row['updated_at']),
            $row['finished_at'] === null ? null : SqlTime::parse((string) $row['finished_at']),
        );
    }
}
