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

    /** @return array<string, \DateTimeImmutable> dernière modification de chaque leçon publiée, par identifiant */
    public function modified(): array;

    /** Une leçon publiée ; un brouillon seulement si $withDrafts (administrateur qui la teste). */
    public function find(string $id, bool $withDrafts = false): ?Lesson;
}
