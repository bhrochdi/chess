<?php

declare(strict_types=1);

namespace LeCercle\Infra\Pages;

use LeCercle\Chess\AttackDetector;
use LeCercle\Chess\Color;
use LeCercle\Chess\Piece;
use LeCercle\Chess\PieceType;
use LeCercle\Chess\Position;
use LeCercle\Chess\Square;

/**
 * Échiquier d'une page publique, dessiné en SVG par le serveur : lisible sans JavaScript, dans les couleurs du
 * thème (public/css/pages.css). Les pièces sont celles de l'application ; un lecteur d'écran lit leurs cases.
 */
final readonly class BoardDiagram
{
    private const CELL = 50;
    /** Bande des chiffres, à gauche, et des lettres, dessous. */
    private const MARGIN = 16;

    private const BASE = '<path d="M17 29H31L30 33H18Z"/>'
        . '<path d="M18 33H30C31 37 36 36 39 39L40 42H8L9 39C12 36 17 37 18 33Z"/>';

    /** Dessins de public/js/core/util.js (PIECE_SHAPES), sur une grille de 48 : BoardDiagramTest vérifie qu'ils sont identiques. */
    private const SHAPES = [
        'P' => '<circle cx="24" cy="13" r="6.5"/>'
            . '<path d="M21 19Q18 22 18 25L20 27Q20 32 16 35H32Q28 32 28 27L30 25Q30 22 27 19Z"/>'
            . '<path d="M16 35H32Q36 36 37 41H11Q12 36 16 35Z"/>'
            . '<path class="piece-svg-detail" d="M17 37H31"/>',
        'N' => '<path d="M12 33Q13 27 20 22L14 24L8 22L10 17L18 10L20 4L24 8L29 6 Q39 14 37 26L35 34H13Z"/>'
            . '<path d="M13 34H35L39 41H9Z"/>'
            . '<path class="piece-svg-detail" d="M27 12Q33 16 32 24M17 37H33M12 20L14 19M19 15L21 14"/>',
        'R' => '<path d="M11 8H17V13H21V8H27V13H31V8H37V18L32 22H16L11 18Z"/>'
            . '<path d="M17 22H31L32 33H16Z"/><path d="M15 33H33L37 37L39 42H9L11 37Z"/>'
            . '<path class="piece-svg-detail" d="M14 17H34M14 37H34"/>',
        'Q' => '<path d="M10 13L18 20L17 9L24 18L31 9L30 20L38 13L32 29H16Z"/>'
            . '<g><circle cx="9" cy="12" r="2"/><circle cx="17" cy="8" r="2"/>'
            . '<circle cx="24" cy="6" r="2.5"/><circle cx="31" cy="8" r="2"/><circle cx="39" cy="12" r="2"/></g>'
            . '<path d="M24 9L21 15L24 18L27 15Z"/>' . self::BASE
            . '<path class="piece-svg-detail" d="M16 25Q24 23 32 25M17 29H31M19 33H29"/>',
        'B' => '<circle cx="24" cy="6.5" r="2.8"/>'
            . '<path d="M17 29C9 22 17 15 24 9C31 15 39 22 31 29Z"/>' . self::BASE
            . '<path class="piece-svg-detail" d="M30 15L23 23M17.5 29H30.5M18.5 33H29.5"/>',
        'K' => '<circle cx="24" cy="9.3" r="2.8"/>'
            . '<path d="M17 29C11 25 9.5 18.5 13.5 15.5C17 13 21.5 15 24 19.5C26.5 15 31 13 34.5 15.5C38.5 18.5 37 25 31 29Z"/>'
            . '<path d="M24 24C20.5 20 20.5 16 22 13.5C23 12.2 25 12.2 26 13.5C27.5 16 27.5 20 24 24Z"/>' . self::BASE
            . '<path class="piece-svg-detail" d="M15 24.5C20.5 22.8 27.5 22.8 33 24.5M17.5 29H30.5M18.5 33H29.5"/>',
    ];

    /** Ordre des pièces dans le texte lu par un lecteur d'écran. */
    private const ORDER = ['K', 'Q', 'R', 'B', 'N', 'P'];

    /**
     * @param ?string $last dernier coup (UCI), dont les deux cases sont marquées
     *
     * @throws \InvalidArgumentException position ou coup mal formés
     */
    public static function svg(string $fen, ?string $last = null, bool $flipped = false, Language $lang = Language::French): string
    {
        $position = Position::fromFen($fen);
        $id = 'e' . hash('crc32b', $fen . $last);
        $dark = $marks = $pieces = $coordinates = '';
        $symbols = [];

        for ($i = 0; $i < 64; ++$i) {
            $square = Square::fromIndex($i);
            [$x, $y] = self::corner($square, $flipped);
            if (($square->file() + $square->rank()) % 2 === 0) {
                $dark .= self::cell($x, $y);
            }
            $piece = $position->pieceAt($square);
            if ($piece !== null) {
                $name = $id . $piece->color->value . $piece->type->value;
                $symbols[$name] ??= self::symbol($name, $piece);
                $pieces .= '<use href="#' . $name . '" x="' . ($x + 4) . '" y="' . ($y + 4) . '" width="42" height="42"/>';
            }
        }
        foreach ($last === null ? [] : [substr($last, 0, 2), substr($last, 2, 2)] as $name) {
            $square = Square::fromAlgebraic($name);
            $marks .= '<path class="bd-last' . (($square->file() + $square->rank()) % 2 === 0 ? ' bd-last-dark' : '')
                . '" d="' . self::cell(...self::corner($square, $flipped)) . '"/>';
        }
        $king = $position->kingSquare($position->sideToMove());
        if ($king !== null && (new AttackDetector())->isInCheck($position, $position->sideToMove())) {
            $marks .= '<path class="bd-check" d="' . self::cell(...self::corner($king, $flipped)) . '"/>';
        }
        for ($i = 0; $i < 8; ++$i) {
            $middle = $i * self::CELL + 25;
            $coordinates .= '<text x="7" y="' . ($middle + 4) . '">' . ($flipped ? $i + 1 : 8 - $i) . '</text>'
                . '<text x="' . (self::MARGIN + $middle) . '" y="413">' . 'abcdefgh'[$flipped ? 7 - $i : $i] . '</text>';
        }

        return '<svg class="board" viewBox="0 0 416 416" role="img" aria-label="'
            . PageLayout::e(self::describe($position, $lang)) . '"><defs>' . implode('', $symbols) . '</defs>'
            . '<path class="bd-light" d="M16 0h400v400h-400z"/>'
            . '<path class="bd-dark" d="' . $dark . '"/>' . $marks . $pieces . '<g class="bd-names">' . $coordinates . '</g></svg>';
    }

    /**
     * Remplace dans un article chaque <figure data-fen="…"> par l'échiquier de cette position, au-dessus de sa
     * légende. Attributs facultatifs : data-last="e2e4", le dernier coup ; data-side="black", les Noirs en bas.
     */
    public static function inArticle(string $html, Language $lang = Language::French): string
    {
        return (string) preg_replace_callback(
            '/<figure data-fen="([^"]+)"(?: data-last="([a-h][1-8][a-h][1-8])")?( data-side="black")?>/',
            static fn(array $m): string => '<figure class="diagram">'
                . self::svg($m[1], ($m[2] ?? '') === '' ? null : $m[2], ($m[3] ?? '') !== '', $lang),
            $html,
        );
    }

    /** @return array{int, int} coin supérieur gauche de la case */
    private static function corner(Square $s, bool $flipped): array
    {
        return [
            self::MARGIN + self::CELL * ($flipped ? 7 - $s->file() : $s->file()),
            self::CELL * ($flipped ? $s->rank() : 7 - $s->rank()),
        ];
    }

    private static function cell(int $x, int $y): string
    {
        return "M$x {$y}h50v50h-50z";
    }

    private static function symbol(string $id, Piece $piece): string
    {
        return '<symbol id="' . $id . '" viewBox="0 0 48 48"><g class="bd-piece' . ($piece->color === Color::White ? ' piece-svg-white' : '') . '">'
            . self::SHAPES[$piece->type->value] . '</g></symbol>';
    }

    /** « Échiquier. Blancs : roi e1, dame h5, tours a1, h1… Noirs : … Trait aux Blancs. » */
    private static function describe(Position $position, Language $lang): string
    {
        $text = $lang->tx('Échiquier.');
        foreach ([[Color::White, $lang->tx('Blancs : {0}.')], [Color::Black, $lang->tx('Noirs : {0}.')]] as [$color, $side]) {
            $groups = [];
            foreach (self::ORDER as $letter) {
                $squares = [];
                for ($i = 0; $i < 64; ++$i) {
                    $piece = $position->pieceAt(Square::fromIndex($i));
                    if ($piece !== null && $piece->color === $color && $piece->type === PieceType::from($letter)) {
                        $squares[] = Square::fromIndex($i)->toAlgebraic();
                    }
                }
                if ($squares !== []) {
                    $groups[] = self::pieces($letter, \count($squares), $lang) . ' ' . implode(', ', $squares);
                }
            }
            $text .= ' ' . strtr($side, ['{0}' => implode($lang->tx(' ; '), $groups)]);
        }

        return $text . ' ' . ($position->sideToMove() === Color::White ? $lang->tx('Trait aux Blancs.') : $lang->tx('Trait aux Noirs.'));
    }

    private static function pieces(string $letter, int $count, Language $lang): string
    {
        return match ($letter) {
            'K' => $lang->txn($count, 'roi', 'rois'),
            'Q' => $lang->txn($count, 'dame', 'dames'),
            'R' => $lang->txn($count, 'tour', 'tours'),
            'B' => $lang->txn($count, 'fou', 'fous'),
            'N' => $lang->txn($count, 'cavalier', 'cavaliers'),
            default => $lang->txn($count, 'pion', 'pions'),
        };
    }
}
