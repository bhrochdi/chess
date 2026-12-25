<?php

declare(strict_types=1);

namespace LeCercle\Tests\Unit\Infra\Pages;

use LeCercle\Infra\Academy\TranslatedLessons;
use LeCercle\Infra\Pages\BlogLibrary;
use LeCercle\Infra\Pages\BoardDiagram;
use LeCercle\Infra\Pages\HelpFaq;
use LeCercle\Infra\Pages\Language;
use LeCercle\Infra\Pages\PublicSite;
use LeCercle\Infra\Pages\Sitemap;
use LeCercle\Infra\Pages\SiteUrl;
use PHPUnit\Framework\TestCase;

final class BlogTest extends TestCase
{
    private const DIR = __DIR__ . '/../../../../content/blog';

    private const ARTICLE = [
        'slug' => 'regles', 'title' => 'Les règles', 'description' => 'Tout savoir.', 'published' => '2026-12-09', 'lesson' => 'le-clouage',
        'body' => '<p>Bonjour <a href="/#/jouer/ordinateur">jouer</a>.</p>',
    ];

    public function testArticlePageAndListing(): void
    {
        $site = new PublicSite(new ArrayPublicData(articles: [self::ARTICLE]), new SiteUrl('https://le-cercle.space'));
        $page = $site->page('blog/regles');

        self::assertNotNull($page);
        self::assertSame('Les règles', $page->title);
        self::assertSame('Tout savoir.', $page->description);
        self::assertSame('article', $page->ogType);
        self::assertStringContainsString('<p>Bonjour <a href="/#/jouer/ordinateur">jouer</a>.</p>', $page->bodyHtml);
        self::assertStringContainsString('href="/#/jouer/ordinateur/debutant">Jouer au niveau Débutant', $page->bodyHtml);
        self::assertStringNotContainsString('Leçon liée', $page->bodyHtml, 'leçon retirée : pas de lien mort');
        self::assertSame('BlogPosting', $page->jsonLd[0]['@type']);
        self::assertSame('2026-12-09T00:00:00+01:00', $page->jsonLd[0]['datePublished']);
        self::assertSame('https://le-cercle.space/', $page->jsonLd[0]['author']['url']);
        self::assertSame('2026-12-09T00:00:00+01:00', $page->jsonLd[0]['dateModified'], 'jamais modifié : la date de publication');
        self::assertStringNotContainsString('Mis à jour', $page->bodyHtml);
        self::assertNull($site->page('blog/absent'));

        $list = $site->page('blog');
        self::assertNotNull($list);
        self::assertStringContainsString('<a href="/blog/regles">Les règles</a>', $list->bodyHtml);
    }

    public function testAModifiedArticleSaysSoEverywhere(): void
    {
        $data = new ArrayPublicData(articles: [['modified' => '2026-12-23'] + self::ARTICLE]);
        $page = (new PublicSite($data, new SiteUrl('https://le-cercle.space'), true))->page('blog/regles');

        self::assertNotNull($page);
        self::assertStringContainsString(
            'Publié le <time datetime="2026-12-09">09/12/2026</time> · Mis à jour le <time datetime="2026-12-23">23/12/2026</time>',
            $page->bodyHtml,
        );
        self::assertSame('2026-12-09T00:00:00+01:00', $page->jsonLd[0]['datePublished']);
        self::assertSame('2026-12-23T00:00:00+01:00', $page->jsonLd[0]['dateModified']);
        self::assertSame(['https://le-cercle.space/og/blog/regles.jpg'], $page->jsonLd[0]['image'], 'son image, comme pour le partage');
        self::assertStringContainsString(
            '<loc>https://le-cercle.space/blog/regles</loc><lastmod>2026-12-23</lastmod>',
            (new Sitemap($data, new SiteUrl('https://le-cercle.space')))->xml(),
        );
    }

