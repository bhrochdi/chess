<?php

declare(strict_types=1);

namespace LeCercle\Tests\Unit\Infra\Pages;

use LeCercle\Infra\Pages\Language;
use PHPUnit\Framework\TestCase;

/** Langues des pages publiques et des e-mails : adresses, textes, et catalogue complet. */
final class LanguageTest extends TestCase
{
    private const SOURCES = __DIR__ . '/../../../../src/Infra/';

    public function testEveryEnglishAddressLeadsBackToItsPage(): void
    {
        foreach ([
            '' => '/en', 'blog' => '/en/blog', 'blog/chess-rules' => '/en/blog/chess-rules', 'tournoi' => '/en/tournament',
            'tournoi/t1' => '/en/tournament/t1', 'partie/g1' => '/en/game/g1', 'lecon' => '/en/lesson', 'lecon/fork' => '/en/lesson/fork', 'aide' => '/en/help', 'probleme' => '/en/puzzle',
            'confidentialite' => '/en/privacy', 'conditions' => '/en/terms',
        ] as $page => $path) {
            self::assertSame($path, Language::English->path($page));
            self::assertSame([Language::English, $page], Language::ofRoute(ltrim($path, '/')));
            self::assertSame([Language::French, $page], Language::ofRoute(ltrim((string) Language::French->path($page), '/')));
        }
    }

    public function testAnAddressMixingLanguagesDoesNotExist(): void
    {
        foreach (['en/tournoi', 'en/aide', 'en/partie/g1', 'en/lecon', 'en/lecon/fork', 'en/en', 'en/'] as $route) {
            self::assertSame([Language::English, null], Language::ofRoute($route), $route);
        }
        // Un mot qui commence par « en » reste une adresse française (inconnue).
        self::assertSame([Language::French, 'encore'], Language::ofRoute('encore'));
        self::assertNull(Language::English->path('encore'));
    }

    public function testTheApplicationOpensInTheLanguageOfThePage(): void
    {
        self::assertSame('/#/tournoi/t1', Language::French->app('#/tournoi/t1'));
        self::assertSame('/?lang=en#/tournoi/t1', Language::English->app('#/tournoi/t1'));
        self::assertSame('/?confirmer=abc', Language::French->app('', ['confirmer' => 'abc']));
        self::assertSame('/?lang=en&confirmer=abc', Language::English->app('', ['confirmer' => 'abc']));
    }

    public function testMovesAreWrittenWithTheInitialsOfTheLanguage(): void
    {
        $moves = ['Nf3', 'Bxe5+', 'Rad1', 'Qh7#', 'Kf1', 'O-O-O', 'exd8=Q+', 'e4'];
        self::assertSame($moves, array_map(Language::English->san(...), $moves));
        self::assertSame(['Cf3', 'Fxe5+', 'Tad1', 'Dh7#', 'Rf1', 'O-O-O', 'exd8=D+', 'e4'], array_map(Language::French->san(...), $moves));
    }

    public function testAnUnknownCodeMeansFrench(): void
    {
        self::assertSame(Language::English, Language::ofCode('en'));
        foreach (['fr', '', 'EN', 'de', 'en-GB'] as $code) {
            self::assertSame(Language::French, Language::ofCode($code), $code);
        }
    }

    public function testTextsPluralsAndDates(): void
    {
        self::assertSame('Texte neuf', Language::English->tx('Texte neuf'), 'sans traduction, le français reste');
        self::assertSame('a {1} b', Language::French->tx('{0} {1} b', 'a', '{1}'), 'une valeur n’est pas relue comme un modèle');
        self::assertSame(['0 joueur', '1 joueur', '2 joueurs'], array_map(static fn(int $n): string => Language::French->txn($n, '{n} joueur', '{n} joueurs'), [0, 1, 2]));
        self::assertSame(['0 players', '1 player', '2 players'], array_map(static fn(int $n): string => Language::English->txn($n, '{n} joueur', '{n} joueurs'), [0, 1, 2]));
        $points = static fn(Language $l): array => array_map(static fn(float $n): string => $l->txn($n, '{n} pt', '{n} pts'), [0.0, 0.5, 1.0, 1.5, 2.0]);
        self::assertSame(['0 pt', '0,5 pt', '1 pt', '1,5 pt', '2 pts'], $points(Language::French));
        self::assertSame(['0 pts', '0.5 pts', '1 pt', '1.5 pts', '2 pts'], $points(Language::English));
        self::assertSame('09/12/2026', Language::French->day(1_796_774_400));
        self::assertSame('9 December 2026', Language::English->day(1_796_774_400));
    }

    public function testEveryTextIsTranslatedAndNoTranslationIsLeftOver(): void
    {
        $used = [];
        $dynamic = [];
        foreach ([...(glob(self::SOURCES . 'Pages/*.php') ?: []), ...(glob(self::SOURCES . 'Mail/*.php') ?: [])] as $file) {
            if (basename($file) === 'Language.php') {
                continue;
            }
            $code = (string) file_get_contents($file);
            $literal = "'((?:[^'\\\\]|\\\\.)*)'";
            preg_match_all("/(?:->tx|\\\$tx|\\\$t)\\(\\s*$literal/u", $code, $texts);
            preg_match_all("/->txn\\([^,]+,\\s*$literal,\\s*$literal\\)/u", $code, $plurals);
            array_push($used, ...$texts[1], ...$plurals[1], ...$plurals[2]);
            // Un texte calculé échapperait à ce contrôle.
            preg_match_all("/(?:->tx|\\\$tx|\\\$t)\\(\\s*(?!'|\\.\\.\\.\\))[^)]*\\)/u", $code, $calls);
            array_push($dynamic, ...array_map(static fn(string $call): string => basename($file) . ' ' . $call, $calls[0]));
            self::assertSame(substr_count($code, '->txn('), \count($plurals[0]), basename($file) . ' : pluriel illisible par ce contrôle');
        }
        $used = array_values(array_unique(array_map(stripslashes(...), $used)));
        $known = array_keys(Language::English->words());

        self::assertSame(['PageLayout.php ->tx($text)'], $dynamic, 'textes calculés');
        self::assertGreaterThan(100, \count($used));
        self::assertSame([], array_values(array_diff($used, $known)), 'textes sans traduction anglaise');
        self::assertSame([], array_values(array_diff($known, $used)), 'traductions sans usage');
    }

    public function testTranslationsKeepTheHolesAndEnterHtmlSafely(): void
    {
        foreach (Language::English->words() as $french => $english) {
            $holes = static function (string $text): array {
                preg_match_all('/\{\w+\}|<\/?\d+>/', $text, $found);
                sort($found[0]);

                return $found[0];
            };
            self::assertSame($holes($french), $holes($english), $french);
            foreach ([$french, $english] as $text) {
                self::assertDoesNotMatchRegularExpression('/["&<>]/', (string) preg_replace('/<\/?\d+>/', '', $text), $text);
            }
            self::assertNotSame('', trim($english), $french);
        }
    }
}
