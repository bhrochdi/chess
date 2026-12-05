<?php

declare(strict_types=1);

namespace LeCercle\Tests\Support;

use LeCercle\Academy\Lesson;
use LeCercle\Academy\LessonLibrary;

/** Double de test : leçons fournies en mémoire, dans l'ordre donné. */
final class ArrayLessonLibrary implements LessonLibrary
{
    /** @var list<Lesson> */
    private array $lessons;

    public function __construct(Lesson ...$lessons)
    {
        $this->lessons = array_values($lessons);
    }

    public function all(): array
    {
        return $this->lessons;
    }

    public function find(string $id): ?Lesson
    {
        foreach ($this->lessons as $lesson) {
            if ($lesson->id === $id) {
                return $lesson;
            }
        }

        return null;
    }
}
