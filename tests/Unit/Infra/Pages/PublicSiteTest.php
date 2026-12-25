<?php

declare(strict_types=1);

namespace LeCercle\Tests\Unit\Infra\Pages;

use LeCercle\Infra\Pages\Language;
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
        self::assertEquals(PublicSite::missing(Language::French), $site->notFound(), 'rendue sans donnée');
    }

    /** Fil d'Ariane des tournois, des leçons et des articles : trois niveaux, à leur adresse exacte. */
    public function testDetailPagesCarryTheirBreadcrumb(): void
    {
        $data = new ArrayPublicData(
            details: ['t1' => ArrayPublicData::tournament1()],
            lessons: [self::LESSON],
            articles: [['slug' => 'regles', 'title' => 'Les règles', 'description' => 'D.', 'published' => '2026-12-09', 'lesson' => null, 'body' => '<p>B.</p>']],
        );
        foreach ([
            'tournoi/t1' => ['Tournois', 'Open d’hiver'],
            'lecon/mat-du-couloir' => ['Académie', 'Le mat du couloir'],
            'blog/regles' => ['Blog', 'Les règles'],
        ] as $route => [$section, $name]) {
            $crumbs = array_values(array_filter($this->site($data)->page($route)->jsonLd ?? [], static fn(array $ld): bool => $ld['@type'] === 'BreadcrumbList'));
            self::assertCount(1, $crumbs, $route);
            self::assertSame([
                ['@type' => 'ListItem', 'position' => 1, 'name' => 'Le Cercle', 'item' => 'https://le-cercle.space/'],
                ['@type' => 'ListItem', 'position' => 2, 'name' => $section, 'item' => 'https://le-cercle.space/' . explode('/', $route)[0]],
                ['@type' => 'ListItem', 'position' => 3, 'name' => $name, 'item' => 'https://le-cercle.space/' . $route],
            ], $crumbs[0]['itemListElement'], $route);
        }
    }

    /** La liste des tournois explique les règles, qu'il y ait des tournois ou non : la page n'est jamais vide. */
    public function testTournamentListExplainsHowToPlay(): void
    {
        foreach ([Language::French, Language::English] as $lang) {
            $page = (new PublicSite(new ArrayPublicData(), new SiteUrl('https://le-cercle.space'), false, $lang))->page('tournoi');
            self::assertNotNull($page);
            $words = \count((array) preg_split('/[^\p{L}\p{N}’-]+/u', strip_tags($page->bodyHtml), -1, PREG_SPLIT_NO_EMPTY));
            self::assertGreaterThan(200, $words, $lang->value);
            foreach (['Toutes rondes', 'Élimination directe', 'Système suisse', 'Les points', 'S’inscrire et jouer'] as $part) {
                self::assertMatchesRegularExpression('#<(h2|strong)>' . preg_quote($lang->tx($part), '#') . '</#', $page->bodyHtml, $lang->value);
            }
        }
    }

    public function testPagesCarryTheSameFourEntriesAsTheApplication(): void
    {
        $page = $this->site(new ArrayPublicData(details: ['t1' => ArrayPublicData::tournament1()]))->page('tournoi/t1');
        self::assertNotNull($page);
        $html = (new PageLayout(new SiteUrl('https://le-cercle.space')))->render($page);

        self::assertSame(1, preg_match('#<nav aria-label="Navigation principale">(.*?)</nav>#s', $html, $nav));
        preg_match_all('#<a href="([^"]+)">#', $nav[1] ?? '', $links);
        self::assertSame(['/', '/probleme', '/lecon', '/#/club'], $links[1]);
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
        self::assertSame(['BreadcrumbList'], array_column($page->jsonLd, '@type'));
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
        // Les deux blocs JSON-LD et les trois scripts du site ; le texte saisi n'en ouvre aucun autre.
        self::assertSame(5, preg_match_all('#</script>#', $html), 'seuls les blocs JSON-LD, theme.js, page-share.js et analytics.js ferment un script');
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

    /** Toutes les étapes, un échiquier par position, les réponses repliées : le mat du couloir, joué par les Noirs puis par les Blancs. */
    public function testLessonPageShowsEveryStepAndKeepsTheAnswersFolded(): void
    {
        $start = 'r5k1/5ppp/8/8/8/8/P4PPP/1R4K1 b - - 0 1';
        $taken = '6k1/5ppp/8/8/8/8/r4PPP/1R4K1 w - - 0 2';
        $site = $this->site(new ArrayPublicData(lessons: [self::LESSON + [
            'steps' => [
                ArrayPublicData::step(['fen' => $start, 'text' => 'Regarde : les rois sont <abrités>.']),
                ArrayPublicData::step(['fen' => $start, 'text' => 'Seule la tour a8 garde la rangée.']),
                ArrayPublicData::step(['start' => $start, 'played' => ['Rxa2'], 'fen' => $taken, 'last' => 'a8a2', 'text' => 'À toi.', 'answer' => ['Rb8#'], 'others' => ['Qh8#']]),
                ArrayPublicData::step(['start' => $taken, 'fen' => '1R4k1/5ppp/8/8/8/8/r4PPP/6K1 b - - 1 2', 'last' => 'b1b8', 'text' => 'Échec et mat.']),
            ],
            'previous' => ['slug' => 'avant', 'title' => 'L’avant'], 'next' => ['slug' => 'apres', 'title' => 'L’après'],
        ]]));
        $page = $site->page('lecon/mat-du-couloir');

        self::assertNotNull($page);
        $html = $page->bodyHtml;
        self::assertStringContainsString('Cours 1 sur 10', $html);
        self::assertStringContainsString('4 étapes, dont 1 coup à trouver toi-même</p>', $html);
        self::assertSame(3, substr_count($html, '<svg class="board"'), 'les deux premières étapes montrent la même position');
        self::assertSame(['Étape 1', 'Étape 2', 'Étape 3', 'Étape 4'], preg_match_all('#<section class="step"><h2>([^<]*)</h2>#', $html, $m) > 0 ? $m[1] : []);
        self::assertStringContainsString("<p>Regarde\u{A0}: les rois sont &lt;abrités&gt;.</p>", $html);
        self::assertStringContainsString('<p class="moves">1… Txa2</p><p class="lesson-step">À toi.</p>', $html);
        self::assertStringContainsString('<details><summary>Voir la réponse</summary><p class="moves">2. Tb8#</p><p class="hint">Convient aussi : Dh8#.</p></details>', $html);
        self::assertStringNotContainsString('<details open', $html);
        self::assertSame(2, substr_count($html, '<a class="btn" href="/#/lecon/mat-du-couloir/compte">Jouer cette leçon</a>'));
        self::assertStringContainsString('<a rel="prev" href="/lecon/avant"><span class="meta">Leçon précédente</span>L’avant</a><a rel="next" href="/lecon/apres">', $html);
        self::assertSame('Un roi sans case de fuite.', $page->description);
        self::assertSame('LearningResource', $page->jsonLd[0]['@type']);
        self::assertNull($site->page('lecon/absente'));
    }

    /** Une leçon qui s'achève sur une question montre la position finale avec la réponse, repliée elle aussi. */
    public function testLessonEndingWithAQuestionShowsTheFinalBoardInItsAnswer(): void
    {
        $html = $this->site(new ArrayPublicData(lessons: [self::LESSON + [
            'steps' => [ArrayPublicData::step(), ArrayPublicData::step(['text' => 'À toi.', 'answer' => ['Rb8#']])],
            'end' => ['fen' => '1R4k1/5ppp/8/8/8/8/P4PPP/6K1 b - - 1 1', 'last' => 'b1b8'],
        ]]))->page('lecon/mat-du-couloir')->bodyHtml ?? '';

        self::assertSame(2, substr_count($html, '<svg class="board"'));
        self::assertStringContainsString('<p class="moves">1. Tb8#</p><div class="lesson-board"><svg class="board"', $html);
    }

    /** Une leçon mène aux articles qui la citent, dans leur texte ou comme leçon liée, et à eux seuls. */
    public function testLessonPageLeadsToTheArticlesThatMentionIt(): void
    {
        $article = static fn(string $slug, ?string $lesson, string $body): array => ['slug' => $slug, 'title' => "Titre $slug", 'description' => 'D.', 'published' => '2026-12-09', 'lesson' => $lesson, 'body' => $body];
        $html = $this->site(new ArrayPublicData(lessons: [self::LESSON], articles: [
            $article('cite', null, '<p>Voir <a href="/lecon/mat-du-couloir">la leçon</a>.</p>'),
            $article('liee', 'mat-du-couloir', '<p>Rien.</p>'),
            $article('autre', 'la-fourchette', '<p><a href="/lecon/mat-du-couloir-2">Autre</a></p>'),
        ]))->page('lecon/mat-du-couloir')->bodyHtml ?? '';

        self::assertStringContainsString('<h2>À lire sur le blog</h2>', $html);
        self::assertStringContainsString('href="/blog/cite"', $html);
        self::assertStringContainsString('href="/blog/liee"', $html);
        self::assertStringNotContainsString('href="/blog/autre"', $html);
        self::assertStringNotContainsString('lesson-nav', $html, 'une leçon seule n’a pas de voisine');
        self::assertStringNotContainsString('À lire sur le blog', $this->site(new ArrayPublicData(lessons: [self::LESSON]))->page('lecon/mat-du-couloir')->bodyHtml ?? '');
    }

    /** Un titre par genre, avec une phrase ; un genre sans leçon n'en a pas. */
    public function testLessonListIsSortedByKind(): void
    {
        $lesson = static fn(string $id, string $kind): array => ['id' => $id, 'kind' => $kind, 'title' => "Titre $id", 'summary' => 'S.'];
        $page = $this->site(new ArrayPublicData(lessons: [self::LESSON, $lesson('opera', 'partie'), $lesson('legal', 'piege')]))->page('lecon');

        self::assertNotNull($page);
        self::assertMatchesRegularExpression('#<h2>Cours</h2><p>[^<]+</p><ul class="rows"><li><a href="/lecon/mat-du-couloir">.*'
            . '<h2>Parties de maîtres</h2><p>[^<]+</p><ul class="rows"><li><a href="/lecon/opera">.*'
            . '<h2>Pièges d’ouverture</h2><p>[^<]+</p><ul class="rows"><li><a href="/lecon/legal">#', $page->bodyHtml);
        self::assertStringNotContainsString('<h2>Parties', $this->site(new ArrayPublicData(lessons: [self::LESSON]))->page('lecon')->bodyHtml ?? '');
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
