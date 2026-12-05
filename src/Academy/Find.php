<?php

declare(strict_types=1);

namespace LeCercle\Academy;

/** Question « trouve le coup » : coups acceptés (UCI), indice, réponse de l'adversaire. */
final readonly class Find
{
    /**
     * @param list<string> $accept
     * @param list<string> $then
     */
    public function __construct(public array $accept, public string $hint, public array $then) {}
}
