<?php

declare(strict_types=1);

namespace LeCercle\Infra\Academy;

use LeCercle\Academy\Find;
use LeCercle\Academy\Lesson;
use LeCercle\Academy\LessonKind;
use LeCercle\Academy\LessonLibrary;
use LeCercle\Academy\LessonRecord;
use LeCercle\Academy\LessonRepository;
use LeCercle\Academy\LessonStatus;
use LeCercle\Academy\Step;
use LeCercle\Infra\Db\SqlTime;

/**
 * Leçons de l'Académie dans `academy_lessons` et `academy_steps`. Les coups
 * sont en UCI, séparés par une espace. SQL commun à MySQL, SQLite et
 * PostgreSQL : pas d'insertion conditionnelle propre à un moteur.
 */
final class PdoLessons implements LessonLibrary, LessonRepository
{
    private const COLUMNS = 'id, kind, title, summary, fen, orientation, status, position, created_by, created_at, updated_at';

    /** Genres dans l'ordre de l'Académie : cours, parties de maîtres, pièges. */
    private const ORDER = "ORDER BY CASE kind WHEN 'cours' THEN 0 WHEN 'partie' THEN 1 ELSE 2 END, position, id";

    public function __construct(private readonly \PDO $pdo) {}

    public function in(string $lang): LessonLibrary
    {
        $words = TranslatedLessons::words($lang);

        return $words === null ? $this : new TranslatedLessons($this, $words);
    }

    public function all(): array
    {
        return array_map(
            static fn(LessonRecord $r): Lesson => $r->lesson,
            $this->records('WHERE status = ?', [LessonStatus::Published->value]),
        );
    }

    public function modified(): array
    {
        $stmt = $this->pdo->prepare('SELECT id, updated_at FROM academy_lessons WHERE status = ?');
        $stmt->execute([LessonStatus::Published->value]);
        $dates = [];
        foreach ($stmt->fetchAll(\PDO::FETCH_ASSOC) as $row) {
            $dates[(string) $row['id']] = SqlTime::parse((string) $row['updated_at']);
        }

        return $dates;
    }

    public function find(string $id, bool $withDrafts = false): ?Lesson
    {
        $record = $this->get($id);

        return $record !== null && ($withDrafts || $record->status === LessonStatus::Published) ? $record->lesson : null;
    }

    public function list(): array
    {
        return $this->records('', []);
    }

    public function get(string $id): ?LessonRecord
    {
        return $this->records('WHERE id = ?', [$id])[0] ?? null;
    }

