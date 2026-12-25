<?php

declare(strict_types=1);

namespace LeCercle\Tests\Unit\Infra\Pages;

use LeCercle\Chess\AttackDetector;
use LeCercle\Chess\MoveGenerator;
use LeCercle\Chess\Position;
use LeCercle\Infra\Pages\BlogLibrary;
use LeCercle\Infra\Pages\Language;
use LeCercle\Infra\Puzzle\JsonPuzzleCatalogue;
use LeCercle\Puzzle\MateSolver;
use LeCercle\Tests\Support\QuotedMoves;
use PHPUnit\Framework\TestCase;

/**
 * Aucun coup d'un article n'est écrit de mémoire : positions, suites de coups, mats et gains passent par le moteur, dans
 * les deux langues. Le jugement porté sur une position, et les faits racontés autour, ne sont pas contrôlés.
 */
final class ArticleMovesTest extends TestCase
{
    private const DIR = __DIR__ . '/../../../../content/blog';

    /** Articles qui suivent une même partie d'un titre à l'autre ; ailleurs, chaque titre a ses propres positions. */
    private const ONE_STORY = ['mat-du-berger-et-comment-se-defendre', 'ouvertures-pour-debutants'];

    /** Suites que l'article résume sans numéroter les coups. */
    private const LINES = [
        'ouvertures-pour-debutants' => ['d4 d5 Nf3 Nf6 Bf4 c5 e3 e6 c3 Nc6 Nbd2 Be7 Bd3'],
    ];

    /** Mats et gains annoncés : la suite, puis « mat », ou ce que gagne le camp qui a joué le dernier coup cité (pion 1, pièce 3, tour 5, dame 9). */
    private const RESULTS = [
        'pieges-d-ouverture-aux-echecs' => [
            ['e4 e5 Bc4 Nc6 Qh5 Nf6 Qxf7#', 'mat'],
            ['e4 e5 Nf3 d6 Bc4 Bg4 Nc3 g6 Nxe5 Bxd1 Bxf7+ Ke7 Nd5#', 'mat'],
            ['e4 e5 Nf3 d6 Bc4 Bg4 Nc3 g6 Nxe5 dxe5 Qxg4', 1],
            ['f3 e5 g4 Qh4#', 'mat'],
            ['e4 e5 Nf3 Nc6 Bc4 Nd4 Nxe5 Qg5 Nxf7 Qxg2 Rf1 Qxe4+ Be2 Nf3#', 'mat'],
            ['e4 e5 Nf3 Nc6 Bb5 Nf6 O-O Ng4 h3 h5 hxg4 hxg4 Nxe5 Qh4 f3 g3 Re1 Qh1#', 'mat'],
            ['e4 c5 d4 cxd4 c3 dxc3 Nxc3 Nc6 Nf3 e6 Bc4 Qc7 O-O Nf6 Qe2 Ng4 h3 Nd4 Nxd4 Qh2#', 'mat'],
            ['e4 c5 d4 cxd4 c3 dxc3 Nxc3 Nc6 Nf3 e6 Bc4 Qc7 O-O Nf6 Qe2 Ng4 h3 Nd4 Qd1 Nxf3+ Qxf3 Qh2#', 'mat'],
            ['e4 c5 d4 cxd4 c3 dxc3 Nxc3 Nc6 Nf3 e6 Bc4 Qc7 O-O Nf6 Qe2 Ng4 Rd1 Nd4 Nxd4 Qxh2+ Kf1 Qh1#', 'mat'],
            ['d4 d5 c4 e6 Nc3 Nf6 Bg5 Nbd7 cxd5 exd5 Nxd5 Nxd5 Bxd8 Bb4+ Qd2 Bxd2+ Kxd2 Kxd8', 2],
            ['e4 e5 Nf3 Nc6 Bb5 a6 Ba4 d6 d4 b5 Bb3 Nxd4 Nxd4 exd4 Qxd4 c5 Qd5 Be6 Qc6+ Bd7 Qd5 c4 Bxc4 bxc4 Qxc4', -1],
            ['e4 e5 Nf3 Nc6 Bb5 a6 Ba4 d6 d4 b5 Bb3 Nxd4 Nxd4 exd4 Bd5 Rb8 Bc6+ Bd7 Bxd7+ Qxd7 Qxd4', 0],
            ['d4 d5 c4 e5 dxe5 d4 e3 Bb4+ Bd2 dxe3 fxe3', 1],
            ['d4 e5 dxe5 Nc6 Nf3 Qe7 Bf4 Qb4+ Bd2 Qxb2 Bc3 Bb4 Qd2 Bxc3 Qxc3 Qc1#', 'mat'],
        ],
        'tactique-fourchette-clouage-enfilade' => [
            ['e4 e5 Nf3 Nc6 Bc4 Nf6 Nc3 Nxe4 Nxe4 d5 Bd3 dxe4 Bxe4', 0],
            ['e4 e5 Nf3 Nc6 d4 exd4 Nxd4 Nf6 Nc3 Bb4 a3 Bxc3+ bxc3 Nxe4', 1],
            ['e4 e5 Nf3 Nc6 d4 exd4 Nxd4 Nf6 Nc3 Bb4 Bd3 Nxd4', 3],
            ['e4 e5 Nf3 Nf6 Nxe5 Nxe4 Qe2 Nf6 Nc6+ Be7 Nxd8', 9],
            ['e4 e5 Nf3 Nf6 Nxe5 Nxe4 Qe2 Qe7 Qxe4 d6 d4 dxe5 dxe5', 1],
            ['e4 e5 Nf3 Nf6 Nxe5 d6 Nf3 Nxe4', 0],
        ],
    ];

