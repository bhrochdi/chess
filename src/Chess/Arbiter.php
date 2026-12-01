<?php

declare(strict_types=1);

namespace LeCercle\Chess;

/** Détecte la fin de partie après un coup, dans l'ordre de js/app.js. */
final class Arbiter
{
    public function __construct(private readonly MoveGenerator $moves) {}

    /**
     * @param list<string> $repetitionKeys clé de répétition de chaque position de la partie, la position courante comprise
     */
    public function outcome(Position $p, array $repetitionKeys): ?Outcome
    {
        if ($this->moves->legalMoves($p) === []) {
            if (!$this->moves->isInCheck($p)) {
                return new Outcome(Result::Draw, EndReason::Stalemate);
            }
            $winner = $p->sideToMove() === Color::White ? Result::BlackWins : Result::WhiteWins;

            return new Outcome($winner, EndReason::Checkmate);
        }
        if ($p->halfmoveClock() >= 100) {
            return new Outcome(Result::Draw, EndReason::FiftyMoves);
        }
        if ($this->isThreefold($p, $repetitionKeys)) {
            return new Outcome(Result::Draw, EndReason::Threefold);
        }
        if (!self::hasMatingMaterial($p, Color::White) && !self::hasMatingMaterial($p, Color::Black)) {
            return new Outcome(Result::Draw, EndReason::InsufficientMaterial);
        }

        return null;
    }

    /** @param list<string> $keys */
    private function isThreefold(Position $p, array $keys): bool
    {
        $current = $p->repetitionKey();
        $count = 0;
        foreach ($keys as $key) {
            if ($key === $current) {
                ++$count;
            }
        }

        return $count >= 3;
    }

    /** Possibilité matérielle de mater, y compris avec des pièces adverses bloquant leur propre roi. */
    public static function hasMatingMaterial(Position $p, Color $side): bool
    {
        $knights = 0;
        $bishops = 0;
        $bishopColours = [];
        $pawnOrKnight = false;
        $knightHelper = false;
        for ($i = 0; $i < 64; ++$i) {
            $square = Square::fromIndex($i);
            $piece = $p->pieceAt($square);
            if ($piece === null || $piece->type === PieceType::King) {
                continue;
            }
            $ours = $piece->color === $side;
            if ($piece->type === PieceType::Bishop) {
                $bishopColours[($square->file() + $square->rank()) % 2] = true;
                if ($ours) {
                    ++$bishops;
                }
            } elseif ($piece->type === PieceType::Knight) {
                $pawnOrKnight = true;
                if ($ours) {
                    ++$knights;
                }
            } elseif ($ours) {
                return true; // Pion promouvable, tour ou dame.
            }
            if (!$ours) {
                $knightHelper = $knightHelper || $piece->type !== PieceType::Queen;
                $pawnOrKnight = $pawnOrKnight || $piece->type === PieceType::Pawn;
            }
        }

        if ($knights > 0) {
            return $knights + $bishops >= 2 || $knightHelper;
        }

        return $bishops > 0 && ($pawnOrKnight || count($bishopColours) === 2);
    }
}
