<?php

declare(strict_types=1);

namespace LeCercle\Shared;

/**
 * Phrase du journal d'administration. Le texte est écrit en toutes lettres dans l'appel, avec {0}, {1}… à la place des
 * valeurs : il sert de clé à la page, qui traduit la phrase à l'affichage (docs/architecture/langues.md).
 */
final class JournalLine
{
    public static function of(string $text, string|int ...$values): string
    {
        $holes = [];
        foreach (array_values($values) as $i => $value) {
            $holes['{' . $i . '}'] = (string) $value;
        }

        // strtr ne relit pas les valeurs insérées : un tournoi nommé « {1} » garde son nom.
        return strtr($text, $holes);
    }
}
