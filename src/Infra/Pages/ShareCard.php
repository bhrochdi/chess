<?php

declare(strict_types=1);

namespace LeCercle\Infra\Pages;

/**
 * Image de partage 1200 × 630 (Open Graph, Twitter) d'une partie, d'un tournoi ou d'un article : la carte du site,
 * dont la colonne de texte, d'une seule couleur, reçoit le titre de la page. Les textes viennent du serveur, jamais de
 * la requête.
 * Nécessite l'extension GD avec FreeType ; sans elle, les pages gardent l'image fixe du site.
 */
final class ShareCard
{
    public const WIDTH = 1200;
    public const HEIGHT = 630;

    /** Zone de texte, entre le logo et l'adresse du site, à gauche du cavalier. */
    private const PANEL = ['x0' => 56, 'x1' => 632, 'y0' => 150, 'y1' => 525];
    private const TEXT_X = 72;
    private const TEXT_WIDTH = 540;
    /** Tailles essayées pour le titre, de la plus grande à la plus petite. */
    private const TITLE_SIZES = [50, 44, 38];
    private const TITLE_LINES = 3;
    private const LINE_HEIGHT = 1.24;

    public function __construct(private readonly string $background, private readonly string $font, private readonly string $titleFont) {}

    public static function supported(): bool
    {
        return \function_exists('imagettftext') && \function_exists('imagecreatefromjpeg') && \function_exists('imagejpeg');
    }

    public function available(): bool
    {
        return self::supported() && is_file($this->background) && is_file($this->font) && is_file($this->titleFont);
    }

    /** @return string JPEG */
    public function jpeg(string $kicker, string $title, string $subtitle): string
    {
        $image = imagecreatefromjpeg($this->background);
        if ($image === false) {
            throw new \RuntimeException('Image de fond illisible.');
        }
        // Le fond est uni sous le texte : la couleur du bord recouvre l'ancien.
        ['x0' => $x0, 'x1' => $x1, 'y0' => $y0, 'y1' => $y1] = self::PANEL;
        imagefilledrectangle($image, $x0, $y0, $x1, $y1, (int) imagecolorat($image, $x0 - 8, $y0));

        // Cobalt, encre et texte courant du thème clair (public/css/tokens.css).
        $kickerColor = (int) imagecolorallocate($image, 0x10, 0x31, 0xC9);
        $titleColor = (int) imagecolorallocate($image, 0x18, 0x17, 0x15);
        $subColor = (int) imagecolorallocate($image, 0x4A, 0x40, 0x37);

        $y = $y0 + 36;
        imagettftext($image, 18, 0, self::TEXT_X, $y, $kickerColor, $this->titleFont, $this->fit($kicker, 18, self::TEXT_WIDTH, $this->titleFont));
        $y += 28;
        ['size' => $size, 'lines' => $lines] = $this->titleLayout($title);
        foreach ($lines as $line) {
            $y += (int) round($size * self::LINE_HEIGHT);
            imagettftext($image, $size, 0, self::TEXT_X, $y, $titleColor, $this->titleFont, $line);
        }
        $y += 56;
        foreach ($this->clamp($this->wrap($subtitle, 22, self::TEXT_WIDTH, $this->font), 2, 22, $this->font) as $line) {
            imagettftext($image, 22, 0, self::TEXT_X, $y, $subColor, $this->font, $line);
            $y += 36;
        }

        ob_start();
        imagejpeg($image, null, 85);

        return (string) ob_get_clean();
    }

    /**
     * Mise en page du titre : la plus grande taille où il tient en entier sur trois lignes. Un titre trop long
     * même à la plus petite taille garde trois lignes, la dernière finissant par une ellipse.
     *
     * @return array{size: int, lines: list<string>}
     */
    public function titleLayout(string $title): array
    {
        foreach (self::TITLE_SIZES as $size) {
            $wrapped = $this->wrap($title, $size, self::TEXT_WIDTH, $this->titleFont);
            if (\count($wrapped) <= self::TITLE_LINES) {
                return ['size' => $size, 'lines' => $wrapped];
            }
        }
        $size = self::TITLE_SIZES[\count(self::TITLE_SIZES) - 1];

        return ['size' => $size, 'lines' => $this->clamp($this->wrap($title, $size, self::TEXT_WIDTH, $this->titleFont), self::TITLE_LINES, $size, $this->titleFont)];
    }

    /**
     * Garde $max lignes ; s'il en restait, la dernière finit par une ellipse.
     *
     * @param list<string> $lines
     *
     * @return list<string>
     */
    private function clamp(array $lines, int $max, int $size, string $font): array
    {
        if (\count($lines) <= $max) {
            return $lines;
        }

        return [...\array_slice($lines, 0, $max - 1), $this->fit($lines[$max - 1] . '…', $size, self::TEXT_WIDTH, $font)];
    }

    private function width(string $text, int $size, string $font): int
    {
        $box = imagettfbbox($size, 0, $font, $text);

        return $box === false ? 0 : (int) abs($box[2] - $box[0]);
    }

    /** @return list<string> */
    private function wrap(string $text, int $size, int $max, string $font): array
    {
        $lines = [];
        $line = '';
        foreach (preg_split('/\s+/u', trim($text), -1, PREG_SPLIT_NO_EMPTY) ?: [] as $word) {
            $try = $line === '' ? $word : $line . ' ' . $word;
            if ($line !== '' && $this->width($try, $size, $font) > $max) {
                $lines[] = $line;
                $line = $word;
            } else {
                $line = $try;
            }
        }
        if ($line !== '') {
            $lines[] = $line;
        }
        // Une ligne ou un mot trop long est tronqué plutôt que de déborder sur le cavalier.
        return array_map(fn(string $l): string => $this->fit($l, $size, $max, $font), $lines);
    }

    private function fit(string $text, int $size, int $max, string $font): string
    {
        if ($this->width($text, $size, $font) <= $max) {
            return $text;
        }
        while (mb_strlen($text) > 1) {
            $text = rtrim(mb_substr($text, 0, -1));
            if ($this->width($text . '…', $size, $font) <= $max) {
                return $text . '…';
            }
        }

        return '…';
    }
}
