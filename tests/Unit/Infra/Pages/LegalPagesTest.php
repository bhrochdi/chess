<?php

declare(strict_types=1);

namespace LeCercle\Tests\Unit\Infra\Pages;

use LeCercle\Infra\Pages\Language;
use LeCercle\Infra\Pages\PageLayout;
use LeCercle\Infra\Pages\PublicSite;
use LeCercle\Infra\Pages\SiteUrl;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Confidentialité et conditions d'utilisation : les vrais textes, dans les deux langues. */
final class LegalPagesTest extends TestCase
{
    private const DIR = __DIR__ . '/../../../../content/legal/';

    /** @return iterable<string, array{string}> */
    public static function pages(): iterable
    {
        yield 'confidentialité' => ['confidentialite'];
        yield 'conditions' => ['conditions'];
    }

    private static function text(string $page, Language $lang): string
    {
        return (string) file_get_contents(self::DIR . $lang->value . '/' . $page . '.html');
    }

    private static function html(string $page, Language $lang): string
    {
        $site = new SiteUrl('https://le-cercle.space');
        $found = (new PublicSite(new ArrayPublicData(legal: [$page => self::text($page, $lang)]), $site, false, $lang))->page($page);
        self::assertNotNull($found);
        self::assertTrue($found->indexable);

        return (new PageLayout($site))->render($found);
    }

    #[DataProvider('pages')]
    public function testBothLanguagesSayTheSameThings(string $page): void
    {
        $outline = static function (Language $lang) use ($page): array {
            preg_match_all('/<(h2|h3|p|li|dt|dd|strong|a)\b/', self::text($page, $lang), $tags);

            return $tags[1];
        };

        self::assertGreaterThan(30, \count($outline(Language::French)));
        self::assertSame($outline(Language::French), $outline(Language::English), 'mêmes parties, dans le même ordre');
        self::assertDoesNotMatchRegularExpression('/[àâçéèêëîïôùûœ«»]/iu', self::text($page, Language::English));
    }

    #[DataProvider('pages')]
    public function testThePageIsDatedAndLinkedFromEveryFooter(string $page): void
    {
        $french = self::html($page, Language::French);
        $english = self::html($page, Language::English);

        self::assertMatchesRegularExpression('#Dernière mise à jour : <time datetime="\d{4}-\d\d-\d\d">\d\d/\d\d/\d{4}</time>#u', $french);
        self::assertMatchesRegularExpression('#Last updated: <time datetime="\d{4}-\d\d-\d\d">\d+ [A-Z][a-z]+ \d{4}</time>#', $english);
        self::assertStringContainsString('<a href="' . Language::English->path($page) . '" lang="en" hreflang="en">English</a>', $french);
        self::assertStringContainsString('<li><a href="/confidentialite">Confidentialité</a></li><li><a href="/conditions">Conditions d’utilisation</a></li>', $french);
        self::assertStringContainsString('<li><a href="/en/privacy">Privacy</a></li><li><a href="/en/terms">Terms of use</a></li>', $english);
    }

    #[DataProvider('pages')]
    public function testALinkStaysInTheLanguageOfThePage(string $page): void
    {
        foreach (Language::cases() as $lang) {
            preg_match_all('/href="(\/[^"]*)"/', self::text($page, $lang), $links);
            self::assertNotSame([], $links[1]);
            foreach ($links[1] as $link) {
                self::assertSame($lang === Language::English, str_starts_with($link, '/en/') || str_starts_with($link, '/?lang=en'), $link);
            }
        }
    }

    public function testAMissingTextIsNotAnEmptyPage(): void
    {
        self::assertNull((new PublicSite(new ArrayPublicData(), new SiteUrl('https://le-cercle.space')))->page('conditions'));
    }
}
