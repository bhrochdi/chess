<?php

declare(strict_types=1);

namespace LeCercle\Tests\Support;

use LeCercle\Academy\Lesson;
use LeCercle\Academy\LessonLibrary;

/** Double de test : leçons publiées fournies en mémoire, dans l'ordre donné. */
final class ArrayLessonLibrary implements LessonLibrary
{
    /** @var list<Lesson> */
    private array $lessons;

    /** @var array<string, Lesson> brouillons, trouvés seulement avec $withDrafts */
    private array $drafts = [];

    public function __construct(Lesson ...$lessons)
    {
        $this->lessons = array_values($lessons);
    }

    public function addDraft(Lesson $lesson): void
    {
        $this->drafts[$lesson->id] = $lesson;
    }

    /** @var array<string, LessonLibrary> par code de langue */
    private array $translations = [];

    public function addTranslation(string $lang, LessonLibrary $lessons): void
    {
        $this->translations[$lang] = $lessons;
    }

    public function in(string $lang): LessonLibrary
    {
        return $this->translations[$lang] ?? $this;
    }

    public function all(): array
    {
        return $this->lessons;
    }

    /** Toutes modifiées le même jour. */
    public function modified(): array
    {
        return array_fill_keys(array_column($this->lessons, 'id'), new \DateTimeImmutable('2026-12-07 00:00:00', new \DateTimeZone('UTC')));
    }

    public function find(string $id, bool $withDrafts = false): ?Lesson
    {
        foreach ($this->lessons as $lesson) {
            if ($lesson->id === $id) {
                return $lesson;
            }
        }

        return $withDrafts ? $this->drafts[$id] ?? null : null;
    }
}
