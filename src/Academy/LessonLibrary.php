<?php

declare(strict_types=1);

namespace LeCercle\Academy;

/** Les leçons publiées, dans l'ordre du catalogue. */
interface LessonLibrary
{
    /** @return list<Lesson> */
    public function all(): array;

    public function find(string $id): ?Lesson;
}
