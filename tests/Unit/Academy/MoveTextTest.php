<?php

declare(strict_types=1);

namespace LeCercle\Tests\Unit\Academy;

use LeCercle\Academy\MoveText;
use LeCercle\Chess\Position;
use LeCercle\Shared\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Coups saisis par l'administration : SAN anglaise (numéros permis) ou UCI, convertis en UCI. */
final class MoveTextTest extends TestCase
{
    private const START = 'rnbqkbnr/pppppppp/8/8/8/8/PPPPPPPP/RNBQKBNR w KQkq - 0 1';
    private const COULOIR = '6k1/5ppp/8/8/8/8/r4PPP/1R4K1 w - - 0 1';
    private const PROMOTION = 'k7/4P3/8/8/8/8/8/4K3 w - - 0 1';
    private const ROQUE = '4k3/8/8/8/8/8/8/4K2R w K - 0 1';
    private const DEUX_CAVALIERS = '4k3/8/8/8/8/5N2/8/1N2K3 w - - 0 1';

    /** @return iterable<string, array{string, string, list<string>}> */
    public static function typed(): iterable
    {
        yield 'numéros de coups' => [self::START, '1.e4 e5 2.Nf3', ['e2e4', 'e7e5', 'g1f3']];
        yield 'numéro noir et échec' => [self::START, '1.e4 e5 2.Nf3 2...Nc6 3.Nxe5', ['e2e4', 'e7e5', 'g1f3', 'b8c6', 'f3e5']];
        yield 'petit roque' => [self::ROQUE, 'O-O', ['e1g1']];
        yield 'petit roque en zéros' => [self::ROQUE, '0-0', ['e1g1']];
        yield 'promotion avec =' => [self::PROMOTION, 'e8=Q', ['e7e8q']];
        yield 'promotion sans =' => [self::PROMOTION, 'e8Q', ['e7e8q']];
        yield 'promotion en UCI' => [self::PROMOTION, 'e7e8q', ['e7e8q']];
        yield 'cavalier désigné' => [self::DEUX_CAVALIERS, 'Nbd2', ['b1d2']];
        yield 'mat et annotation' => [self::COULOIR, 'Rb8#!', ['b1b8']];
        yield 'aucun coup' => [self::START, '  ', []];
    }

    /** @param list<string> $expected */
    #[DataProvider('typed')]
    public function testParse(string $fen, string $text, array $expected): void
    {
        [$uci] = MoveText::standard()->parse(Position::fromFen($fen), $text);

        self::assertSame($expected, $uci);
    }

    public function testParseReturnsPositionAfter(): void
    {
        [, $after] = MoveText::standard()->parse(Position::fromFen(self::START), 'e4');

        self::assertSame('rnbqkbnr/pppppppp/8/8/4P3/8/PPPP1PPP/RNBQKBNR b KQkq e3 0 1', $after->toFen());
    }

    public function testIllegalTokenNamed(): void
    {
        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('« Ke5 »');

        MoveText::standard()->parse(Position::fromFen(self::START), 'e4 Ke5');
    }

    public function testParseAlternatives(): void
    {
        self::assertSame(['b1b8', 'b1b7'], MoveText::standard()->parseAlternatives(Position::fromFen(self::COULOIR), 'Rb8 Rb7'));
    }

    public function testSanRoundTrip(): void
    {
        self::assertSame('e4 e5 Nf3', MoveText::standard()->san(Position::fromFen(self::START), ['e2e4', 'e7e5', 'g1f3']));
    }
}
