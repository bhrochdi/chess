<?php

declare(strict_types=1);

namespace LeCercle\Tests\Unit\Infra\Pages;

use LeCercle\Chess\AttackDetector;
use LeCercle\Chess\MoveGenerator;
use LeCercle\Chess\SanFormatter;
use LeCercle\Infra\Pages\Language;
use LeCercle\Infra\Pages\PageLayout;
use LeCercle\Infra\Pages\PublicSite;
use LeCercle\Infra\Pages\Sitemap;
use LeCercle\Infra\Pages\SiteUrl;
use LeCercle\Puzzle\MateSolver;
use LeCercle\Puzzle\Puzzle;
use LeCercle\Puzzle\PuzzleService;
use LeCercle\Shared\Access;
use LeCercle\Tests\Support\ArrayPuzzleCatalogue;
use LeCercle\Tests\Support\FakeSession;
use LeCercle\Tests\Support\FixedClock;
use LeCercle\Tests\Support\InMemoryMembers;
use LeCercle\Tests\Support\InMemorySolutionMemo;
use LeCercle\Tests\Support\InMemorySolveRepository;
use LeCercle\Tests\Unit\Puzzle\MateSolverTest;
use PHPUnit\Framework\TestCase;

/** /probleme et /en/puzzle, avec le vrai service : l'énoncé du jour sans rien de sa solution, et celle de la veille. */
final class PuzzlePageTest extends TestCase
{
    /** La même échelle de tours, jouée par les Noirs : 1… Ta2 2. Rg1 Tb1#. */
    private const BLACK_LADDER = 'r6k/1r6/8/8/7P/8/8/7K b - - 0 1';

    private static function service(string $at): PuzzleService
    {
        $moves = new MoveGenerator(new AttackDetector());

        return new PuzzleService(
            new ArrayPuzzleCatalogue(new Puzzle('noirs', self::BLACK_LADDER, 2), new Puzzle('blancs', MateSolverTest::LADDER, 2)),
            new InMemorySolveRepository(),
            new MateSolver($moves),
            $moves,
            new SanFormatter($moves),
            new Access(new FakeSession(), new InMemoryMembers()),
            new FixedClock(new \DateTimeImmutable($at, new \DateTimeZone('UTC'))),
        );
    }

    private static function html(PuzzleService $service, Language $lang): string
    {
        $url = new SiteUrl('https://le-cercle.space');
        $data = new ArrayPublicData(
            lessons: [
                ['id' => 'mat-du-couloir', 'slug' => $lang === Language::French ? 'mat-du-couloir' : 'back-rank-mate', 'kind' => 'cours', 'title' => 'Mat 1', 'summary' => 'S.'],
                ['id' => 'le-clouage', 'kind' => 'cours', 'title' => 'Hors sujet', 'summary' => 'S.'],
            ],
            puzzle: $service->published(new InMemorySolutionMemo()),
        );
        $page = (new PublicSite($data, $url, true, $lang))->page('probleme');
        self::assertNotNull($page);
        self::assertTrue($page->indexable);

        return (new PageLayout($url))->render($page);
    }

    public function testTheSolutionOfTheDayIsNowhereInThePage(): void
    {
        // Deux jours de suite : chaque problème est tour à tour celui du jour et celui de la veille.
        foreach (['2026-12-24', '2026-12-25'] as $day) {
            $service = self::service($day . ' 23:59:59');
            $line = $service->solution($day)['line'];
            self::assertCount(3, $line);
            $uci = $service->today()['side'] === 'w' ? ['a1a7', 'b2b8'] : ['a8a2', 'b7b1'];
            foreach (Language::cases() as $lang) {
                $html = self::html($service, $lang);
                foreach ([$line[0], $line[2], ...$uci] as $secret) {
                    self::assertStringNotContainsString(rtrim($lang->san($secret), '#'), $html, "$day {$lang->value}");
                    self::assertStringNotContainsString(rtrim($secret, '#'), $html, "$day {$lang->value}");
                }
            }
        }
    }

