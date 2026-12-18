<?php

declare(strict_types=1);

namespace LeCercle\User;

use LeCercle\Chess\Result;

/**
 * Classement Elo : calcul pur, sans accès ni effet de bord. K constant (pas de
 * palier selon le nombre de parties ou le classement), comme les clubs qui
 * débutent un classement interne.
 */
final class Elo
{
    public const DEFAULT_RATING = 1200;

    private const K_FACTOR = 32;

    /**
     * Nouveaux classements blanc et noir après une partie. Le score attendu suit la formule logistique
     * usuelle ; l'écart est arrondi à l'entier le plus proche (arrondi commercial, comme la plupart des
     * sites d'échecs).
     *
     * @return array{0: int, 1: int} [blanc, noir]
     */
    public static function update(int $white, int $black, Result $result): array
    {
        $scoreWhite = match ($result) {
            Result::WhiteWins => 1.0,
            Result::BlackWins => 0.0,
            Result::Draw => 0.5,
        };
        $expectedWhite = 1 / (1 + 10 ** (($black - $white) / 400));

        $newWhite = $white + (int) round(self::K_FACTOR * ($scoreWhite - $expectedWhite));
        $newBlack = $black + (int) round(self::K_FACTOR * ((1 - $scoreWhite) - (1 - $expectedWhite)));

        return [$newWhite, $newBlack];
    }
}
