<?php

declare(strict_types=1);

namespace LeCercle\User;

use LeCercle\Chess\Result;
use LeCercle\Shared\Clock;
use LeCercle\Shared\TransactionRunner;

/**
 * Classement Elo des comptes : mis à jour à la fin d'une partie en ligne entre deux comptes inscrits.
 * Une partie contre l'ordinateur, locale, ou dont un camp est un invité ou un compte supprimé ne compte pas.
 */
final class RatingService
{
    public function __construct(
        private readonly UserRepository $users,
        private readonly TransactionRunner $transactions,
        private readonly Clock $clock,
    ) {}

    /** gameId : la partie terminée, gardée avec chaque point de la courbe Elo des deux comptes. */
    public function applyGameResult(?string $whiteId, ?string $blackId, Result $result, string $gameId): void
    {
        if ($whiteId === null || $blackId === null || $whiteId === $blackId) {
            return;
        }
        $this->transactions->run(function () use ($whiteId, $blackId, $result, $gameId): void {
            $white = $this->users->find($whiteId);
            $black = $this->users->find($blackId);
            if ($white === null || $black === null || $white->provider === Provider::Guest || $black->provider === Provider::Guest) {
                return;
            }
            [$newWhite, $newBlack] = Elo::update($white->rating, $black->rating, $result);
            if ($newWhite !== $white->rating || $newBlack !== $black->rating) {
                $this->users->updateRatings($white->id, $newWhite, $black->id, $newBlack);
            }
            // Une nulle sans variation y figure aussi : la courbe compte les parties, pas seulement les écarts.
            $at = $this->clock->now();
            $this->users->recordRating($white->id, $gameId, $newWhite, $newWhite - $white->rating, $at);
            $this->users->recordRating($black->id, $gameId, $newBlack, $newBlack - $black->rating, $at);
        });
    }
}
