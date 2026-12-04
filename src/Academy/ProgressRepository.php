<?php

declare(strict_types=1);

namespace LeCercle\Academy;

interface ProgressRepository
{
    public function find(string $userId, string $lessonId): ?Progress;

    /** Crée ou remplace la ligne du couple (membre, leçon). */
    public function save(Progress $p): void;

    /** @return list<Progress> */
    public function forUser(string $userId): array;
}
