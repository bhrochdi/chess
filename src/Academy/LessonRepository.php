<?php

declare(strict_types=1);

namespace LeCercle\Academy;

/** Écriture des leçons, pour l'administration : brouillons compris. */
interface LessonRepository
{
    /** @return list<LessonRecord> toutes les leçons, par genre puis par place */
    public function list(): array;

    public function get(string $id): ?LessonRecord;

    /** Crée ou remplace la leçon, étapes comprises. */
    public function save(LessonRecord $record): void;

    public function delete(string $id): void;

    /** Place d'une leçon ajoutée à la fin de son genre. */
    public function nextPosition(LessonKind $kind): int;

    /** @param list<string> $ids les leçons du genre, dans leur nouvel ordre */
    public function reorder(LessonKind $kind, array $ids): void;
}
