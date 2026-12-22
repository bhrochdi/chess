<?php

declare(strict_types=1);

namespace LeCercle\Chess\Ai;

/** Jugement d'un coup d'après la perte de note qu'il cause : les annotations usuelles `?!`, `?` et `??`. */
enum MoveMark: string
{
    case None = '';
    case Inaccuracy = '?!';
    case Mistake = '?';
    case Blunder = '??';

    /** Pertes minimales, en centipions (un pion vaut 100). */
    public const INACCURACY_FROM = 100;
    public const MISTAKE_FROM = 250;
    public const BLUNDER_FROM = 500;

    public static function forLoss(int $loss): self
    {
        return match (true) {
            $loss >= self::BLUNDER_FROM => self::Blunder,
            $loss >= self::MISTAKE_FROM => self::Mistake,
            $loss >= self::INACCURACY_FROM => self::Inaccuracy,
            default => self::None,
        };
    }
}
