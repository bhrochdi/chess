<?php

declare(strict_types=1);

namespace LeCercle\Infra\Pages;

/** Boutons de partage des pages publiques : de simples liens (WhatsApp, Facebook, X) et un bouton « Copier le lien ». */
final class ShareLinks
{
    /** @return array{whatsapp: string, facebook: string, x: string} */
    public static function urls(string $url, string $text): array
    {
        return [
            'whatsapp' => 'https://wa.me/?text=' . rawurlencode($text . ' ' . $url),
            'facebook' => 'https://www.facebook.com/sharer/sharer.php?u=' . rawurlencode($url),
            'x' => 'https://x.com/intent/post?text=' . rawurlencode($text) . '&url=' . rawurlencode($url),
        ];
    }

    public static function row(string $url, string $text, string $label = 'Partager'): string
    {
        $e = PageLayout::e(...);
        $links = self::urls($url, $text);
        $anchor = static fn(string $name, string $href, string $title): string => '<a class="share-link" href="' . $e($href)
            . '" target="_blank" rel="noopener noreferrer" aria-label="' . $e($title) . '">' . $e($name) . '</a>';

        return '<div class="share" role="group" aria-label="' . $e($label) . '"><span class="share-label">' . $e($label) . '</span>'
            . $anchor('WhatsApp', $links['whatsapp'], 'Partager sur WhatsApp')
            . $anchor('Facebook', $links['facebook'], 'Partager sur Facebook')
            . $anchor('X', $links['x'], 'Partager sur X')
            . '<button type="button" class="share-link" data-copy="' . $e($url) . '">Copier le lien</button></div>';
    }
}
