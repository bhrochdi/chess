<?php

declare(strict_types=1);

namespace LeCercle\Tests\Unit\Infra\Pages;

use LeCercle\Infra\Pages\PageLayout;
use LeCercle\Infra\Pages\PublicSite;
use LeCercle\Infra\Pages\SiteUrl;
use PHPUnit\Framework\TestCase;

final class PublicSiteTest extends TestCase
{
    private const LESSON = ['id' => 'mat-du-couloir', 'kind' => 'cours', 'title' => 'Le mat du couloir', 'summary' => 'Un roi sans case de fuite.'];

    private function site(ArrayPublicData $data): PublicSite
    {
        return new PublicSite($data, new SiteUrl('https://le-cercle.space'));
    }

    public function testUnknownRoutesHaveNoPage(): void
    {
        $site = $this->site(new ArrayPublicData());
        foreach (['', 'blogs', 'blog/a/b', 'tournoi/a/b', 'tournoi/../x', 'lecon/a b', 'aide/x', 'api/pages.php'] as $route) {
            self::assertNull($site->page($route), $route);
        }
        self::assertSame(404, $site->notFound()->status);
        self::assertFalse($site->notFound()->indexable);
    }

    public function testPagesCarryTheSameFourEntriesAsTheApplication(): void
    {
        $page = $this->site(new ArrayPublicData(details: ['t1' => ArrayPublicData::tournament1()]))->page('tournoi/t1');
        self::assertNotNull($page);
        $html = (new PageLayout(new SiteUrl('https://le-cercle.space')))->render($page);

        self::assertSame(1, preg_match('#<nav aria-label="Navigation principale">(.*?)</nav>#s', $html, $nav));
        preg_match_all('#<a href="([^"]+)">#', $nav[1] ?? '', $links);
        self::assertSame(['/', '/#/probleme', '/lecon', '/#/club'], $links[1]);
        self::assertSame(1, preg_match('#<details class="more">(.*?)</details>#s', $html, $more));
        foreach (['/tournoi', '/blog', '/aide'] as $path) {
            self::assertStringContainsString('href="' . $path . '"', $more[1] ?? '');
        }
    }

    public function testTournamentPageIsIndexableAndDescribedAsEvent(): void
    {
        $site = $this->site(new ArrayPublicData(details: ['t1' => ArrayPublicData::tournament1()]));
        $page = $site->page('tournoi/t1');

        self::assertNotNull($page);
        self::assertSame('/tournoi/t1', $page->path);
        self::assertTrue($page->indexable);
        self::assertStringContainsString('Système suisse', $page->description);
        self::assertStringContainsString('5 min + 3 s', $page->description);
        self::assertStringContainsString('2 joueurs', $page->description);
        self::assertStringContainsString('<ol class="standing">', $page->bodyHtml);
        self::assertStringContainsString('1,5 pt', $page->bodyHtml);
        self::assertStringContainsString('href="/#/tournoi/t1"', $page->bodyHtml);

        $event = $page->jsonLd[0];
        self::assertSame('Event', $event['@type']);
        self::assertSame('2025-12-06T05:46:40+00:00', $event['startDate']);
        self::assertSame('https://le-cercle.space/tournoi/t1', $event['url']);
        self::assertArrayNotHasKey('endDate', $event);
    }

    public function testTournamentNotYetStartedHasNoEventData(): void
    {
        $t = ArrayPublicData::tournament1(['status' => 'inscriptions', 'registrationOpen' => true, 'startedAt' => null, 'standings' => []]);
        $page = $this->site(new ArrayPublicData(details: ['t1' => $t]))->page('tournoi/t1');

        self::assertNotNull($page);
        self::assertSame([], $page->jsonLd);
        self::assertStringContainsString('Je m’inscris au tournoi', $page->bodyHtml);
        self::assertStringNotContainsString('Classement', $page->bodyHtml);
    }

    public function testUnknownTournamentHasNoPage(): void
    {
        self::assertNull($this->site(new ArrayPublicData())->page('tournoi/t9'));
    }

    public function testUserTextIsEscaped(): void
    {
        $t = ArrayPublicData::tournament1(['name' => '<script>alert(1)</script>', 'description' => '"><img src=x>']);
        $page = $this->site(new ArrayPublicData(details: ['t1' => $t]))->page('tournoi/t1');

        self::assertNotNull($page);
        $html = (new PageLayout(new SiteUrl('https://le-cercle.space')))->render($page);
        self::assertStringNotContainsString('<script>alert', $html);
        self::assertStringNotContainsString('<img src=x>', $html);
        // Deux scripts : le bloc JSON-LD et theme.js (externe) ; le texte saisi n'en ouvre aucun autre.
        self::assertSame(4, preg_match_all('#</script>#', $html), 'seuls le bloc JSON-LD, theme.js, page-share.js et analytics.js ferment un script');
    }

