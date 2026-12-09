<?php

declare(strict_types=1);

namespace LeCercle\Admin;

interface SecurityStore
{
    /** @return array{failures:int, recent:int, distinctSources:int} */
    public function totals(int $now): array;

    /** @return list<array{key:string, failures:int, recent:int, lastAt:?int, until:?int}> */
    public function sources(int $now): array;

    public function block(string $key, int $now, int $until): void;

    public function unblock(string $key, int $now): void;

    public function revoke(string $id): void;

    /** @return array<string, int> */
    public function audience(\DateTimeImmutable $now): array;
}
