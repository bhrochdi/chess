<?php

declare(strict_types=1);

namespace LeCercle\Tests\Support;

use LeCercle\Academy\LessonKind;
use LeCercle\Academy\LessonRecord;
use LeCercle\Academy\LessonRepository;

/** Double de test : leçons de l'administration en mémoire, triées comme en base. */
final class ArrayLessonRepository implements LessonRepository
{
    /** @var array<string, LessonRecord> */
    public array $records = [];

    public function list(): array
    {
        $order = ['cours' => 0, 'partie' => 1, 'piege' => 2];
        $all = array_values($this->records);
        usort($all, static fn(LessonRecord $a, LessonRecord $b): int => [$order[$a->lesson->kind->value], $a->position, $a->lesson->id]
            <=> [$order[$b->lesson->kind->value], $b->position, $b->lesson->id]);

        return $all;
    }

    public function get(string $id): ?LessonRecord
    {
        return $this->records[$id] ?? null;
    }

    public function save(LessonRecord $record): void
    {
        $this->records[$record->lesson->id] = $record;
    }

    public function delete(string $id): void
    {
        unset($this->records[$id]);
    }

    public function nextPosition(LessonKind $kind): int
    {
        $max = -1;
        foreach ($this->records as $r) {
            if ($r->lesson->kind === $kind) {
                $max = max($max, $r->position);
            }
        }

        return $max + 1;
    }

    public function reorder(LessonKind $kind, array $ids): void
    {
        foreach ($ids as $position => $id) {
            $r = $this->records[$id];
            $this->records[$id] = new LessonRecord($r->lesson, $r->status, $position, $r->createdBy, $r->createdAt, $r->updatedAt);
        }
    }
}
