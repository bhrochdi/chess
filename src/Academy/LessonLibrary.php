<?php

declare(strict_types=1);

namespace LeCercle\Academy;

/** Les leçons publiées, par genre puis dans l'ordre choisi par l'administration. */
interface LessonLibrary
{
    /** @return list<Lesson> */
    public function all(): array;

    /** Une leçon publiée ; un brouillon seulement si $withDrafts (administrateur qui la teste). */
    public function find(string $id, bool $withDrafts = false): ?Lesson;
}
