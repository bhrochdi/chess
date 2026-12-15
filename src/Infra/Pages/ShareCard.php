<?php

declare(strict_types=1);

namespace LeCercle\Infra\Pages;

/**
 * Image de partage 1200 × 630 (Open Graph, Twitter) d'une partie, d'un tournoi ou d'un article : la carte du site,
 * dont la zone de texte est repeinte avec le titre de la page. Les textes viennent du serveur, jamais de la requête.
 * Nécessite l'extension GD avec FreeType ; sans elle, les pages gardent l'image fixe du site.
 */
final class ShareCard
{
    public const WIDTH = 1200;
    public const HEIGHT = 630;

    private const PANEL = ['x0' => 40, 'x1' => 610, 'y0' => 200, 'y1' => 440];
    private const TEXT_X = 74;
    private const TEXT_WIDTH = 520;
    /** Tailles essayées pour le titre, de la plus grande à la plus petite. */
    private const TITLE_SIZES = [50, 44, 38];
    private const TITLE_LINES = 3;
    private const LINE_HEIGHT = 1.24;

    public function __construct(private readonly string $background, private readonly string $font) {}

    public static function supported(): bool
    {
        return \function_exists('imagettftext') && \function_exists('imagecreatefromjpeg') && \function_exists('imagejpeg');
    }

    public function available(): bool
    {
        return self::supported() && is_file($this->background) && is_file($this->font);
    }

    /** @return string JPEG */
    public function jpeg(string $kicker, string $title, string $subtitle): string
    {
        $image = imagecreatefromjpeg($this->background);
        if ($image === false) {
            throw new \RuntimeException('Image de fond illisible.');
        }
        $this->clearPanel($image);

        $kickerColor = (int) imagecolorallocate($image, 201, 184, 214);
        $titleColor = (int) imagecolorallocate($image, 246, 232, 252);
        $subColor = (int) imagecolorallocate($image, 214, 196, 226);

        $y = self::PANEL['y0'] + 36;
        imagettftext($image, 20, 0, self::TEXT_X, $y, $kickerColor, $this->font, mb_strtoupper($this->fit($kicker, 20, self::TEXT_WIDTH)));
        $y += 28;
        ['size' => $size, 'lines' => $lines] = $this->titleLayout($title);
        foreach ($lines as $line) {
            $y += (int) round($size * self::LINE_HEIGHT);
            imagettftext($image, $size, 0, self::TEXT_X, $y, $titleColor, $this->font, $line);
        }
        $y += 46;
        foreach (\array_slice($this->wrap($subtitle, 26, self::TEXT_WIDTH), 0, 2) as $line) {
            imagettftext($image, 26, 0, self::TEXT_X, $y, $subColor, $this->font, $line);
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
            $wrapped = $this->wrap($title, $size, self::TEXT_WIDTH);
            if (\count($wrapped) <= self::TITLE_LINES) {
                return ['size' => $size, 'lines' => $wrapped];
            }
        }
        $size = self::TITLE_SIZES[\count(self::TITLE_SIZES) - 1];
        $wrapped = $this->wrap($title, $size, self::TEXT_WIDTH);
        $lines = \array_slice($wrapped, 0, self::TITLE_LINES - 1);
        $lines[] = $this->fit(($wrapped[self::TITLE_LINES - 1] ?? '') . '…', $size, self::TEXT_WIDTH);

        return ['size' => $size, 'lines' => $lines];
    }

    /** Efface le texte du fond : chaque ligne reprend un dégradé entre les couleurs des deux bords du panneau. */
    private function clearPanel(\GdImage $image): void
    {
        ['x0' => $x0, 'x1' => $x1, 'y0' => $y0, 'y1' => $y1] = self::PANEL;
        for ($y = $y0; $y < $y1; $y++) {
            $left = $this->rgb($image, $x0 - 8, $y);
            $right = $this->rgb($image, $x1 + 8, $y);
            for ($x = $x0; $x < $x1; $x++) {
                $t = ($x - $x0) / ($x1 - $x0);
                // Couleur vraie (0xRRGGBB) posée directement : pas d'allocation de palette par pixel.
                $color = ((int) round($left[0] + ($right[0] - $left[0]) * $t) << 16)
                    | ((int) round($left[1] + ($right[1] - $left[1]) * $t) << 8)
                    | (int) round($left[2] + ($right[2] - $left[2]) * $t);
                imagesetpixel($image, $x, $y, $color);
            }
        }
    }

    /** @return array{int, int, int} */
    private function rgb(\GdImage $image, int $x, int $y): array
    {
        $c = imagecolorat($image, $x, $y);

        return [($c >> 16) & 0xFF, ($c >> 8) & 0xFF, $c & 0xFF];
    }

    private function width(string $text, int $size): int
    {
        $box = imagettfbbox($size, 0, $this->font, $text);

        return $box === false ? 0 : (int) abs($box[2] - $box[0]);
    }

    /** @return list<string> */
    private function wrap(string $text, int $size, int $max): array
    {
        $lines = [];
        $line = '';
        foreach (preg_split('/\s+/u', trim($text), -1, PREG_SPLIT_NO_EMPTY) ?: [] as $word) {
            $try = $line === '' ? $word : $line . ' ' . $word;
            if ($line !== '' && $this->width($try, $size) > $max) {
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
        return array_map(fn(string $l): string => $this->fit($l, $size, $max), $lines);
    }

    private function fit(string $text, int $size, int $max): string
    {
        if ($this->width($text, $size) <= $max) {
            return $text;
        }
        while (mb_strlen($text) > 1) {
            $text = rtrim(mb_substr($text, 0, -1));
            if ($this->width($text . '…', $size) <= $max) {
                return $text . '…';
            }
        }

        return '…';
    }
}
