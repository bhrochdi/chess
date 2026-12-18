<?php

declare(strict_types=1);

namespace LeCercle\Tests\Unit\User;

use LeCercle\Chess\Result;
use LeCercle\User\Elo;
use PHPUnit\Framework\TestCase;

final class EloTest extends TestCase
{
    public function testEqualRatingsDrawDoesNotChangeAnything(): void
    {
        self::assertSame([1200, 1200], Elo::update(1200, 1200, Result::Draw));
    }

    public function testEqualRatingsWhiteWinsHalfTheKFactorEachWay(): void
    {
        self::assertSame([1216, 1184], Elo::update(1200, 1200, Result::WhiteWins));
    }

    public function testEqualRatingsBlackWins(): void
    {
        self::assertSame([1184, 1216], Elo::update(1200, 1200, Result::BlackWins));
    }

    public function testFavouriteWinningGainsLittle(): void
    {
        self::assertSame([1408, 1192], Elo::update(1400, 1200, Result::WhiteWins));
    }

    public function testFavouriteLosingCostsMuchMore(): void
    {
        self::assertSame([1376, 1224], Elo::update(1400, 1200, Result::BlackWins));
    }

    public function testTotalPointsExchangedIsAlwaysZero(): void
    {
        foreach ([Result::WhiteWins, Result::BlackWins, Result::Draw] as $result) {
            [$white, $black] = Elo::update(1532, 987, $result);
            self::assertSame(1532 + 987, $white + $black);
        }
    }
}
