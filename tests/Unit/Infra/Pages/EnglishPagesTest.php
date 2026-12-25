<?php

declare(strict_types=1);

namespace LeCercle\Tests\Unit\Infra\Pages;

use LeCercle\Infra\Pages\HelpFaq;
use LeCercle\Infra\Pages\Language;
use LeCercle\Infra\Pages\Page;
use LeCercle\Infra\Pages\PageLayout;
use LeCercle\Infra\Pages\PublicSite;
use LeCercle\Infra\Pages\Sitemap;
use LeCercle\Infra\Pages\SiteUrl;
use LeCercle\Shared\MemberRef;
use PHPUnit\Framework\TestCase;

/** Les pages publiques sous /en : mêmes pages, textes anglais, et liens croisés avec le français. */
final class EnglishPagesTest extends TestCase
{
    private const ROOT = __DIR__ . '/../../../../';

    private const ARTICLE = [
        'slug' => 'chess-rules', 'title' => 'The rules', 'description' => 'All of them.', 'published' => '2026-12-24', 'lesson' => 'le-clouage',
        'alternates' => ['fr' => 'regles', 'en' => 'chess-rules'],
        'body' => '<p>Hello.</p><figure data-fen="4k3/4Q3/4K3/8/8/8/8/8 b - - 0 1"><figcaption>Mate: the end.</figcaption></figure>',
    ];

    private static function data(): ArrayPublicData
    {
        $running = ArrayPublicData::tournament1(['name' => 'Winter Open', 'description' => 'Open to all.']);
        $open = ArrayPublicData::tournament1(['id' => 't2', 'name' => 'Spring Open', 'status' => 'inscriptions', 'registrationOpen' => true, 'startedAt' => null, 'standings' => []]);
        $game = static fn(array $override): array => ArrayPublicData::game1($override + ['moves' => ['e4', 'e5', 'Nf3']]);
        [$look, $find] = [ArrayPublicData::step(['text' => 'Look.']), ArrayPublicData::step(['text' => 'Find it.', 'answer' => ['Rb8#']])];

        return new ArrayPublicData(
            tournaments: [
                ['id' => 't1', 'name' => 'Winter Open', 'format' => 'suisse', 'tc' => ['base' => 300, 'inc' => 3], 'status' => 'en-cours', 'playerCount' => 2, 'startedAt' => 1_765_000_000_000],
                ['id' => 't3', 'name' => 'Old Open', 'format' => 'round-robin', 'tc' => null, 'status' => 'termine', 'playerCount' => 1, 'startedAt' => null],
            ],
            details: ['t1' => $running, 't2' => ['description' => ''] + $open, 't3' => ArrayPublicData::tournament1(['id' => 't3', 'name' => 'Old Open', 'description' => '', 'format' => 'elimination', 'status' => 'termine', 'finishedAt' => 1_765_100_000_000])],
            lessons: [
                ['id' => 'le-clouage', 'slug' => 'pin', 'kind' => 'cours', 'title' => 'The pin', 'summary' => 'A pinned piece.', 'alternates' => ['fr' => 'le-clouage', 'en' => 'pin'],
                    'steps' => [ArrayPublicData::step(['text' => 'Both kings are safe.']), ArrayPublicData::step(['text' => 'Your turn.', 'answer' => ['Rb8#'], 'others' => ['Qh8#']])],
                    'previous' => ['slug' => 'short', 'title' => 'Short'], 'next' => ['slug' => 'trap', 'title' => 'The trap']],
                ['id' => 'piege', 'slug' => 'trap', 'kind' => 'piege', 'title' => 'The trap', 'summary' => 'A trap.', 'steps' => [$look, $look]],
                ['id' => 'opera', 'slug' => 'opera', 'kind' => 'partie', 'title' => 'The game', 'summary' => 'A game.', 'steps' => [$look, $find, $find]],
                ['id' => 'courte', 'slug' => 'short', 'kind' => 'autre', 'title' => 'Short', 'summary' => 'One step.', 'steps' => [$look]],
            ],
            faq: [['q' => 'Do I need an account?', 'a' => 'No.']],
            puzzle: [
                'today' => ['day' => '2026-12-25', 'fen' => 'r6k/1r6/8/8/7P/8/8/7K b - - 0 1', 'side' => 'b', 'mateIn' => 2],
                'yesterday' => ['day' => '2026-12-24', 'fen' => '7k/8/8/7p/8/8/1R6/R6K w - - 0 1', 'side' => 'w', 'mateIn' => 2,
                    'line' => ['Ra7', 'h4', 'Rb8#'], 'replies' => 2, 'last' => 'b2b8', 'final' => '1R5k/R7/8/8/7p/8/8/7K b - - 1 2'],
            ],
            articles: [self::ARTICLE],
            games: [
                'g1' => $game([]),
                'g2' => $game(['id' => 'g2', 'status' => 'finished', 'result' => '1-0']),
                'g3' => $game(['id' => 'g3', 'status' => 'finished', 'result' => '1/2-1/2', 'tc' => null]),
                'g4' => $game(['id' => 'g4', 'status' => 'open', 'black' => null, 'moves' => []]),
            ],
        );
    }

