<?php

declare(strict_types=1);

namespace LeCercle\Infra\Pages;

/** Plan du site (sitemap.xml) : l'accueil, les pages fixes, chaque article, chaque tournoi et chaque leçon publiée, dans chaque langue. */
final readonly class Sitemap
{
    private const FIXED = ['', 'probleme', 'blog', 'tournoi', 'lecon', 'aide', 'confidentialite', 'conditions'];

    /** @param PublicData|null $english données des pages anglaises ; null : pages françaises seulement */
    public function __construct(private PublicData $data, private SiteUrl $site, private ?PublicData $english = null) {}

    public function xml(): string
    {
        $urls = self::urls(Language::French, $this->data);
        if ($this->english !== null) {
            $urls = [...$urls, ...self::urls(Language::English, $this->english)];
        }

        $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
        foreach ($urls as [$path, $modified]) {
            $xml .= '  <url><loc>' . PageLayout::e($this->site->to($path)) . '</loc>'
                . ($modified === null ? '' : '<lastmod>' . gmdate('Y-m-d', $modified) . '</lastmod>') . "</url>\n";
        }

        return $xml . "</urlset>\n";
    }

    /** @return list<array{string, ?int}> adresse, date de dernière modification */
    private static function urls(Language $lang, PublicData $data): array
    {
        $day = static fn(string $date): int => (int) strtotime($date . ' UTC');
        $pages = [];
        foreach (self::FIXED as $page) {
            // La page du problème change chaque nuit ; les autres pages fixes n'ont pas de date connue.
            $updated = $page === 'probleme' ? $data->puzzleDay() : PublicSite::LEGAL_UPDATED[$page] ?? null;
            $pages[] = [$page, $updated === null ? null : $day($updated)];
        }
        foreach ($data->articles() as $a) {
            $pages[] = ['blog/' . $a['slug'], $day($a['modified'] ?? $a['published'])];
        }
        foreach ($data->tournaments() as $t) {
            $pages[] = ['tournoi/' . $t['id'], $t['startedAt'] === null ? null : intdiv((int) $t['startedAt'], 1000)];
        }
        foreach ($data->lessons() as $lesson) {
            $pages[] = ['lecon/' . $lesson['slug'], $day(max(PublicSite::LESSONS_UPDATED[$lang->value], $lesson['modified'] ?? ''))];
        }
        $urls = [];
        foreach ($pages as [$page, $modified]) {
            $path = $lang->path($page);
            if ($path !== null) {
                $urls[] = [$path, $modified];
            }
        }

        return $urls;
    }
}
