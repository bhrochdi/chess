<?php

declare(strict_types=1);

namespace LeCercle\Tests\Unit\Academy;

use LeCercle\Academy\Progress;
use PHPUnit\Framework\TestCase;

final class ProgressTest extends TestCase
{
    private static function at(string $time): \DateTimeImmutable
    {
        return new \DateTimeImmutable("2026-12-03 $time", new \DateTimeZone('UTC'));
    }

    public function testStartIsStepZero(): void
    {
        $p = Progress::start('u1', 'lecon', self::at('10:00:00'));

        self::assertSame(0, $p->stepReached);
        self::assertSame(0, $p->wrongAnswers);
        self::assertSame(0, $p->solutionsShown);
        self::assertEquals(self::at('10:00:00'), $p->startedAt);
        self::assertEquals(self::at('10:00:00'), $p->updatedAt);
        self::assertFalse($p->finished());
    }

    public function testWrongCountsAndUnlockNextResetsIt(): void
    {
        $p = Progress::start('u1', 'lecon', self::at('10:00:00'))->wrong(self::at('10:01:00'))->wrong(self::at('10:02:00'));
        self::assertSame(2, $p->wrongAnswers);
        self::assertEquals(self::at('10:02:00'), $p->updatedAt);

        $p = $p->unlockNext(3, self::at('10:03:00'));
        self::assertSame(1, $p->stepReached);
        self::assertSame(0, $p->wrongAnswers);
        self::assertEquals(self::at('10:03:00'), $p->updatedAt);
        self::assertFalse($p->finished());
    }

    public function testReachingCountFinishes(): void
    {
        $p = Progress::start('u1', 'lecon', self::at('10:00:00'))->unlockNext(2, self::at('10:01:00'))->unlockNext(2, self::at('10:02:00'));

        self::assertSame(2, $p->stepReached);
        self::assertTrue($p->finished());
        self::assertEquals(self::at('10:02:00'), $p->finishedAt);
    }

    public function testFinishedAtNeverMovesOrClears(): void
    {
        $p = Progress::start('u1', 'lecon', self::at('10:00:00'))->unlockNext(1, self::at('10:01:00'));
        $p = $p->restart(self::at('11:00:00'));
        self::assertSame(0, $p->stepReached);
        self::assertTrue($p->finished());

        $p = $p->unlockNext(1, self::at('12:00:00'));
        self::assertEquals(self::at('10:01:00'), $p->finishedAt);
    }

    public function testRevealedCountsAndUnlocks(): void
    {
        $p = Progress::start('u1', 'lecon', self::at('10:00:00'))->wrong(self::at('10:01:00'))->revealed(3, self::at('10:02:00'));

        self::assertSame(1, $p->solutionsShown);
        self::assertSame(1, $p->stepReached);
        self::assertSame(0, $p->wrongAnswers);
    }

    public function testUnlockNextStopsAtCount(): void
    {
        $p = Progress::start('u1', 'lecon', self::at('10:00:00'))->unlockNext(1, self::at('10:01:00'))->unlockNext(1, self::at('10:02:00'));

        self::assertSame(1, $p->stepReached);
    }
}