    public function save(LessonRecord $record): void
    {
        $this->inTransaction(function () use ($record): void {
            $l = $record->lesson;
            $values = [
                $l->kind->value, $l->title, $l->summary, $l->fen, $l->orientation, $record->status->value, $record->position,
                $record->createdBy, SqlTime::format($record->createdAt), SqlTime::format($record->updatedAt),
            ];
            $exists = $this->pdo->prepare('SELECT 1 FROM academy_lessons WHERE id = ?');
            $exists->execute([$l->id]);
            if ($exists->fetchColumn() === false) {
                $this->pdo->prepare('INSERT INTO academy_lessons (' . self::COLUMNS . ') VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
                    ->execute([$l->id, ...$values]);
            } else {
                $this->pdo->prepare(
                    'UPDATE academy_lessons SET kind = ?, title = ?, summary = ?, fen = ?, orientation = ?, status = ?,
                     position = ?, created_by = ?, created_at = ?, updated_at = ? WHERE id = ?',
                )->execute([...$values, $l->id]);
            }

            $this->pdo->prepare('DELETE FROM academy_steps WHERE lesson_id = ?')->execute([$l->id]);
            $insert = $this->pdo->prepare(
                'INSERT INTO academy_steps (lesson_id, idx, body, play, accept, hint, reply) VALUES (?, ?, ?, ?, ?, ?, ?)',
            );
            foreach ($l->steps as $i => $step) {
                $insert->execute([
                    $l->id,
                    $i,
                    $step->text,
                    implode(' ', $step->play),
                    implode(' ', $step->find->accept ?? []),
                    $step->find?->hint,
                    implode(' ', $step->find->then ?? []),
                ]);
            }
        });
    }

    public function delete(string $id): void
    {
        $this->inTransaction(function () use ($id): void {
            $this->pdo->prepare('DELETE FROM academy_steps WHERE lesson_id = ?')->execute([$id]);
            $this->pdo->prepare('DELETE FROM academy_lessons WHERE id = ?')->execute([$id]);
        });
    }

    public function nextPosition(LessonKind $kind): int
    {
        $stmt = $this->pdo->prepare('SELECT MAX(position) FROM academy_lessons WHERE kind = ?');
        $stmt->execute([$kind->value]);
        $max = $stmt->fetchColumn();

        return $max === null ? 0 : (int) $max + 1;
    }

    public function reorder(LessonKind $kind, array $ids): void
    {
        $this->inTransaction(function () use ($kind, $ids): void {
            $stmt = $this->pdo->prepare('UPDATE academy_lessons SET position = ? WHERE id = ? AND kind = ?');
            foreach ($ids as $position => $id) {
                $stmt->execute([$position, $id, $kind->value]);
            }
        });
    }

    /**
     * @param list<mixed> $params
     *
     * @return list<LessonRecord>
     */
    private function records(string $where, array $params): array
    {
        $stmt = $this->pdo->prepare('SELECT ' . self::COLUMNS . " FROM academy_lessons $where " . self::ORDER);
        $stmt->execute($params);
        $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);
        if ($rows === []) {
            return [];
        }

        // Jointure sur le même filtre plutôt qu'une liste IN (?, ?…) : SQLite avant 3.32
        // (OVH : 3.27) refuse plus de 999 paramètres, et les leçons vont se multiplier.
        $stepStmt = $this->pdo->prepare(
            'SELECT s.lesson_id, s.body, s.play, s.accept, s.hint, s.reply FROM academy_steps s'
            . " JOIN academy_lessons ON academy_lessons.id = s.lesson_id $where ORDER BY s.lesson_id, s.idx",
        );
        $stepStmt->execute($params);
        $steps = [];
        foreach ($stepStmt->fetchAll(\PDO::FETCH_ASSOC) as $s) {
            $accept = self::moves($s['accept']);
            $steps[(string) $s['lesson_id']][] = new Step(
                (string) $s['body'],
                self::moves($s['play']),
                $accept === [] ? null : new Find($accept, (string) $s['hint'], self::moves($s['reply'])),
            );
        }

        return array_values(array_map(static fn(array $r): LessonRecord => new LessonRecord(
            new Lesson(
                (string) $r['id'],
                LessonKind::from((string) $r['kind']),
                (string) $r['title'],
                (string) $r['summary'],
                (string) $r['fen'],
                (string) $r['orientation'],
                $steps[(string) $r['id']] ?? [],
            ),
            LessonStatus::from((string) $r['status']),
            (int) $r['position'],
            $r['created_by'] === null ? null : (string) $r['created_by'],
            SqlTime::parse((string) $r['created_at']),
            SqlTime::parse((string) $r['updated_at']),
        ), $rows));
    }

    /** @return list<string> */
    private static function moves(mixed $value): array
    {
        return preg_split('/ /', (string) $value, -1, PREG_SPLIT_NO_EMPTY) ?: [];
    }

    /** Une transaction, sauf si l'appelant en a déjà ouvert une. */
    private function inTransaction(\Closure $work): void
    {
        if ($this->pdo->inTransaction()) {
            $work();

            return;
        }
        $this->pdo->beginTransaction();
        try {
            $work();
            $this->pdo->commit();
        } catch (\Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }
    }
}