    public function testArticleLinksItsLessonAndDrawsItsBoards(): void
    {
        $article = ['body' => '<figure data-fen="4k3/4Q3/4K3/8/8/8/8/8 b - - 0 1" data-last="h4e7"><figcaption>Mat : fin.</figcaption></figure>'] + self::ARTICLE;
        $page = (new PublicSite(
            new ArrayPublicData(lessons: [['id' => 'le-clouage', 'kind' => 'cours', 'title' => 'Le clouage', 'summary' => 'S']], articles: [$article]),
            new SiteUrl('https://le-cercle.space'),
        ))->page('blog/regles');

        self::assertNotNull($page);
        self::assertStringContainsString('<figure class="diagram"><svg class="board"', $page->bodyHtml);
        self::assertStringContainsString("</svg><figcaption>Mat\u{A0}: fin.</figcaption></figure>", $page->bodyHtml, 'espace insécable avant « : »');
        self::assertStringContainsString('<a class="btn alt" href="/lecon/le-clouage">Ouvrir la leçon</a>', $page->bodyHtml);
    }

    public function testSitemapListsArticlesWithTheirDate(): void
    {
        $xml = (new Sitemap(new ArrayPublicData(articles: [self::ARTICLE]), new SiteUrl('https://le-cercle.space')))->xml();

        self::assertStringContainsString('<loc>https://le-cercle.space/blog</loc>', $xml);
        self::assertStringContainsString('<loc>https://le-cercle.space/blog/regles</loc><lastmod>2026-12-09</lastmod>', $xml);
    }

    public function testLibraryIgnoresBrokenEntries(): void
    {
        $dir = sys_get_temp_dir() . '/lc-blog-' . bin2hex(random_bytes(4));
        mkdir($dir);
        file_put_contents($dir . '/ok.html', '<p>ok</p>');
        file_put_contents($dir . '/catalogue.json', json_encode([
            ['slug' => 'ok', 'title' => 'T', 'description' => 'D', 'published' => '2026-01-02'],
            ['slug' => 'sans-fichier', 'title' => 'T', 'description' => 'D', 'published' => '2026-01-02'],
            ['slug' => '../ok', 'title' => 'T', 'description' => 'D', 'published' => '2026-01-02'],
            ['slug' => 'ok', 'title' => 'T', 'description' => 'D', 'published' => 'hier'],
            ['slug' => 'ok', 'title' => 'T', 'description' => 'D', 'published' => '2026-01-02', 'modified' => 'demain'],
            ['slug' => 'ok', 'title' => 'T', 'description' => 'D', 'published' => '2026-01-02', 'modified' => '2026-01-01'],
            'pas un objet',
        ]));

        try {
            $library = new BlogLibrary($dir);
            self::assertSame(['ok'], array_column($library->articles(), 'slug'));
            self::assertSame('<p>ok</p>', $library->find('ok')['body'] ?? null);
            self::assertNull($library->find('sans-fichier'));
            self::assertSame([], (new BlogLibrary($dir . '/absent'))->articles());
            self::assertSame([], (new BlogLibrary($dir, Language::English))->articles(), 'aucun article traduit');
            self::assertSame(['fr' => 'ok'], $library->articles()[0]['alternates']);
        } finally {
            unlink($dir . '/ok.html');
            unlink($dir . '/catalogue.json');
            rmdir($dir);
        }
    }

    public function testTheEightArticlesAreComplete(): void
    {
        $library = new BlogLibrary(self::DIR);
        $slugs = array_column($library->articles(), 'slug');
        sort($slugs);

        self::assertSame([
            'comment-progresser-aux-echecs', 'finales-de-base-aux-echecs', 'mat-du-berger-et-comment-se-defendre', 'mat-en-2-coups-exercices',
            'ouvertures-pour-debutants', 'pieges-d-ouverture-aux-echecs', 'regles-des-echecs', 'tactique-fourchette-clouage-enfilade',
        ], $slugs);
        foreach ($library->articles() as $meta) {
            $article = $library->find($meta['slug']);
            self::assertNotNull($article);
            $words = str_word_count(strip_tags($article['body']), 0, 'àâçéèêëîïôûùüÿœ');
            self::assertGreaterThanOrEqual(800, $words, $meta['slug']);
            self::assertLessThanOrEqual(160, mb_strlen($meta['description']), $meta['slug'] . ' : description longue pour un extrait Google');
            self::assertGreaterThan(40, mb_strlen($meta['description']), $meta['slug']);
            self::assertSame(0, preg_match('/\b(vous|votre|vos)\b/iu', $article['body']), $meta['slug'] . ' : le site tutoie');
            self::assertStringNotContainsString('data-fen', BoardDiagram::inArticle($article['body']), $meta['slug'] . ' : échiquier mal écrit');
            self::assertGreaterThanOrEqual(2, substr_count($article['body'], '<figure data-fen='), $meta['slug']);
        }
    }