    private static function site(bool $cards = false): PublicSite
    {
        return new PublicSite(self::data(), new SiteUrl('https://le-cercle.space'), $cards, Language::English);
    }

    private static function render(Page $page): string
    {
        return (new PageLayout(new SiteUrl('https://le-cercle.space')))->render($page);
    }

    public function testNoFrenchIsLeftOnAnyPage(): void
    {
        $site = self::site();
        $routes = ['', 'probleme', 'blog', 'blog/chess-rules', 'tournoi', 'tournoi/t1', 'tournoi/t2', 'tournoi/t3', 'partie/g1', 'partie/g2', 'partie/g3', 'partie/g4', 'lecon', 'lecon/pin', 'lecon/trap', 'lecon/opera', 'lecon/short', 'aide'];
        $pages = array_map(static fn(string $route): ?Page => $site->page($route), $routes);
        foreach ([...$pages, $site->notFound()] as $i => $page) {
            self::assertNotNull($page, $routes[$i] ?? '404');
            $html = self::render($page);
            self::assertStringContainsString('<html lang="en"', $html, $page->path);
            self::assertStringContainsString('<meta property="og:locale" content="en_GB">', $html, $page->path);
            // Le nom de la langue française est le seul mot qui garde ses accents.
            $text = str_replace('Français', '', html_entity_decode($html));
            self::assertSame(0, preg_match_all('/[^\n]{0,30}[àâçéèêëîïôùûœ«»][^\n]{0,30}/iu', $text, $found), $page->path . ' : ' . implode(' | ', $found[0]));
            self::assertSame(0, preg_match_all('/\b(le|la|les|une|des|du|sur|avec|partie|joueurs?|tournois?)\b(?![^<]*Cercle)/iu', strip_tags($page->bodyHtml), $words), $page->path . ' : ' . implode(', ', $words[0]));
        }
    }

    public function testADeletedAccountIsNamedInTheLanguageOfThePage(): void
    {
        $gone = ['id' => 'u9', 'pseudo' => MemberRef::DELETED_PSEUDO];
        $data = new ArrayPublicData(
            details: ['t1' => ArrayPublicData::tournament1(['standings' => [['player' => $gone, 'points' => 1.0, 'played' => 1, 'wins' => 1]]])],
            games: ['g1' => ArrayPublicData::game1(['black' => $gone])],
        );
        foreach ([['(deleted account)', 'Alice vs (deleted account)', Language::English], ['(compte supprimé)', 'Alice contre (compte supprimé)', Language::French]] as [$name, $versus, $lang]) {
            $site = new PublicSite($data, new SiteUrl('https://le-cercle.space'), true, $lang);
            self::assertStringContainsString("<li><span>$name</span>", (string) $site->page('tournoi/t1')?->bodyHtml);
            $game = $site->page('partie/g1');
            self::assertNotNull($game);
            self::assertStringContainsString("<h1>$versus</h1>", $game->bodyHtml);
            self::assertStringContainsString($versus, $game->title);
            self::assertStringContainsString($versus, $game->description);
            self::assertSame($versus, $site->card('partie/g1')['title'] ?? null, 'image de partage');
        }
    }

