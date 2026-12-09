<?php

declare(strict_types=1);

namespace LeCercle\Infra\Pages;

/** Plan du site (sitemap.xml) : l'accueil, les pages fixes, chaque tournoi et chaque leçon publiée. */
final readonly class Sitemap
{
    private const FIXED = ['/', '/blog', '/tournoi', '/lecon', '/aide'];

    public function __construct(private PublicData $data, private SiteUrl $site) {}

    public function xml(): string
    {
        $urls = [];
        foreach (self::FIXED as $path) {
            $urls[] = [$path, null];
        }
        foreach ($this->data->articles() as $a) {
            $urls[] = ['/blog/' . $a['slug'], (int) strtotime($a['published'])];
        }
        foreach ($this->data->tournaments() as $t) {
            $urls[] = ['/tournoi/' . $t['id'], $t['startedAt'] === null ? null : intdiv((int) $t['startedAt'], 1000)];
        }
        foreach ($this->data->lessons() as $lesson) {
            $urls[] = ['/lecon/' . $lesson['id'], null];
        }

        $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
        foreach ($urls as [$path, $modified]) {
            $xml .= '  <url><loc>' . PageLayout::e($this->site->to($path)) . '</loc>'
                . ($modified === null ? '' : '<lastmod>' . gmdate('Y-m-d', $modified) . '</lastmod>') . "</url>\n";
        }

        return $xml . "</urlset>\n";
    }
}