    private const MATES = 'mat-en-2-coups-exercices';

    public function testEveryBoardIsALegalPosition(): void
    {
        $moves = new MoveGenerator(new AttackDetector());
        foreach ((new BlogLibrary(self::DIR))->articles() as $meta) {
            foreach (self::boards(self::body($meta['slug'], Language::French)) as [$fen, $last]) {
                $position = Position::fromFen($fen);
                $where = "{$meta['slug']} : $fen";
                self::assertSame([1, 1], [substr_count(explode(' ', $fen)[0], 'K'), substr_count(explode(' ', $fen)[0], 'k')], $where);
                $flipped = explode(' ', $fen);
                $flipped[1] = $flipped[1] === 'w' ? 'b' : 'w';
                $flipped[3] = '-';
                self::assertFalse($moves->isInCheck(Position::fromFen(implode(' ', $flipped))), "$where : le camp qui vient de jouer est en échec");
                if ($last !== '') {
                    $square = static fn(string $name): ?string => self::pieceAt($fen, $name);
                    self::assertNull($square(substr($last, 0, 2)), "$where : la case de départ de $last est vide");
                    self::assertSame($flipped[1] === 'w', ctype_upper((string) $square(substr($last, 2))), "$where : $last est le coup du camp qui vient de jouer");
                }
                self::assertNotEmpty($position->toFen());
            }
        }
    }

    /** Chaque coup cité se joue, avec son numéro, son échec et son mat ; un échiquier légendé par des coups montre bien leur position. */
    public function testEveryMoveQuotedCanBePlayed(): void
    {
        $checked = 0;
        foreach ((new BlogLibrary(self::DIR))->articles() as $meta) {
            foreach ([[Language::French, QuotedMoves::FRENCH], [Language::English, QuotedMoves::ENGLISH]] as [$lang, $letters]) {
                foreach (self::sections($meta['slug'], $meta['alternates'][$lang->value], $lang) as $title => $html) {
                    $where = "{$meta['alternates'][$lang->value]}, « $title »";
                    $moves = QuotedMoves::in(self::text($html), $letters);
                    $known = self::known($meta['slug'], $html, $moves);
                    foreach ($moves as $move) {
                        self::assertTrue(QuotedMoves::canBePlayed($move, $known), "$where : « {$move['text']} » ne peut pas se jouer.");
                        $checked++;
                    }
                    foreach (self::boards($html) as [$fen, $last, $caption]) {
                        $shown = QuotedMoves::in($caption, $letters);
                        if ($shown === [] || $shown[0]['turn'] === null) {
                            continue;
                        }
                        [, $end, $uci] = QuotedMoves::walk($shown, $known);
                        self::assertSame(Position::fromFen($fen)->toFen(), $end?->toFen(), "$where : l'échiquier n'est pas la position de sa légende.");
                        self::assertSame($last, $uci, "$where : dernier coup de l'échiquier.");
                    }
                }
            }
        }
        self::assertGreaterThan(600, $checked);
    }

