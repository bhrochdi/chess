<?php

declare(strict_types=1);

namespace LeCercle\Tests\Unit\Infra\Pages;

use LeCercle\Infra\Pages\HelpFaq;
use LeCercle\Infra\Pages\PublicSite;
use LeCercle\Infra\Pages\Sitemap;
use LeCercle\Infra\Pages\SiteUrl;
use PHPUnit\Framework\TestCase;

final class SitemapTest extends TestCase
{
    public function testListsFixedPagesTournamentsAndLessons(): void
    {
        $data = new ArrayPublicData(
            tournaments: [
                ['id' => 't1', 'startedAt' => 1_765_000_000_000],
                ['id' => 't2', 'startedAt' => null],
            ],
            lessons: [['id' => 'le-clouage', 'kind' => 'cours', 'title' => 'T', 'summary' => 'S']],
        );
        $xml = (new Sitemap($data, new SiteUrl('https://le-cercle.space')))->xml();

        self::assertNotFalse(simplexml_load_string($xml), 'XML bien formé');
        foreach (['/', '/tournoi', '/lecon', '/aide', '/confidentialite', '/conditions', '/lecon/le-clouage'] as $path) {
            self::assertStringContainsString('<loc>https://le-cercle.space' . $path . '</loc>', $xml);
        }
        self::assertStringContainsString('<loc>https://le-cercle.space/tournoi/t1</loc><lastmod>2025-12-06</lastmod>', $xml);
        self::assertStringContainsString('<loc>https://le-cercle.space/tournoi/t2</loc></url>', $xml);
    }

    /** Une date n'est donnée que si elle est connue : celle du texte légal affichée en tête, celle de la page ou de la leçon, la plus récente. */
    public function testPagesCarryTheirRealDate(): void
    {
        $lesson = static fn(string $id, ?string $modified): array => ['id' => $id, 'kind' => 'cours', 'title' => 'T', 'summary' => 'S', 'modified' => $modified];
        $data = new ArrayPublicData(lessons: [$lesson('ancienne', '2026-12-07'), $lesson('retouchee', '2099-01-02'), $lesson('sans-date', null)]);
        $xml = (new Sitemap($data, new SiteUrl('https://le-cercle.space'), $data))->xml();

        foreach ([
            '/confidentialite' => PublicSite::LEGAL_UPDATED['confidentialite'], '/en/privacy' => PublicSite::LEGAL_UPDATED['confidentialite'],
            '/conditions' => PublicSite::LEGAL_UPDATED['conditions'],
            '/lecon/ancienne' => PublicSite::LESSONS_UPDATED['fr'], '/en/lesson/ancienne' => PublicSite::LESSONS_UPDATED['en'],
            '/lecon/retouchee' => '2099-01-02', '/lecon/sans-date' => PublicSite::LESSONS_UPDATED['fr'],
        ] as $path => $date) {
            self::assertMatchesRegularExpression('#<loc>https://le-cercle\.space' . $path . '</loc><lastmod>' . $date . '</lastmod>#', $xml, $path);
        }
        foreach (['/', '/tournoi', '/lecon', '/aide'] as $path) {
            self::assertDoesNotMatchRegularExpression('#<loc>https://le-cercle\.space' . $path . '</loc><lastmod>#', $xml, $path . ' : aucune date connue');
        }
    }

    public function testSiteUrlIgnoresStrangeHosts(): void
    {
        self::assertSame('https://le-cercle.space', SiteUrl::fromServer(['HTTPS' => 'on', 'HTTP_HOST' => 'Le-Cercle.space'])->base);
        self::assertSame('http://localhost:8080', SiteUrl::fromServer(['HTTP_HOST' => 'localhost:8080'])->base);
        self::assertSame('http://le-cercle.space', SiteUrl::fromServer(['HTTP_HOST' => 'a"><script>'])->base);
        self::assertSame('http://le-cercle.space', SiteUrl::fromServer([])->base);
    }

    /** Un lien d'e-mail porte un jeton : le Host de la requête, choisi par le client, ne décide pas où il mène. */
    public function testMailLinksNeverFollowAForeignHost(): void
    {
        $foreign = ['HTTPS' => 'on', 'HTTP_HOST' => 'pirate.example'];
        self::assertSame('https://le-cercle.space', SiteUrl::forMail($foreign)->base);
        self::assertSame('https://le-cercle.space', SiteUrl::forMail(['HTTP_HOST' => 'localhost.pirate.example'])->base);
        self::assertSame('https://le-cercle.space', SiteUrl::forMail(['HTTP_HOST' => 'le-cercle.space'])->base);
        self::assertSame('https://club.exemple.fr', SiteUrl::forMail($foreign, 'https://Club.exemple.fr/')->base);
        self::assertSame('https://le-cercle.space', SiteUrl::forMail($foreign, 'pas une adresse')->base);
        self::assertSame('http://localhost:8080', SiteUrl::forMail(['HTTP_HOST' => 'localhost:8080'])->base);
        self::assertSame('http://le-cercle.localhost', SiteUrl::forMail(['HTTP_HOST' => 'le-cercle.localhost'])->base);
    }

    public function testFaqIsReadFromTheHelpMarkup(): void
    {
        $html = '<div class="faq"><details class="faq-item"><summary>Un compte ?</summary><div class="faq-a">'
            . "<p>Non :\n  « invité » suffit.</p></div></details><details class=\"faq-item\"><summary>Vide</summary></details>"
            . '<details><summary>Autre</summary><p>Ignorée.</p></details></div>';

        self::assertSame([['q' => 'Un compte ?', 'a' => 'Non : « invité » suffit.']], HelpFaq::fromHtml($html));
    }

    public function testFaqOfTheRealHelpPage(): void
    {
        $faq = HelpFaq::fromHtml((string) file_get_contents(__DIR__ . '/../../../../public/index.html'));

        self::assertGreaterThan(10, \count($faq));
        self::assertSame('Faut-il un compte pour jouer ?', $faq[0]['q']);
        // Les nouveautés de la refonte ont chacune leur question.
        $all = implode("\n", array_map(static fn(array $f): string => $f['q'] . ' ' . $f['a'], $faq));
        foreach (['Analyser la partie', 'Proposer une revanche', 'Échecs960', 'Alerte « à ton tour »', 'Sur l\'écran d\'accueil', 'Mot de passe oublié ?'] as $term) {
            self::assertStringContainsString($term, $all);
        }
    }
}
