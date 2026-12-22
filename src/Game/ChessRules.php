<?php

declare(strict_types=1);

namespace LeCercle\Game;

use LeCercle\Chess\Arbiter;
use LeCercle\Chess\AttackDetector;
use LeCercle\Chess\Move;
use LeCercle\Chess\MoveFlag;
use LeCercle\Chess\MoveGenerator;
use LeCercle\Chess\Outcome;
use LeCercle\Chess\Position;
use LeCercle\Chess\SanFormatter;
use LeCercle\Chess\Square;
use LeCercle\Shared\ValidationException;

/** Façade du domaine échecs pour les parties : validation des coups UCI, notation et fin de partie. */
final class ChessRules
{
    public function __construct(
        private readonly MoveGenerator $moves,
        private readonly SanFormatter $san,
        private readonly Arbiter $arbiter,
    ) {}

    public static function standard(): self
    {
        $moves = new MoveGenerator(new AttackDetector());

        return new self($moves, new SanFormatter($moves), new Arbiter($moves));
    }

    public function generator(): MoveGenerator
    {
        return $this->moves;
    }

    /**
     * Coup légal de $p désigné par son UCI ; sinon « Coup illégal. » (422). Aux échecs960, le roque se note « roi sur
     * sa tour » (e1h1) et s'accepte aussi « roi sur sa case d'arrivée » (e1g1) quand le roi s'éloigne d'au moins deux
     * cases : plus bas, e1g1 est un pas de roi ordinaire.
     */
    public function moveFromUci(Position $p, string $uci): Move
    {
        if (preg_match('/\A[a-h][1-8][a-h][1-8][qrbn]?\z/', $uci) === 1) {
            $legal = $this->moves->legalMoves($p);
            foreach ($legal as $move) {
                if ($move->toUci() === $uci) {
                    return $move;
                }
            }
            if ($p->isChess960()) {
                foreach ($legal as $move) {
                    if (self::castlingAlias($move) === $uci) {
                        return $move;
                    }
                }
            }
        }

        throw new ValidationException('Coup illégal.');
    }

    /** « Roi sur sa case d'arrivée » d'un roque échecs960 qui déplace le roi d'au moins deux cases ; sinon null. */
    private static function castlingAlias(Move $move): ?string
    {
        if ($move->flag !== MoveFlag::CastleKingside && $move->flag !== MoveFlag::CastleQueenside) {
            return null;
        }
        $kingTo = Square::at($move->flag === MoveFlag::CastleKingside ? 6 : 2, $move->from->rank());

        return abs($kingTo->file() - $move->from->file()) >= 2 ? $move->from->toAlgebraic() . $kingTo->toAlgebraic() : null;
    }

    public function san(Position $before, Move $m): string
    {
        return $this->san->format($before, $m);
    }

    /** @param list<string> $repetitionKeys */
    public function outcome(Position $after, array $repetitionKeys): ?Outcome
    {
        return $this->arbiter->outcome($after, $repetitionKeys);
    }

    /**
     * Coups légaux en UCI. Aux échecs960, chaque roque est donné « roi sur sa tour » et, si le roi s'éloigne d'au moins
     * deux cases, aussi « roi sur sa case d'arrivée » : le joueur peut viser l'une ou l'autre case.
     *
     * @return list<string>
     */
    public function legalUcis(Position $p): array
    {
        $ucis = [];
        foreach ($this->moves->legalMoves($p) as $m) {
            $ucis[] = $m->toUci();
            if ($p->isChess960() && ($alias = self::castlingAlias($m)) !== null && !in_array($alias, $ucis, true)) {
                $ucis[] = $alias;
            }
        }

        return $ucis;
    }

    public function inCheck(Position $p): bool
    {
        return $this->moves->isInCheck($p);
    }
}
