<?php

declare(strict_types=1);

namespace LeCercle\Tests\Unit\Infra\Academy;

use LeCercle\Academy\Lesson;
use LeCercle\Academy\LessonFrames;
use LeCercle\Chess\AttackDetector;
use LeCercle\Chess\MoveGenerator;
use LeCercle\Chess\Position;
use LeCercle\Infra\Db\Driver;
use LeCercle\Tests\Support\QuotedMoves;
use LeCercle\Tests\Support\SeedLessons;
use PHPUnit\Framework\TestCase;

/**
 * Garde des leçons livrées par la migration 602 : une base SQLite neuve, à
 * part de la base des tests d'intégration (vidée avant chaque test), reçoit
 * toutes les migrations ; chaque leçon est rejouée coup par coup.
 */
final class SeedLessonsTest extends TestCase
{
    /** L'ordre de l'ancien catalogue.json. */
    private const IDS = [
        'mat-du-couloir', 'la-fourchette', 'le-clouage', 'l-enfilade', 'l-attaque-a-la-decouverte',
        'le-mat-a-l-etouffee', 'le-mat-de-l-escalier', 'la-prise-en-passant', 'la-promotion', 'la-regle-du-carre',
        'partie-de-l-opera', 'l-immortelle', 'la-toujours-jeune', 'steinitz-von-bardeleben', 'rotlewi-rubinstein',
        'reti-tartakower', 'la-chasse-au-roi', 'levitsky-marshall', 'botvinnik-capablanca', 'la-partie-du-siecle',
        'kasparov-topalov',
        'le-mat-du-sot', 'le-coup-du-berger', 'piege-de-legal', 'piege-de-blackburne', 'piege-de-la-canne-a-peche',
        'piege-siberien', 'piege-de-l-elephant', 'piege-de-l-arche-de-noe', 'piege-de-lasker', 'piege-de-l-englund',
    ];

    /** Les suites de coups que les textes évoquent sans que la leçon les joue, en notation algébrique anglaise. */
    private const VARIATIONS = [
        'steinitz-von-bardeleben' => ['Kxe7 Re1+', 'Qxe7 Rxc8+'],
        // Trois coups retardent le mat, qui vient au suivant.
        'rotlewi-rubinstein' => ['Qf3 Rxh2#', 'Rf3 Bxf3 Qxf3 Rxh2#', 'Rf2 Bxf2 a4 Rxh2#', 'Bd4 Bxd4 a4 Rxh2#'],
        'levitsky-marshall' => ['hxg3 Ne2#', 'fxg3 Ne2+ Kh1 Rxf1#', 'Qxg3 Ne2+ Kh1 Nxg3+'],
        'piege-siberien' => ['hxg4 Nxe2+', 'Qd1 Nxf3+ Qxf3 Qh2#', 'Qd1 Nxf3+ gxf3 Qh2#', 'Qd3 Nxf3+ Qxf3 Qh2#', 'Qd3 Nxf3+ gxf3 Qh2#'],
        'piege-de-l-arche-de-noe' => ['Bxc4 bxc4 Qxc4'],
    ];

    /** @return list<Lesson> */
    private static function lessons(): array
    {
        return SeedLessons::library()->all();
    }

    public function testIdsMatchTheFormerCatalogue(): void
    {
        self::assertSame(self::IDS, array_map(static fn(Lesson $l): string => $l->id, self::lessons()));
    }

    public function testEveryLessonReplaysAndAsksAQuestion(): void
    {
        $frames = LessonFrames::standard();
        foreach (self::lessons() as $lesson) {
            $all = $frames->of($lesson);
            self::assertCount($lesson->count(), $all, $lesson->id);
            foreach ($all as $i => $frame) {
                self::assertSame($frame->shownFen, $frames->shownFen($lesson, $i), "{$lesson->id}, étape " . ($i + 1));
            }
            $questions = array_filter($lesson->steps, static fn($s): bool => $s->find !== null);
            self::assertNotEmpty($questions, "{$lesson->id} : au moins une question attendue.");
        }
    }