    public function testBothLanguagesPointToEachOther(): void
    {
        $french = new PublicSite(self::data(), new SiteUrl('https://le-cercle.space'));
        foreach (['tournoi' => 'tournament', 'tournoi/t1' => 'tournament/t1', 'lecon' => 'lesson', 'aide' => 'help', 'blog' => 'blog', 'probleme' => 'puzzle'] as $fr => $en) {
            $tags = '<link rel="alternate" hreflang="fr" href="https://le-cercle.space/' . $fr . '">' . "\n"
                . '<link rel="alternate" hreflang="en" href="https://le-cercle.space/en/' . $en . '">' . "\n"
                . '<link rel="alternate" hreflang="x-default" href="https://le-cercle.space/en/' . $en . '">';
            foreach ([$french->page($fr), self::site()->page($fr)] as $page) {
                self::assertNotNull($page);
                self::assertStringContainsString($tags, self::render($page), $page->path);
            }
        }

        $article = self::site()->page('blog/chess-rules');
        self::assertNotNull($article);
        self::assertSame(['fr' => '/blog/regles', 'en' => '/en/blog/chess-rules'], $article->alternates);
        self::assertStringContainsString('<a href="/blog/regles" lang="fr" hreflang="fr">Français</a>', self::render($article));
    }

    /** Une leçon a son propre nom dans chaque langue ; l'application, elle, n'en connaît que l'identifiant. */
    public function testALessonHasItsOwnNameInEachLanguage(): void
    {
        $lesson = self::site()->page('lecon/pin');
        self::assertNotNull($lesson);
        $html = self::render($lesson);

        self::assertSame('/en/lesson/pin', $lesson->path);
        self::assertSame('The pin — chess lesson', $lesson->title);
        self::assertSame(['fr' => '/lecon/le-clouage', 'en' => '/en/lesson/pin'], $lesson->alternates);
        self::assertStringContainsString('<a href="/lecon/le-clouage" lang="fr" hreflang="fr">Français</a>', $html);
        self::assertStringContainsString('<a class="btn" href="/?lang=en#/lecon/le-clouage/compte">Play this lesson</a>', $html);
        self::assertStringContainsString('<a href="/en/lesson">Academy</a> · Lesson 1 of 10', $html);
        self::assertStringContainsString('2 steps, including 1 move to find yourself</p>', $html);
        self::assertStringContainsString('<h2>Step 2</h2><p class="lesson-step">Your turn.</p><details><summary>Show the answer</summary><p class="moves">1. Rb8#</p><p class="hint">Also works: Qh8#.</p></details>', $html);
        self::assertStringContainsString('<a rel="next" href="/en/lesson/trap"><span class="meta">Next lesson</span>The trap</a>', $html);
        self::assertStringContainsString('<h2>On the blog</h2><ul class="rows"><li><a href="/en/blog/chess-rules">', $html);
        self::assertSame(['The pin', 'en', 'https://le-cercle.space/en/lesson/pin', 'Lesson'], [
            $lesson->jsonLd[0]['name'], $lesson->jsonLd[0]['inLanguage'], $lesson->jsonLd[0]['url'], $lesson->jsonLd[0]['learningResourceType'],
        ]);
        self::assertNull(self::site()->page('lecon/le-clouage'), 'nom français dans une adresse anglaise');
        self::assertStringContainsString('<p class="meta">2 steps</p>', (string) self::site()->page('lecon/trap')?->bodyHtml);
        self::assertStringContainsString('<p class="meta">1 step</p>', (string) self::site()->page('lecon/short')?->bodyHtml);

        $article = self::site()->page('blog/chess-rules');
        self::assertStringContainsString('<a class="btn alt" href="/en/lesson/pin">Open the lesson</a>', (string) $article?->bodyHtml);
    }

    /** Une leçon écrite par l'administration, pas encore traduite : sa page française n'annonce rien et mène à l'accueil anglais. */
    public function testAFrenchOnlyPageAnnouncesNoTranslation(): void
    {
        $data = new ArrayPublicData(lessons: [['id' => 'neuve', 'kind' => 'cours', 'title' => 'Neuve', 'summary' => 'S', 'alternates' => ['fr' => 'neuve']]]);
        $lesson = (new PublicSite($data, new SiteUrl('https://le-cercle.space')))->page('lecon/neuve');
        self::assertNotNull($lesson);
        $html = self::render($lesson);

        self::assertStringNotContainsString('<link rel="alternate" hreflang="en"', $html);
        self::assertStringNotContainsString('x-default', $html);
        self::assertStringContainsString('<a href="/en" lang="en" hreflang="en">English</a>', $html);
    }