    public function testYesterdayIsSolvedInTheNotationOfTheLanguage(): void
    {
        $white = self::service('2026-12-25 08:00:00');
        $french = self::html($white, Language::French);
        self::assertStringContainsString('<p class="moves">1. Ta7 h4 2. Tb8#</p>', $french);
        self::assertStringContainsString('Le mat, après Tb8#.', $french);
        self::assertStringContainsString('<time datetime="2026-12-24">24/12/2026</time>, les Blancs matent en 2 coups.', $french);
        self::assertStringContainsString('l’adversaire a 2 réponses possibles', $french);
        self::assertStringContainsString('Problème du <time datetime="2026-12-25">25/12/2026</time>', $french);
        self::assertStringContainsString('Les Noirs jouent et matent en 2 coups', $french);
        self::assertStringContainsString('<p class="moves">1. Ra7 h4 2. Rb8#</p>', self::html($white, Language::English));

        $black = self::service('2026-12-24 08:00:00');
        self::assertStringContainsString('<p class="moves">1… Ta2 2. Rg1 Tb1#</p>', self::html($black, Language::French));
        self::assertStringContainsString('<p class="moves">1… Ra2 2. Kg1 Rb1#</p>', self::html($black, Language::English));
    }

    public function testTitlesLinksAndSitemap(): void
    {
        $service = self::service('2026-12-25 08:00:00');
        $french = self::html($service, Language::French);
        $english = self::html($service, Language::English);

        self::assertStringContainsString('<title>Problème d’échecs du jour : mat en 2 coups — Le Cercle</title>', $french);
        self::assertStringContainsString("<h1>Problème d’échecs du jour\u{A0}: mat en 2 coups</h1>", $french, 'pas de « : » en début de ligne');
        self::assertStringContainsString('<title>Chess puzzle of the day: mate in 2 — Le Cercle</title>', $english);
        self::assertStringContainsString('<a class="btn" href="/#/probleme">', $french);
        self::assertStringContainsString('<a class="btn" href="/?lang=en#/probleme">', $english);
        self::assertStringContainsString('<a href="/lecon/mat-du-couloir">Mat 1</a>', $french);
        self::assertStringContainsString('<a href="/en/lesson/back-rank-mate">Mat 1</a>', $english);
        self::assertStringNotContainsString('Hors sujet', $french);
        foreach ([$french, $english] as $html) {
            self::assertStringContainsString('hreflang="fr" href="https://le-cercle.space/probleme"', $html);
            self::assertStringContainsString('hreflang="en" href="https://le-cercle.space/en/puzzle"', $html);
        }

        $data = new ArrayPublicData();
        $xml = (new Sitemap($data, new SiteUrl('https://le-cercle.space'), $data))->xml();
        self::assertStringContainsString('<loc>https://le-cercle.space/probleme</loc><lastmod>' . $data->puzzleDay() . '</lastmod>', $xml);
        self::assertStringContainsString('<loc>https://le-cercle.space/en/puzzle</loc><lastmod>' . $data->puzzleDay() . '</lastmod>', $xml);
    }

    public function testWithoutAPreviousPuzzleThePageKeepsItsMethod(): void
    {
        $page = (new PublicSite(new ArrayPublicData(), new SiteUrl('https://le-cercle.space')))->page('probleme');

        self::assertNotNull($page);
        self::assertStringNotContainsString('La solution du problème d’hier', $page->bodyHtml);
        self::assertStringContainsString('Comment chercher un mat en 2 coups', $page->bodyHtml);
        self::assertStringNotContainsString('Des mats à reconnaître', $page->bodyHtml, 'aucune leçon publiée');
        self::assertStringNotContainsString('Dix autres mats', $page->bodyHtml, 'article absent');
    }
}
