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

    public function testFitToCapsUnfinished(): void
    {
        $p = new Progress('u1', 'lecon', 7, 2, 0, self::at('10:00:00'), self::at('10:01:00'), null);

        $fitted = $p->fitTo(5);

        self::assertSame(4, $fitted->stepReached);
        self::assertSame(0, $fitted->wrongAnswers);
    }

    public function testFitToKeepsFinished(): void
    {
        $p = new Progress('u1', 'lecon', 5, 0, 0, self::at('10:00:00'), self::at('10:01:00'), self::at('10:01:00'));

        self::assertSame(3, $p->fitTo(3)->stepReached);
        self::assertTrue($p->fitTo(3)->finished());
    }

    public function testFitToLeavesAFittingProgressAlone(): void
    {
        $p = new Progress('u1', 'lecon', 2, 1, 0, self::at('10:00:00'), self::at('10:01:00'), null);

        self::assertSame($p, $p->fitTo(5));
    }
}
