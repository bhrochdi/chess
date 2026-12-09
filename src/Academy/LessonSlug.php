<?php

declare(strict_types=1);

namespace LeCercle\Academy;

/** Identifiant tiré du titre d'une leçon : « Le piège de Légal » donne « le-piege-de-legal ». */
final class LessonSlug
{
    private const FOLD = [
        'à' => 'a', 'â' => 'a', 'ä' => 'a', 'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e',
        'î' => 'i', 'ï' => 'i', 'ô' => 'o', 'ö' => 'o', 'ù' => 'u', 'û' => 'u', 'ü' => 'u',
        'ç' => 'c', 'œ' => 'oe', 'æ' => 'ae', 'ÿ' => 'y',
    ];

    public static function from(string $title): string
    {
        $slug = strtr(mb_strtolower($title, 'UTF-8'), self::FOLD);
        $slug = trim((string) preg_replace('/[^a-z0-9]+/', '-', $slug), '-');

        return rtrim(substr($slug, 0, 64), '-');
    }
}
