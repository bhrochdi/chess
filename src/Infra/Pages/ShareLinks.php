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

    public static function row(string $url, string $text, string $label, Language $lang = Language::French): string
    {
        $e = PageLayout::e(...);
        $links = self::urls($url, $text);
        $anchor = static fn(string $name, string $href, string $title): string => '<a class="share-link" href="' . $e($href)
            . '" target="_blank" rel="noopener noreferrer" aria-label="' . $e($title) . '">' . $e($name) . '</a>';

        return '<div class="share" role="group" aria-label="' . $e($label) . '"><span class="share-label">' . $e($label) . '</span>'
            . $anchor('WhatsApp', $links['whatsapp'], $lang->tx('Partager sur {0}', 'WhatsApp'))
            . $anchor('Facebook', $links['facebook'], $lang->tx('Partager sur {0}', 'Facebook'))
            . $anchor('X', $links['x'], $lang->tx('Partager sur {0}', 'X'))
            . '<button type="button" class="share-link" data-copy="' . $e($url) . '" data-copied="' . $e($lang->tx('Lien copié'))
            . '" data-failed="' . $e($lang->tx('Copie impossible')) . '">' . $e($lang->tx('Copier le lien')) . '</button></div>';
    }
}