    public function testTournamentListAndEmptyList(): void
    {
        $summary = ['id' => 't1', 'name' => 'Open', 'format' => 'round-robin', 'tc' => null, 'status' => 'termine', 'playerCount' => 1, 'startedAt' => null];
        $list = $this->site(new ArrayPublicData(tournaments: [$summary]))->page('tournoi');
        self::assertNotNull($list);
        self::assertStringContainsString('Toutes rondes · Sans pendule · Terminé · 1 joueur</span>', $list->bodyHtml);

        $empty = $this->site(new ArrayPublicData())->page('tournoi');
        self::assertNotNull($empty);
        self::assertStringContainsString('Aucun tournoi pour le moment', $empty->bodyHtml);
    }

    public function testLessonPageShowsTheFirstStepAndLeadsToTheAccount(): void
    {
        $site = $this->site(new ArrayPublicData(lessons: [self::LESSON]));
        $page = $site->page('lecon/mat-du-couloir');

        self::assertNotNull($page);
        self::assertStringContainsString('Cours 1 sur 10', $page->bodyHtml);
        self::assertStringContainsString('<svg class="board"', $page->bodyHtml);
        self::assertStringContainsString('<p class="lesson-step">Les deux rois sont abrités.</p>', $page->bodyHtml);
        self::assertStringContainsString('Il reste 4 étapes, dont 1 coup à trouver toi-même.', $page->bodyHtml);
        self::assertStringContainsString('href="/#/lecon/mat-du-couloir/compte"', $page->bodyHtml);
        self::assertSame('Un roi sans case de fuite.', $page->description);
        self::assertSame('LearningResource', $page->jsonLd[0]['@type']);
        self::assertNull($site->page('lecon/absente'));
        $list = $site->page('lecon');
        self::assertNotNull($list);
        self::assertStringContainsString('href="/lecon/mat-du-couloir"', $list->bodyHtml);
    }

    public function testHelpPageCarriesFaqData(): void
    {
        $page = $this->site(new ArrayPublicData(faq: [['q' => 'Faut-il un compte ?', 'a' => 'Non.']]))->page('aide');

        self::assertNotNull($page);
        self::assertSame('FAQPage', $page->jsonLd[0]['@type']);
        self::assertSame('Faut-il un compte ?', $page->jsonLd[0]['mainEntity'][0]['name']);
        self::assertSame('Non.', $page->jsonLd[0]['mainEntity'][0]['acceptedAnswer']['text']);
    }

    public function testLayoutAppliesTheSavedThemeFromAnExternalScript(): void
    {
        $page = $this->site(new ArrayPublicData())->notFound();
        $html = (new PageLayout(new SiteUrl('https://le-cercle.space')))->render($page);

        // Script externe (la CSP interdit le script en ligne), chargé dans <head> avant le premier affichage.
        self::assertStringContainsString('<script src="/js/theme.js"></script>', $html);
        self::assertLessThan(strpos($html, '</head>'), strpos($html, '/js/theme.js'));
        self::assertDoesNotMatchRegularExpression('#<script(?![^>]*\bsrc=|[^>]*ld\+json)#', $html);
    }

    public function testPublicStylesheetIsLightByDefault(): void
    {
        $css = __DIR__ . '/../../../../public/css/';
        $tokens = (string) file_get_contents($css . 'tokens.css');

        self::assertStringContainsString(':root, :root[data-theme="clair"] {' . "\n" . '  color-scheme: light;', $tokens);
        self::assertStringContainsString(':root[data-theme="nuit"] {' . "\n" . '  color-scheme: dark;', $tokens);
        // Le thème ne dépend plus du réglage du système : clair tant que rien n'est choisi.
        self::assertStringNotContainsString('prefers-color-scheme', $tokens . file_get_contents($css . 'pages.css'));
    }

    public function testLayoutCarriesTheShareTags(): void
    {
        $page = $this->site(new ArrayPublicData(faq: [['q' => 'Q ?', 'a' => 'R.']]))->page('aide');
        self::assertNotNull($page);
        $html = (new PageLayout(new SiteUrl('https://le-cercle.space')))->render($page);

        foreach ([
            '<title>Aide et questions fréquentes — Le Cercle</title>',
            '<link rel="canonical" href="https://le-cercle.space/aide">',
            '<link rel="alternate" hreflang="fr" href="https://le-cercle.space/aide">',
            '<meta property="og:url" content="https://le-cercle.space/aide">',
            '<meta property="og:image" content="https://le-cercle.space/img/le-cercle-partage.jpg">',
            '<meta name="twitter:card" content="summary_large_image">',
            '<script type="application/ld+json">',
        ] as $expected) {
            self::assertStringContainsString($expected, $html);
        }
        self::assertStringNotContainsString('noindex', $html);
        self::assertStringContainsString('noindex', (new PageLayout(new SiteUrl('https://x.fr')))->render($this->site(new ArrayPublicData())->notFound()));
    }
}
