<?php

declare(strict_types=1);

namespace LeCercle\Academy;

use LeCercle\Chess\AttackDetector;
use LeCercle\Chess\Move;
use LeCercle\Chess\MoveGenerator;
use LeCercle\Chess\Position;
use LeCercle\Chess\SanFormatter;
use LeCercle\Shared\ValidationException;

/**
 * Coups saisis dans l'éditeur des leçons : notation algébrique anglaise, comme
 * dans un PGN (« 1.e4 e5 2.Nf3 », « O-O », « e8=Q »), ou UCI. Chaque coup est
 * cherché parmi les coups légaux de la position ; un coup inconnu est refusé
 * en le nommant.
 */
final class MoveText
{
    public function __construct(
        private readonly MoveGenerator $moves,
        private readonly SanFormatter $san,
    ) {}

    public static function standard(): self
    {
        $moves = new MoveGenerator(new AttackDetector());

        return new self($moves, new SanFormatter($moves));
    }

    /**
     * Coups joués l'un après l'autre.
     *
     * @return array{0: list<string>, 1: Position} les coups en UCI et la position d'arrivée
     *
     * @throws ValidationException
     */
    public function parse(Position $from, string $text): array
    {
        $uci = [];
        $position = $from;
        foreach (self::tokens($text) as $token) {
            $move = $this->find($position, $token);
            $uci[] = $move->toUci();
            $position = $position->apply($move);
        }

        return [$uci, $position];
    }

    /**
     * Coups possibles d'une même position (les réponses acceptées d'une question).
     *
     * @return list<string>
     *
     * @throws ValidationException
     */
    public function parseAlternatives(Position $at, string $text): array
    {
        return array_map(fn(string $token): string => $this->find($at, $token)->toUci(), self::tokens($text));
    }

    /** @param list<string> $uci coups légaux joués à la suite depuis $from */
    public function san(Position $from, array $uci): string
    {
        $san = [];
        $position = $from;
        foreach ($uci as $u) {
            $move = $this->find($position, $u);
            $san[] = $this->san->format($position, $move);
            $position = $position->apply($move);
        }

        return implode(' ', $san);
    }

    private function find(Position $p, string $token): Move
    {
        $wanted = self::bare($token);
        foreach ($this->moves->legalMoves($p) as $move) {
            if ($move->toUci() === $token || self::bare($this->san->format($p, $move)) === $wanted) {
                return $move;
            }
        }

        throw new ValidationException("coup « $token » illégal ou inconnu.");
    }

    /** @return list<string> */
    private static function tokens(string $text): array
    {
        $tokens = [];
        foreach (preg_split('/\s+/', trim($text)) ?: [] as $token) {
            $token = (string) preg_replace('/^\d+\.+/', '', $token);
            if ($token !== '') {
                $tokens[] = $token;
            }
        }

        return $tokens;
    }

    /** Forme de comparaison : sans annotation ni échec, roques en lettres, promotion avec « = ». */
    private static function bare(string $san): string
    {
        $san = rtrim($san, '+#!?');
        $san = str_replace('0', 'O', $san);

        return (string) preg_replace('/([a-h][18])([QRBN])$/', '$1=$2', $san);
    }
}
