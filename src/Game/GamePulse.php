<?php

declare(strict_types=1);

namespace LeCercle\Game;

use LeCercle\Chess\Color;
use LeCercle\Shared\Millis;

/**
 * État léger d'une partie, lu sans ses coups : de quoi répondre à une relecture périodique
 * « rien n'a changé » sans recharger ni rejouer la partie.
 */
final readonly class GamePulse
{
    public function __construct(
        public GameMode $mode,
        public string $ownerId,
        public GameStatus $status,
        public int $plyCount,
        public ?Color $drawOffer,
        public ?GameClock $clock,
        public \DateTimeImmutable $updatedAt,
        public ?string $rematchId = null,
        public ?GameStatus $rematchStatus = null,
    ) {}

    /** @param ?GameSummary $rematch partie de revanche proposée à partir de celle-ci, si elle existe */
    public static function of(Game $game, ?GameSummary $rematch = null): self
    {
        return new self(
            $game->mode(),
            $game->ownerId(),
            $game->status(),
            $game->plyCount(),
            $game->drawOffer(),
            $game->clock(),
            $game->updatedAt(),
            $rematch?->id,
            $rematch?->status,
        );
    }

    /**
     * Jeton d'état : change à chaque écriture de la partie (coup, siège pris, proposition de nulle, fin,
     * annulation) et quand sa revanche est proposée, retirée ou acceptée. Le navigateur le renvoie pour savoir si son affichage est à jour.
     */
    public function version(): string
    {
        $parts = [
            Millis::of($this->updatedAt),
            $this->plyCount,
            $this->status->value,
            $this->drawOffer->value ?? '-',
        ];
        // Une revanche ne réécrit pas la partie terminée : elle change quand même ce qu'on y voit.
        if ($this->rematchId !== null) {
            $parts[] = $this->rematchId;
            $parts[] = $this->rematchStatus->value ?? '-';
        }

        return implode('.', $parts);
    }

    /** Le camp au trait n'a plus de temps : la partie doit être relue en entier pour que la chute soit enregistrée. */
    public function flagFallen(\DateTimeImmutable $now): bool
    {
        return $this->status === GameStatus::Playing && $this->clock?->flagged($now) !== null;
    }
}