    /** Les mats et les gains annoncés sont ceux de suites que l'article donne en entier. */
    public function testMatesAndGainsAreReal(): void
    {
        foreach (self::RESULTS as $slug => $results) {
            $reached = [];
            foreach (self::sections($slug, $slug, Language::French) as $html) {
                foreach (self::known($slug, $html, QuotedMoves::in(self::text($html))) as $position) {
                    $reached[$position->toFen()] = true;
                }
            }
            foreach ($results as [$line, $result]) {
                $positions = QuotedMoves::replay(Position::initial(), explode(' ', $line));
                self::assertNotNull($positions, "$slug : $line");
                $end = $positions[\count($positions) - 1];
                self::assertArrayHasKey($end->toFen(), $reached, "$slug : l'article ne donne pas la suite $line");
                if ($result === 'mat') {
                    self::assertStringEndsWith('#', $line);
                    self::assertSame([], QuotedMoves::legal($end), "$slug : $line");
                    continue;
                }
                self::assertSame($result, self::material($end) * (\count($positions) % 2 === 1 ? 1 : -1), "$slug : gain de $line");
            }
        }
    }

    /** Dix positions nouvelles, au premier coup unique : sept échecs, puis trois coups tranquilles. */
    public function testTheTenMatesAreUniqueNewAndSorted(): void
    {
        $moves = new MoveGenerator(new AttackDetector());
        $solver = new MateSolver($moves);
        $body = self::body(self::MATES, Language::French);
        $boards = self::boards($body);
        self::assertCount(10, $boards);
        self::assertSame(10, preg_match_all('#<h3>Solution (\d+) : (.*?)</h3>#', $body, $solutions));
        self::assertSame(array_map(strval(...), range(1, 10)), $solutions[1]);
        $placement = static fn(string $fen): string => explode(' ', $fen)[0];
        $daily = array_map(static fn($p): string => $placement($p->fen), (new JsonPuzzleCatalogue(\dirname(self::DIR) . '/puzzles/catalogue.json'))->all());

        foreach ($boards as $i => [$fen]) {
            $where = 'Exercice ' . ($i + 1);
            self::assertNotContains($placement($fen), $daily, "$where : déjà au catalogue des problèmes du jour");
            $position = Position::fromFen($fen);
            self::assertSame([], $solver->keyMoves($position, 1), "$where : mat en 1");
            $keys = $solver->keyMoves($position, 2);
            self::assertCount(1, $keys, "$where : un seul premier coup");
            $key = QuotedMoves::legal($position)[$keys[0]->toUci()];
            $given = QuotedMoves::in($solutions[2][$i])[0];
            self::assertSame($key, $given['san'] . $given['mark'], "$where : solution");
            self::assertSame($i < 7, str_ends_with($key, '+'), "$where : échec, ou coup tranquille à la fin");
            self::assertStringNotContainsString('x', $key, "$where : aucune solution ne commence par une prise");
            if ($i === 9) {
                self::assertCount(15, $moves->legalMoves($position->apply($keys[0])), "$where : quinze réponses");
            }
            if ($i === 4) {
                self::assertCount(9, preg_grep('/^Q.*\+$/', QuotedMoves::legal($position)) ?: [], "$where : neuf échecs de dame");
            }
        }
    }