    public function testTheHomePageLeadsToTheApplicationInEnglish(): void
    {
        $home = self::site()->page('');
        self::assertNotNull($home);
        self::assertSame('/en', $home->path);
        self::assertTrue($home->indexable);
        self::assertStringContainsString('<a class="btn" href="/?lang=en#/jouer/ordinateur/debutant">', $home->bodyHtml);
        self::assertStringContainsString('<a href="/en/blog/chess-rules">The rules</a>', $home->bodyHtml);
        self::assertStringContainsString('<a class="quiet" href="/en/lesson">See the lessons</a>', $home->bodyHtml);
        // La racine garde la dernière langue choisie : le lien vers le français la redemande.
        self::assertStringContainsString('<a href="/?lang=fr" lang="fr" hreflang="fr">Français</a>', self::render($home));
        self::assertNull((new PublicSite(self::data(), new SiteUrl('https://le-cercle.space')))->page(''), 'l’accueil français est l’application');
    }

    public function testEveryLinkStaysInEnglish(): void
    {
        $site = self::site();
        foreach (['', 'probleme', 'blog', 'blog/chess-rules', 'tournoi', 'tournoi/t1', 'partie/g4', 'lecon', 'lecon/pin', 'aide'] as $route) {
            $page = $site->page($route);
            self::assertNotNull($page);
            preg_match_all('#<a [^>]*href="(/[^"]*)"(?! lang="fr")#', self::render($page), $links);
            foreach (array_unique($links[1]) as $href) {
                self::assertMatchesRegularExpression('#\A/(\?lang=en(\#|\z)|en(/|\z))#', $href, $page->path);
            }
        }
    }

    public function testNumbersDatesAndSharing(): void
    {
        $tournament = self::site()->page('tournoi/t1');
        self::assertNotNull($tournament);
        self::assertStringContainsString('1.5', $tournament->bodyHtml);
        self::assertStringContainsString('6 December 2025', $tournament->bodyHtml);
        self::assertStringContainsString('data-copy="https://le-cercle.space/en/tournament/t1"', $tournament->bodyHtml);
        self::assertStringContainsString('data-copied="Link copied"', $tournament->bodyHtml);
        self::assertSame('https://le-cercle.space/en/tournament/t1', $tournament->jsonLd[0]['url']);

        $game = self::site()->page('partie/g1');
        self::assertNotNull($game);
        self::assertStringContainsString('1. e4 e5 2. Nf3', $game->bodyHtml);
        self::assertFalse($game->indexable);
    }

    public function testShareImagesAreEnglishToo(): void
    {
        $site = self::site(cards: true);
        self::assertSame('/og/en/partie/g1.jpg', $site->page('partie/g1')?->image);
        self::assertSame('/og/en/site/accueil.jpg', $site->page('')?->image, 'l’image fixe du site porte un texte français');
        self::assertNotNull($site->card('site/accueil'));
        self::assertNull($site->card('site/autre'));
        self::assertNull((new PublicSite(self::data(), new SiteUrl('https://le-cercle.space'), true))->card('site/accueil'));
        self::assertSame('Alice vs Bob', $site->card('partie/g1')['title'] ?? null);
    }

    public function testTheSitemapListsBothLanguages(): void
    {
        $xml = (new Sitemap(new ArrayPublicData(), new SiteUrl('https://le-cercle.space'), self::data()))->xml();
        foreach (['/en', '/en/blog', '/en/tournament', '/en/help', '/en/tournament/t1', '/en/blog/chess-rules', '/en/lesson', '/en/lesson/pin'] as $path) {
            self::assertStringContainsString('<loc>https://le-cercle.space' . $path . '</loc>', $xml);
        }
        self::assertStringNotContainsString('/en/lecon', $xml);
        self::assertStringNotContainsString('le-clouage', $xml);
    }

    /** La FAQ anglaise est celle de l'application : même page, même catalogue, sans copie. */
    public function testTheHelpPageReusesTheApplicationCatalogue(): void
    {
        $html = (string) file_get_contents(self::ROOT . 'public/index.html');
        $words = HelpFaq::words((string) file_get_contents(self::ROOT . 'public/js/i18n/en.js'));
        $french = HelpFaq::fromHtml($html);
        $english = HelpFaq::fromHtml($html, $words);

        self::assertGreaterThan(800, \count($words));
        self::assertCount(\count($french), $english);
        foreach ($english as $i => ['q' => $q, 'a' => $a]) {
            self::assertNotSame($french[$i]['q'], $q);
            self::assertSame(0, preg_match('/[àâçèêëîïôùûœ«»]|<\/?\d/iu', "$q $a"), "$q $a");
        }
    }
}
