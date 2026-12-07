<?php

declare(strict_types=1);

namespace LeCercle\Academy;

/** Une leçon telle que l'administration la gère : son contenu, son état et sa place dans son genre. */
final readonly class LessonRecord
{
    public function __construct(
        public Lesson $lesson,
        public LessonStatus $status,
        public int $position,
        public ?string $createdBy,
        public \DateTimeImmutable $createdAt,
        public \DateTimeImmutable $updatedAt,
    ) {}
}
