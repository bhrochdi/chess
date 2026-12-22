<?php

declare(strict_types=1);

namespace LeCercle\Puzzle;

/** Série de jours consécutifs résolus. */
final readonly class Streak
{
    public function __construct(public int $current, public int $best) {}

    /**
     * @param list<string> $daysNewestFirst jours résolus « AAAA-MM-JJ », sans doublon
     * @param string       $today           jour courant ; une série reste « en cours » tant qu'hier est résolu, même si
     *                                      aujourd'hui ne l'est pas encore
     */
    public static function of(array $daysNewestFirst, string $today): self
    {
        $current = 0;
        $best = 0;
        $run = 0;
        $previous = null;
        foreach ($daysNewestFirst as $day) {
            $run = $previous !== null && self::dayBefore($previous) === $day ? $run + 1 : 1;
            $best = max($best, $run);
            $previous = $day;
        }
        if ($daysNewestFirst !== []) {
            $newest = $daysNewestFirst[0];
            if ($newest === $today || $newest === self::dayBefore($today)) {
                $current = 1;
                for ($i = 1; $i < \count($daysNewestFirst) && self::dayBefore($daysNewestFirst[$i - 1]) === $daysNewestFirst[$i]; ++$i) {
                    ++$current;
                }
            }
        }

        return new self($current, $best);
    }

    private static function dayBefore(string $day): string
    {
        return (new \DateTimeImmutable($day . ' 00:00:00', new \DateTimeZone('UTC')))->modify('-1 day')->format('Y-m-d');
    }
}
