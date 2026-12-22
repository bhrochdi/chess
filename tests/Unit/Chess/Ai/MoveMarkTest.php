<?php

declare(strict_types=1);

namespace LeCercle\Tests\Unit\Chess\Ai;

use LeCercle\Chess\Ai\MoveMark;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class MoveMarkTest extends TestCase
{
    /** @return iterable<string, array{int, MoveMark, string}> */
    public static function losses(): iterable
    {
        yield 'rien' => [0, MoveMark::None, ''];
        yield 'sous le seuil' => [99, MoveMark::None, ''];
        yield 'imprécision' => [100, MoveMark::Inaccuracy, '?!'];
        yield 'erreur' => [250, MoveMark::Mistake, '?'];
        yield 'gaffe' => [500, MoveMark::Blunder, '??'];
        yield 'mat manqué' => [1_999, MoveMark::Blunder, '??'];
    }

    #[DataProvider('losses')]
    public function testMarksTheLoss(int $loss, MoveMark $mark, string $text): void
    {
        self::assertSame($mark, MoveMark::forLoss($loss));
        self::assertSame($text, $mark->value);
    }
}
