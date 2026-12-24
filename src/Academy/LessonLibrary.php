<?php

declare(strict_types=1);

namespace LeCercle\Academy;

/** Les leçons publiées, par genre puis dans l'ordre choisi par l'administration. */
interface LessonLibrary
{
    /** Les mêmes leçons dans la langue de ce code (« en ») ; en français pour un code inconnu ou vide. */
    public function in(string $lang): self;

    /** @return list<Lesson> */
    public function all(): array;

    /** Une leçon publiée ; un brouillon seulement si $withDrafts (administrateur qui la teste). */
    public function find(string $id, bool $withDrafts = false): ?Lesson;
}
