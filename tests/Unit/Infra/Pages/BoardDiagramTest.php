<?php

declare(strict_types=1);

namespace LeCercle\Tests\Unit\Infra\Pages;

use LeCercle\Infra\Pages\BoardDiagram;
use LeCercle\Infra\Pages\Language;
use PHPUnit\Framework\TestCase;

final class BoardDiagramTest extends TestCase
{
    private const MATE = '1R4k1/5ppp/8/8/8/8/5PPP/6K1 b - - 1 1';

    public function testDrawsPiecesLastMoveAndCheck(): void
    {
        $svg = BoardDiagram::svg(self::MATE, 'b1b8');

        self::assertSame(9, substr_count($svg, '<use '));
        self::assertSame(5, substr_count($svg, '<symbol '), 'un dessin par sorte de pièce présente');
        self::assertSame(2, substr_count($svg, 'class="bd-last'));
        self::assertStringContainsString('class="bd-check" d="M316 0h50v50h-50z"', $svg);
        self::assertStringContainsString(
            'aria-label="Échiquier. Blancs : roi g1 ; tour b8 ; pions f2, g2, h2. Noirs : roi g8 ; pions f7, g7, h7. Trait aux Noirs."',
            $svg,
        );
        self::assertNotFalse(simplexml_load_string($svg), 'SVG bien formé');
    }

    public function testTheBoardIsDescribedInEnglish(): void
    {
        self::assertStringContainsString(
            'aria-label="Chessboard. White: king g1; rook b8; pawns f2, g2, h2. Black: king g8; pawns f7, g7, h7. Black to move."',
            BoardDiagram::svg(self::MATE, lang: Language::English),
        );
    }

    public function testBlackSideTurnsTheBoard(): void
    {
        $svg = BoardDiagram::svg(self::MATE, null, true);

        // Le roi g8 passe en bas, deuxième colonne ; plus de coup marqué.
        self::assertStringContainsString('class="bd-check" d="M66 350h50v50h-50z"', $svg);
        self::assertStringNotContainsString('bd-last', $svg);
        self::assertStringContainsString('<text x="41" y="413">h</text>', $svg);
    }

    public function testNoInlineStyleForThePageCsp(): void
    {
        self::assertSame(0, preg_match('/\sstyle=|<style|<script/', BoardDiagram::svg(self::MATE)));
    }

    public function testBrokenPositionIsRefused(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        BoardDiagram::svg('pas une position');
    }

    public function testArticleFiguresKeepTheirCaptionAndSide(): void
    {
        $html = BoardDiagram::inArticle('<p>a</p><figure data-fen="' . self::MATE . '" data-side="black"><figcaption>Mat.</figcaption></figure><p>b</p>');

        self::assertStringStartsWith('<p>a</p><figure class="diagram"><svg', $html);
        self::assertStringEndsWith('</svg><figcaption>Mat.</figcaption></figure><p>b</p>', $html);
        self::assertStringContainsString('<text x="41" y="413">h</text>', $html);
    }

    /** Les pièces du serveur sont celles de l'application, trait pour trait. */
    public function testShapesMatchTheApplication(): void
    {
        $js = (string) file_get_contents(__DIR__ . '/../../../../public/js/core/util.js');
        self::assertSame(1, preg_match('/const PIECE_BASE = `(.*?)`;/s', $js, $base));
        self::assertSame(1, preg_match('/const PIECE_SHAPES = \{(.*?)\n\};/s', $js, $shapes));
        $flat = static fn(string $s): string => (string) preg_replace('/\s+/', '', $s);
        $svg = $flat(BoardDiagram::svg('rnbqkbnr/pppppppp/8/8/8/8/PPPPPPPP/RNBQKBNR w KQkq - 0 1'));

        $found = preg_match_all('/^  ([PNBRQK]): (.*?)(?=,\s*(?:\n  [PNBRQK]:|\z))/ms', $shapes[1] ?? '', $m, PREG_SET_ORDER);
        self::assertSame(6, $found);
        foreach ($m as [, $letter, $code]) {
            $shape = str_replace('`+PIECE_BASE+`', $flat($base[1] ?? ''), $flat($code));
            self::assertStringContainsString('>' . trim($shape, '`') . '</g></symbol>', $svg, $letter);
        }
    }
}