    /** Une traduction cite les mêmes coups que l'original, un à un. */
    public function testTranslationsQuoteTheSameMoves(): void
    {
        $sorted = static function (string $html, string $letters): array {
            $moves = array_map(static fn(array $m): string => "{$m['turn']} {$m['san']}{$m['mark']}", QuotedMoves::in(self::text($html), $letters));
            sort($moves);

            return $moves;
        };
        foreach ((new BlogLibrary(self::DIR))->articles() as $meta) {
            if (!\in_array($meta['slug'], [self::MATES, ...array_keys(self::RESULTS)], true)) {
                continue;
            }
            self::assertSame(
                $sorted(self::body($meta['slug'], Language::French), QuotedMoves::FRENCH),
                $sorted(self::body($meta['alternates']['en'], Language::English), QuotedMoves::ENGLISH),
                $meta['slug'],
            );
        }
    }

    private static function body(string $slug, Language $lang): string
    {
        return (new BlogLibrary(self::DIR, $lang))->find($slug)['body'] ?? self::fail("Article absent : $slug");
    }

    /**
     * L'article découpé à chaque titre. Un exercice et sa solution, sous deux titres du même numéro, forment une section.
     *
     * @return array<string, string>
     */
    private static function sections(string $article, string $slug, Language $lang): array
    {
        $body = self::body($slug, $lang);
        if (\in_array($article, self::ONE_STORY, true)) {
            return [$slug => $body];
        }
        $sections = [];
        foreach (preg_split('/(?=<h[23]>)/', $body) ?: [] as $part) {
            $title = preg_match('#^<h[23]>(.*?)</h[23]>#', $part, $m) === 1 ? $m[1] : '';
            $key = preg_match('/^(?:Exercice|Solution|Puzzle) (\d+)/', $title, $n) === 1 ? "n° $n[1]" : $title;
            $sections[$key] = ($sections[$key] ?? '') . $part;
        }

        return $sections;
    }

    /**
     * Les positions qu'une section fait connaître : le départ, ses échiquiers, et tout ce que ses coups numérotés en tirent.
     *
     * @param list<array{text: string, turn: string|null, san: string, mark: string, next: bool}> $moves
     * @return list<Position>
     */
    private static function known(string $article, string $html, array $moves): array
    {
        $known = [Position::initial(), ...array_map(static fn(array $board): Position => Position::fromFen($board[0]), self::boards($html))];
        foreach (self::LINES[$article] ?? [] as $line) {
            $known = [...$known, ...QuotedMoves::replay(Position::initial(), explode(' ', $line)) ?? self::fail("$article : $line")];
        }

        return QuotedMoves::walk($moves, $known)[0];
    }

    /** @return list<array{string, string, string}> position, dernier coup (UCI ou rien) et légende de chaque échiquier */
    private static function boards(string $html): array
    {
        preg_match_all('#<figure data-fen="([^"]+)"(?: data-last="([^"]+)")?[^>]*><figcaption>(.*?)</figcaption>#', $html, $figures, PREG_SET_ORDER);

        return array_map(static fn(array $f): array => [$f[1], $f[2], self::text($f[3])], $figures);
    }

    private static function text(string $html): string
    {
        return html_entity_decode(strip_tags((string) preg_replace('#</(?:p|h2|h3|li|figcaption)>#', "\n", $html)));
    }

    private static function pieceAt(string $fen, string $square): ?string
    {
        $row = preg_replace_callback('/\d/', static fn(array $d): string => str_repeat('.', (int) $d[0]), explode('/', explode(' ', $fen)[0])[8 - (int) $square[1]]);
        $piece = ((string) $row)[\ord($square[0]) - \ord('a')];

        return $piece === '.' ? null : $piece;
    }

    /** Matériel des Blancs moins celui des Noirs. */
    private static function material(Position $position): int
    {
        $values = ['P' => 1, 'N' => 3, 'B' => 3, 'R' => 5, 'Q' => 9];
        $sum = 0;
        foreach (str_split(explode(' ', $position->toFen())[0]) as $piece) {
            $sum += ($values[strtoupper($piece)] ?? 0) * (ctype_upper($piece) ? 1 : -1);
        }

        return $sum;
    }
}
