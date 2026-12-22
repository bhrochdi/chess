<?php

declare(strict_types=1);

namespace LeCercle\Tests\Unit\Puzzle;

use LeCercle\Puzzle\Streak;
use PHPUnit\Framework\TestCase;

final class StreakTest extends TestCase
{
    public function testNoSolveMeansNoStreak(): void
    {
        $s = Streak::of([], '2026-12-22');

        self::assertSame([0, 0], [$s->current, $s->best]);
    }

    public function testConsecutiveDaysEndingTodayCount(): void
    {
        $s = Streak::of(['2026-12-22', '2026-12-21', '2026-12-20', '2026-12-17'], '2026-12-22');

        self::assertSame([3, 3], [$s->current, $s->best]);
    }

    public function testTheStreakSurvivesUntilTodayIsPlayed(): void
    {
        $s = Streak::of(['2026-12-21', '2026-12-20'], '2026-12-22');

        self::assertSame(2, $s->current, 'hier résolu : la série court encore');
    }

    public function testAMissedDayBreaksTheCurrentStreakButKeepsTheBest(): void
    {
        $s = Streak::of(['2026-12-20', '2026-12-19', '2026-12-18', '2026-12-17', '2026-12-10'], '2026-12-22');

        self::assertSame([0, 4], [$s->current, $s->best]);
    }

    public function testDaysCrossMonthAndYearBoundaries(): void
    {
        $s = Streak::of(['2027-01-01', '2026-12-31', '2026-12-30'], '2027-01-01');

        self::assertSame([3, 3], [$s->current, $s->best]);
    }

    public function testBestStreakMayBeOlderThanTheCurrentOne(): void
    {
        $s = Streak::of(['2026-12-22', '2026-12-18', '2026-12-17', '2026-12-16'], '2026-12-22');

        self::assertSame([1, 3], [$s->current, $s->best]);
    }
}