    /** Les textes notent les coups à la française (R, D, T, F, C), comme le reste du site. */
    public function testTextsUseFrenchNotation(): void
    {
        foreach (self::lessons() as $lesson) {
            foreach (SeedLessons::texts($lesson) as $text) {
                self::assertDoesNotMatchRegularExpression(
                    '/(?<!\p{L})[KQBN]x?[a-h]?[1-8]?x?[a-h][1-8]|=[QBN]/u',
                    $text,
                    "{$lesson->id} : coup en notation anglaise.",
                );
            }
        }
    }

    /**
     * Un coup cité dans un texte peut se jouer, avec son numéro, son échec et son mat : dans une position de la leçon, ou
     * dans une suite de VARIATIONS, rejouée elle aussi. Le reste de la phrase, ses faits et son jugement, n'est pas contrôlé.
     */
    public function testEveryMoveQuotedInATextCanBePlayed(): void
    {
        $frames = LessonFrames::standard();
        $checked = 0;
        foreach (self::lessons() as $lesson) {
            $found = array_merge(...array_map(static fn(string $text): array => QuotedMoves::in($text), SeedLessons::texts($lesson)));
            $variations = self::VARIATIONS[$lesson->id] ?? [];
            if ($found === [] && $variations === []) {
                continue;
            }
            $known = self::positions($frames, $lesson);
            foreach ($variations as $line) {
                $played = null;
                foreach ($known as $position) {
                    $played ??= QuotedMoves::replay($position, explode(' ', $line));
                }
                self::assertNotNull($played, "{$lesson->id} : la suite « $line » ne se joue dans aucune position de la leçon.");
                $known = [...$known, ...$played];
            }
            foreach ($found as $move) {
                self::assertTrue(QuotedMoves::canBePlayed($move, $known), "{$lesson->id} : « {$move['text']} » ne peut pas se jouer.");
                $checked++;
            }
        }
        self::assertGreaterThan(30, $checked);
    }

    /** @return list<Position> les positions que la leçon traverse, dans l'ordre */
    private static function positions(LessonFrames $frames, Lesson $lesson): array
    {
        $positions = [$position = Position::fromFen($lesson->fen)];
        foreach ($lesson->steps as $step) {
            foreach ([...$step->play, ...($step->find === null ? [] : [$step->find->accept[0], ...$step->find->then])] as $uci) {
                $positions[] = $position = $frames->after($position, $uci) ?? self::fail("{$lesson->id} : coup illégal $uci.");
            }
        }

        return $positions;
    }

    /** Une question dont la réponse mate accepte tous les mats en un coup : un autre mat ne doit pas être refusé. */
    public function testMateQuestionsAcceptEveryMate(): void
    {
        $moves = new MoveGenerator(new AttackDetector());
        $frames = LessonFrames::standard();
        foreach (self::lessons() as $lesson) {
            foreach ($frames->of($lesson) as $i => $frame) {
                $find = $lesson->steps[$i]->find;
                if ($find === null) {
                    continue;
                }
                $position = Position::fromFen($frame->shownFen);
                $mates = [];
                foreach ($moves->legalMoves($position) as $move) {
                    $after = $position->apply($move);
                    if ($moves->legalMoves($after) === [] && $moves->isInCheck($after)) {
                        $mates[] = $move->toUci();
                    }
                }
                if (!\in_array($find->accept[0], $mates, true)) {
                    continue;
                }
                sort($mates);
                $accept = $find->accept;
                sort($accept);
                self::assertSame($mates, $accept, "{$lesson->id}, étape " . ($i + 1) . ' : tous les mats doivent être acceptés.');
            }
        }
    }

