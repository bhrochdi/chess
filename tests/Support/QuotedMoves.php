<?php

declare(strict_types=1);

namespace LeCercle\Tests\Support;

use LeCercle\Academy\LessonFrames;
use LeCercle\Chess\Position;

/**
 * Les coups cités dans un texte (leçon ou article), lus puis rejoués par le moteur : un coup écrit ne vaut que s'il peut
 * se jouer, avec son numéro, son échec et son mat.
 *
 * @phpstan-type Quoted array{text: string, turn: string|null, san: string, mark: string, next: bool}
 */
final class QuotedMoves
{
    public const FRENCH = 'RDTFC';
    public const ENGLISH = 'KQRBN';

    /** @var array<string, array<string, string>> coups légaux des positions déjà rencontrées : plusieurs textes citent les mêmes */
    private static array $legal = [];

    private static ?LessonFrames $frames = null;

    /**
     * Les coups d'un texte, dans l'ordre. `turn` : numéro du coup et camp au trait, « 24w », null si le texte ne les donne
     * pas ; `san` : en notation anglaise, sans `mark`, qui est « + », « # » ou rien ; `next` : vrai pour un coup qui répond
     * au précédent (« 1. e4 e5 »). Une simple case (« e4 ») n'est lue comme un coup de pion que numérotée ou en réponse.
     *
     * @return list<Quoted>
     */
    public static function in(string $text, string $letters = self::FRENCH): array
    {
        $piece = "(?:[$letters][a-h]?[1-8]?x?|[a-h]x)[a-h][1-8](?:=[$letters])?|O-O(?:-O)?";
        $any = "$piece|[a-h][1-8](?:=[$letters])?";
        preg_match_all(
            "/(?<![\\p{L}\\d])(?:(\\d+)(\\.{1,3})\\s?($any)([+#]?)(?:[?!]*\\s($any)([+#]?)(?![\\p{L}\\d]))?|($piece)([+#]?))/u",
            $text,
            $found,
            PREG_SET_ORDER | PREG_UNMATCHED_AS_NULL,
        );
        $san = static fn(string $move): string => strtr($move, array_combine(str_split($letters), str_split(self::ENGLISH)));
        $moves = [];
        foreach ($found as [$whole, $number, $dots, $move, $mark, $reply, $replyMark, $alone, $aloneMark]) {
            if ($move === null) {
                $moves[] = ['text' => (string) $whole, 'turn' => null, 'san' => $san((string) $alone), 'mark' => (string) $aloneMark, 'next' => false];
                continue;
            }
            $moves[] = ['text' => (string) $whole, 'turn' => $number . ($dots === '.' ? 'w' : 'b'), 'san' => $san($move), 'mark' => (string) $mark, 'next' => false];
            if ($reply !== null) {
                $moves[] = ['text' => (string) $whole, 'turn' => $dots === '.' ? $number . 'b' : ((int) $number + 1) . 'w', 'san' => $san($reply), 'mark' => (string) $replyMark, 'next' => true];
            }
        }

        return $moves;
    }

    /**
     * Rejoue les coups numérotés d'un texte. Chacun se joue dans la position que le précédent vient de donner, sinon dans
     * une position déjà connue où c'est son tour ; celles qu'il ouvre permettent d'en rejouer d'autres.
     *
     * @param list<Quoted> $moves
     * @param list<Position> $known
     * @return array{list<Position>, Position|null, string|null} toutes les positions connues, la dernière jouée et son coup (UCI)
     */
    public static function walk(array $moves, array $known): array
    {
        $byFen = [];
        foreach ($known as $position) {
            $byFen[$position->toFen()] = $position;
        }
        do {
            $before = \count($byFen);
            $current = $last = null;
            foreach ($moves as $move) {
                $played = $move['turn'] === null ? null : self::find($move, $current === null ? [] : [$current])
                    ?? ($move['next'] ? null : self::find($move, array_reverse($byFen)));
                if ($move['turn'] === null) {
                    continue;
                }
                [$current, $last] = $played ?? [null, null];
                if ($current !== null) {
                    $byFen[$current->toFen()] ??= $current;
                }
            }
        } while (\count($byFen) > $before);

        return [array_values($byFen), $current, $last];
    }

    /**
     * Vrai si le coup peut se jouer dans l'une des positions, à son tour. Une marque écrite doit être exacte ; rien n'est
     * exigé d'un coup qui n'en porte pas.
     *
     * @param Quoted $move
     * @param list<Position> $positions
     */
    public static function canBePlayed(array $move, array $positions): bool
    {
        return self::find($move, $positions) !== null;
    }

    /**
     * @param list<string> $line notation anglaise complète, avec les marques
     * @return list<Position>|null les positions de la suite ; null si un coup ne peut pas se jouer tel qu'il est écrit
     */
    public static function replay(Position $position, array $line): ?array
    {
        $positions = [];
        foreach ($line as $san) {
            $uci = array_search($san, self::legal($position), true);
            $position = $uci === false ? null : self::frames()->after($position, $uci);
            if ($position === null) {
                return null;
            }
            $positions[] = $position;
        }

        return $positions;
    }

    /** @return array<string, string> coups légaux, UCI vers notation algébrique anglaise */
    public static function legal(Position $position): array
    {
        return self::$legal[$position->toFen()] ??= self::frames()->legalSan($position);
    }

    /**
     * @param Quoted $move
     * @param array<Position> $positions
     * @return array{Position, string}|null la position après le coup, et le coup (UCI)
     */
    private static function find(array $move, array $positions): ?array
    {
        foreach ($positions as $position) {
            $fen = explode(' ', $position->toFen());
            if ($move['turn'] !== null && $move['turn'] !== $fen[5] . $fen[1]) {
                continue;
            }
            foreach (self::legal($position) as $uci => $legal) {
                if ($move['mark'] === '' ? rtrim($legal, '+#') === $move['san'] : $legal === $move['san'] . $move['mark']) {
                    $after = self::frames()->after($position, $uci);

                    return $after === null ? null : [$after, $uci];
                }
            }
        }

        return null;
    }

    private static function frames(): LessonFrames
    {
        return self::$frames ??= LessonFrames::standard();
    }
}
