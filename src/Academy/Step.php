<?php

declare(strict_types=1);

namespace LeCercle\Academy;

/** Étape d'une leçon : un texte, les coups joués en ouverture d'étape, une question éventuelle. */
final readonly class Step
{
    /** @param list<string> $play */
    public function __construct(public string $text, public array $play, public ?Find $find) {}
}