    /** Le décompte écrit à la fin du piège de l'éléphant est celui de la partie jouée (migration 711). */
    public function testTheElephantTrapCountsEveryCapture(): void
    {
        $lesson = SeedLessons::library()->find('piege-de-l-elephant');
        self::assertNotNull($lesson);
        self::assertCount(7, $lesson->steps);
        $end = LessonFrames::standard()->of($lesson)[6]->shownFen;
        $lost = static fn(string $piece): int => substr_count(explode(' ', $lesson->fen)[0], $piece) - substr_count(explode(' ', $end)[0], $piece);

        self::assertSame(['q' => 1, 'b' => 1, 'n' => 0, 'r' => 0, 'p' => 2], array_combine($black = ['q', 'b', 'n', 'r', 'p'], array_map($lost, $black)));
        self::assertSame(['Q' => 1, 'B' => 1, 'N' => 1, 'R' => 0, 'P' => 1], array_combine($white = ['Q', 'B', 'N', 'R', 'P'], array_map($lost, $white)));
        self::assertStringContainsString(
            'les Noirs ont donné une dame, un fou et deux pions ; ils ont pris une dame, un fou, un cavalier et un pion.',
            $lesson->steps[6]->text,
        );
    }

    /** Les deux moteurs reçoivent les mêmes lignes ; seul l'en-tête diffère. */
    public function testBothSeedFilesHaveTheSameInserts(): void
    {
        $inserts = static fn(string $dir): array => array_values(array_filter(
            file(Driver::Mysql->migrationsDirectory() . "/../$dir/602-academie-contenu.sql", FILE_IGNORE_NEW_LINES) ?: [],
            static fn(string $line): bool => str_starts_with($line, 'INSERT'),
        ));

        self::assertNotEmpty($inserts('migrations'));
        self::assertSame($inserts('migrations'), $inserts('migrations-sqlite'));

        foreach (['711-lecon-piege-elephant.sql', '713-lecons-corrections.sql'] as $file) {
            $statements = static fn(string $dir): array => array_values(array_filter(
                file(Driver::Mysql->migrationsDirectory() . "/../$dir/$file", FILE_IGNORE_NEW_LINES) ?: [],
                static fn(string $line): bool => !str_starts_with($line, '--'),
            ));
            self::assertNotEmpty($statements('migrations'), $file);
            self::assertSame($statements('migrations'), $statements('migrations-sqlite'), $file);
        }
    }

    /** Chaque phrase corrigée par la migration 713 se vérifie sur l'échiquier de sa leçon. */
    public function testCorrectedSentencesMatchTheBoard(): void
    {
        $library = SeedLessons::library();
        $frames = LessonFrames::standard();
        $board = static function (string $id, int $step) use ($library, $frames): array {
            $lesson = $library->find($id) ?? self::fail($id);
            $position = Position::fromFen($frames->of($lesson)[$step]->shownFen);

            return [$lesson, static function (string $square) use ($position): string {
                $rows = array_map(static fn(string $r): string => (string) preg_replace_callback('/\d/', static fn(array $d): string => str_repeat('.', (int) $d[0]), $r), explode('/', explode(' ', $position->toFen())[0]));

                return $rows[8 - (int) $square[1]][\ord($square[0]) - \ord('a')];
            }];
        };

        [$hunt, $at] = $board('la-chasse-au-roi', 2);
        self::assertStringContainsString("de g8 jusqu'en g1", $hunt->summary);
        self::assertSame('k', $at('g8'));
        [$marshall, $at] = $board('levitsky-marshall', 4);
        self::assertStringContainsString('à trois pièces à la fois', $marshall->summary);
        self::assertSame(['q', 'P', 'P', 'Q'], [$at('g3'), $at('h2'), $at('f2'), $at('g5')]);
        [$century, $at] = $board('la-partie-du-siecle', 9);
        self::assertStringContainsString('mate avec une tour, deux fous et un cavalier', $century->summary);
        self::assertSame(['K', 'r', 'b', 'b', 'n'], [$at('c1'), $at('c2'), $at('b3'), $at('b4'), $at('c3')]);
        self::assertStringContainsString('de g1 à c1', $century->steps[7]->text);
        [$evergreen, $at] = $board('la-toujours-jeune', 1);
        self::assertStringContainsString('dame en a4, tour en e1, fou en a3', $evergreen->steps[1]->text);
        self::assertSame(['Q', 'R', 'B'], [$at('a4'), $at('e1'), $at('a3')]);
        self::assertSame("Cherche la case d'où le cavalier attaque h8.", $library->find('le-mat-a-l-etouffee')?->steps[1]->find?->hint);
    }
}