    public function testArticlesOnlyUseSafeMarkupAndWorkingInternalLinks(): void
    {
        $library = new BlogLibrary(self::DIR);
        $slugs = array_column($library->articles(), 'slug');
        $lessons = (string) file_get_contents(__DIR__ . '/../../../../sql/migrations/602-academie-contenu.sql');

        foreach ($slugs as $slug) {
            $body = $library->find($slug)['body'] ?? '';
            self::assertSame(0, preg_match('/<(script|iframe|object|style|form)\b|\son\w+\s*=|javascript:/i', $body), $slug);
            preg_match_all('/<(\w+)/', $body, $tags);
            self::assertSame([], array_diff(array_unique($tags[1]), ['p', 'h2', 'h3', 'ul', 'ol', 'li', 'strong', 'a', 'figure', 'figcaption']), $slug . ' : balise inattendue');

            $linked = $library->find($slug)['lesson'] ?? 'aucune';
            self::assertStringContainsString("'$linked'", $lessons, "$slug : leçon liée");
            preg_match_all('/href="([^"]*)"/', $body, $links);
            foreach ($links[1] as $href) {
                if (preg_match('#\A/blog/([a-z0-9-]+)\z#', $href, $m) === 1) {
                    self::assertContains($m[1], $slugs, "$slug : lien $href");
                } elseif (preg_match('#\A/lecon/([a-z0-9-]+)\z#', $href, $m) === 1) {
                    self::assertStringContainsString("'" . $m[1] . "'", $lessons, "$slug : leçon $href");
                } else {
                    self::assertContains($href, ['/lecon', '/tournoi', '/probleme', '/#/probleme', '/#/jouer/ordinateur', '/#/jouer/ordinateur/debutant', '/#/jouer/en-ligne', '/#/jouer/a-deux'], "$slug : lien $href");
                }
            }
        }
    }

    public function testEveryArticleHasItsEnglishTranslation(): void
    {
        $french = new BlogLibrary(self::DIR);
        $english = new BlogLibrary(self::DIR, Language::English);
        $slugs = array_column($english->articles(), 'slug');
        self::assertCount(\count($french->articles()), $slugs);
        $lessons = array_map(static fn(array $words): string => $words['slug'], TranslatedLessons::words('en') ?? []);

        foreach ($french->articles() as $meta) {
            $slug = $meta['alternates']['en'] ?? '';
            $original = $french->find($meta['slug']);
            $article = $english->find($slug);
            self::assertNotNull($original);
            self::assertNotNull($article, $meta['slug'] . ' : article anglais');
            self::assertSame($meta['alternates'], $article['alternates'], $slug);
            self::assertSame($original['lesson'], $article['lesson'], "$slug : leçon liée");
            self::assertGreaterThanOrEqual(800, str_word_count(strip_tags($article['body'])), $slug);
            self::assertLessThanOrEqual(160, mb_strlen($article['description']), $slug);
            self::assertGreaterThan(40, mb_strlen($article['description']), $slug);

            // Mêmes échiquiers dans le même ordre, dessinés ; mêmes balises autorisées.
            preg_match_all('/<figure[^>]*>/', $original['body'], $expected);
            preg_match_all('/<figure[^>]*>/', $article['body'], $figures);
            self::assertSame($expected[0], $figures[0], "$slug : échiquiers");
            self::assertStringNotContainsString('data-fen', BoardDiagram::inArticle($article['body'], Language::English), $slug);
            preg_match_all('/<(\w+)/', $article['body'], $tags);
            self::assertSame([], array_diff(array_unique($tags[1]), ['p', 'h2', 'h3', 'ul', 'ol', 'li', 'strong', 'a', 'figure', 'figcaption']), "$slug : balise inattendue");
            self::assertSame(0, preg_match('/\son\w+\s*=|javascript:/i', $article['body']), $slug);

            // Les mêmes leçons qu'en français, dans le même ordre.
            preg_match_all('#/lecon/([a-z0-9-]+)#', $original['body'], $inFrench);
            preg_match_all('#/en/lesson/([a-z0-9-]+)#', $article['body'], $inEnglish);
            self::assertSame(array_map(static fn(string $id): string => $lessons[$id] ?? '', $inFrench[1]), $inEnglish[1], "$slug : leçons citées");

            // Notation anglaise, et liens vers des pages anglaises qui existent.
            self::assertSame(0, preg_match('/\b[CFTD]x?[a-h][1-8]|«|»/u', strip_tags($article['body'])), "$slug : notation française");
            preg_match_all('/href="([^"]*)"/', $article['body'], $links);
            foreach ($links[1] as $href) {
                if (preg_match('#\A/en/blog/([a-z0-9-]+)\z#', $href, $m) === 1) {
                    self::assertContains($m[1], $slugs, "$slug : lien $href");
                } elseif (preg_match('#\A/en/lesson/([a-z0-9-]+)\z#', $href, $m) === 1) {
                    self::assertContains($m[1], $lessons, "$slug : leçon $href");
                } else {
                    self::assertContains($href, ['/en/lesson', '/en/tournament', '/en/puzzle', '/?lang=en#/probleme', '/?lang=en#/jouer/ordinateur', '/?lang=en#/jouer/ordinateur/debutant', '/?lang=en#/jouer/en-ligne', '/?lang=en#/jouer/a-deux'], "$slug : lien $href");
                }
            }
        }
    }

