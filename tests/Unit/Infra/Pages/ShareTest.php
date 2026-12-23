<?php

declare(strict_types=1);

namespace LeCercle\Tests\Unit\Infra\Pages;

use LeCercle\Infra\Pages\PublicSite;
use LeCercle\Infra\Pages\ShareCard;
use LeCercle\Infra\Pages\ShareLinks;
use LeCercle\Infra\Pages\SiteUrl;
use PHPUnit\Framework\TestCase;

final class ShareTest extends TestCase
{
    private function site(ArrayPublicData $data, bool $cards = false): PublicSite
    {
        return new PublicSite($data, new SiteUrl('https://le-cercle.space'), $cards);
    }

    public function testShareLinksEncodeTheTextAndTheLink(): void
    {
        $urls = ShareLinks::urls('https://le-cercle.space/partie/g1', 'Je te défie & toi ?');

        self::assertSame('https://wa.me/?text=Je%20te%20d%C3%A9fie%20%26%20toi%20%3F%20https%3A%2F%2Fle-cercle.space%2Fpartie%2Fg1', $urls['whatsapp']);
        self::assertSame('https://www.facebook.com/sharer/sharer.php?u=https%3A%2F%2Fle-cercle.space%2Fpartie%2Fg1', $urls['facebook']);
        self::assertStringStartsWith('https://x.com/intent/post?text=Je%20te%20d%C3%A9fie%20%26%20toi%20%3F&url=', $urls['x']);
    }

    public function testShareRowHasFourButtonsAndSafeLinks(): void
    {
        $row = ShareLinks::row('https://le-cercle.space/partie/g1', 'Texte "piégé" <b>', 'Inviter un ami');

        self::assertSame(3, substr_count($row, 'rel="noopener noreferrer"'));
        self::assertStringContainsString('data-copy="https://le-cercle.space/partie/g1"', $row);
        self::assertStringContainsString('aria-label="Inviter un ami"', $row);
        self::assertStringNotContainsString('<b>', $row);
    }

    public function testOpenChallengeIsAnInvitation(): void
    {
        $game = ArrayPublicData::game1(['status' => 'open', 'black' => null, 'moves' => []]);
        $page = $this->site(new ArrayPublicData(games: ['g1' => $game]))->page('partie/g1');

        self::assertNotNull($page);
        self::assertSame('Alice cherche un adversaire — partie d’échecs', $page->title);
        self::assertStringContainsString('Relève le défi', $page->description);
        self::assertStringContainsString('Relever le défi', $page->bodyHtml);
        self::assertStringContainsString('Inviter un ami', $page->bodyHtml);
        self::assertStringContainsString('href="/#/partie/g1"', $page->bodyHtml);
        self::assertStringNotContainsString('Coups joués', $page->bodyHtml);
        self::assertFalse($page->indexable, 'une partie n’est pas faite pour les résultats de recherche');
        self::assertNull($page->image);
    }

    public function testPlayingAndFinishedGames(): void
    {
        $data = new ArrayPublicData(games: [
            'g1' => ArrayPublicData::game1(),
            'g2' => ArrayPublicData::game1(['id' => 'g2', 'status' => 'finished', 'result' => '1-0']),
        ]);
        $site = $this->site($data, cards: true);

        $live = $site->page('partie/g1');
        self::assertNotNull($live);
        self::assertStringContainsString('Suivre la partie en direct', $live->bodyHtml);
        self::assertStringContainsString('1. e4 e5 2. Cf3', $live->bodyHtml);
        self::assertSame('/og/partie/g1.jpg', $live->image);

        $done = $site->page('partie/g2');
        self::assertNotNull($done);
        self::assertStringContainsString('Alice contre Bob (5 min + 3 s) : Victoire des Blancs.', $done->description);
        self::assertStringContainsString('Revoir la partie', $done->bodyHtml);
        self::assertNull($site->page('partie/g9'));
    }

    public function testPlayerNamesAreEscapedOnGamePages(): void
    {
        $game = ArrayPublicData::game1(['white' => ['id' => 'u1', 'pseudo' => '<img src=x onerror=1>']]);
        $page = $this->site(new ArrayPublicData(games: ['g1' => $game]))->page('partie/g1');

        self::assertNotNull($page);
        self::assertStringNotContainsString('<img', $page->bodyHtml);
    }

    public function testCardTextsComeFromServerData(): void
    {
        $data = new ArrayPublicData(
            details: ['t1' => ArrayPublicData::tournament1()],
            articles: [['slug' => 'regles', 'title' => 'Les règles', 'description' => 'D', 'published' => '2026-12-09', 'lesson' => null, 'body' => '']],
            games: ['g1' => ArrayPublicData::game1()],
        );
        $site = $this->site($data);

        self::assertSame(
            ['kicker' => 'Partie en direct', 'title' => 'Alice contre Bob', 'subtitle' => '5 min + 3 s'],
            $site->card('partie/g1'),
        );
        self::assertSame(
            ['kicker' => 'Tournoi · Système suisse', 'title' => 'Open d’hiver', 'subtitle' => 'En cours · 2 joueurs'],
            $site->card('tournoi/t1'),
        );
        self::assertSame('Les règles', $site->card('blog/regles')['title'] ?? null);
        foreach (['partie/absente', 'tournoi/t9', 'blog/x', 'lecon/x', 'partie', 'partie/a/b', 'partie/a b'] as $route) {
            self::assertNull($site->card($route), $route);
        }
    }

    private static function shareCard(): ShareCard
    {
        $root = __DIR__ . '/../../../../';

        return new ShareCard($root . 'public/img/le-cercle-partage.jpg', $root . 'content/share/BricolageGrotesque-Regular.ttf', $root . 'content/share/BricolageGrotesque-ExtraBold.ttf');
    }

    public function testShareCardDrawsA1200By630Jpeg(): void
    {
        $card = self::shareCard();
        if (!$card->available()) {
            self::markTestSkipped('GD avec FreeType indisponible.');
        }

        $jpeg = $card->jpeg('Tournoi · Système suisse', str_repeat('Un titre très long ', 20), str_repeat('et un sous-titre interminable ', 10));
        $size = getimagesizefromstring($jpeg);

        self::assertNotFalse($size);
        self::assertSame([1200, 630, IMAGETYPE_JPEG], [$size[0], $size[1], $size[2]]);
        self::assertLessThan(250_000, \strlen($jpeg), 'WhatsApp ignore les aperçus trop lourds');
        self::assertFalse((new ShareCard('/absent.jpg', '/absent.ttf', '/absent.ttf'))->available());
    }

    public function testShareCardShrinksTheTitleBeforeCuttingIt(): void
    {
        $card = self::shareCard();
        if (!$card->available()) {
            self::markTestSkipped('GD avec FreeType indisponible.');
        }

        // Titres d'articles coupés à la taille 50 (« expliquées… », « pour… ») : ils doivent tenir en entier.
        foreach (['Les règles des échecs expliquées simplement', 'Les meilleures ouvertures d\'échecs pour débutants'] as $title) {
            $layout = $card->titleLayout($title);
            self::assertLessThanOrEqual(3, \count($layout['lines']), $title);
            self::assertSame($title, implode(' ', $layout['lines']), $title);
        }

        self::assertSame(50, $card->titleLayout('Les règles')['size'], 'un titre court garde la grande taille');

        $long = $card->titleLayout(str_repeat('Un titre très long ', 20));
        self::assertCount(3, $long['lines']);
        self::assertSame(38, $long['size']);
        self::assertStringEndsWith('…', $long['lines'][2]);
    }
}