    /** Un article ne reste pas isolé : chacun est cité par un autre au moins, et le problème du jour mène aux dix mats. */
    public function testEveryArticleIsLinkedFromAnother(): void
    {
        foreach ([[Language::French, '/blog/'], [Language::English, '/en/blog/']] as [$lang, $prefix]) {
            $library = new BlogLibrary(self::DIR, $lang);
            $slugs = array_column($library->articles(), 'slug');
            foreach ($slugs as $slug) {
                $from = array_filter($slugs, static fn(string $other): bool => $other !== $slug && str_contains($library->find($other)['body'] ?? '', "href=\"$prefix$slug\""));
                self::assertNotSame([], $from, "$slug : aucun article n'y mène");
            }
            $page = (new PublicSite(new ArrayPublicData(articles: array_map(static fn(array $a): array => $a + ['body' => ''], $library->articles())), new SiteUrl('https://le-cercle.space'), lang: $lang))->page('probleme');
            self::assertNotNull($page);
            self::assertSame(1, preg_match_all('#<li><a href="(' . $prefix . '[^"]+)"#', $page->bodyHtml, $links));
            self::assertSame($lang === Language::French ? '/blog/mat-en-2-coups-exercices' : '/en/blog/mate-in-2-chess-puzzles', $links[1][0]);
        }
    }

    /** L'accueil de l'application propose les mêmes articles dans les deux langues, sous leur titre exact. */
    public function testTheApplicationLinksEachArticleInBothLanguages(): void
    {
        $html = (string) file_get_contents(self::DIR . '/../../public/index.html');
        $titles = array_column((new BlogLibrary(self::DIR, Language::English))->articles(), 'title', 'slug');
        $slugs = array_column((new BlogLibrary(self::DIR))->articles(), 'alternates', 'slug');
        $words = HelpFaq::words((string) file_get_contents(self::DIR . '/../../public/js/i18n/en.js'));

        self::assertSame(3, preg_match_all('#<a href="/blog/([a-z0-9-]+)" data-en-href="/en/blog/([a-z0-9-]+)">([^<]+) <svg#', $html, $links, PREG_SET_ORDER));
        foreach ($links as [, $fr, $en, $title]) {
            self::assertSame($slugs[$fr]['en'] ?? null, $en);
            self::assertSame($titles[$en], $words[$title] ?? null);
        }
    }
}
