<?php

declare(strict_types=1);

namespace LeCercle\Tests\Unit\Infra\Academy;

use LeCercle\Academy\Lesson;
use LeCercle\Academy\LessonFrames;
use LeCercle\Chess\AttackDetector;
use LeCercle\Chess\MoveGenerator;
use LeCercle\Chess\Position;
use LeCercle\Infra\Db\Driver;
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
        'piege-siberien' => ['hxg4 Nxe2+'],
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
        $quoted = '/(?<![\p{L}\d])(?|(\d+)(\.{1,3})((?:[RDTFC][a-h]?[1-8]?x?|[a-h]x)?[a-h][1-8](?:=[DTFC])?|O-O(?:-O)?)'
            . '|()()((?:[RDTFC][a-h]?[1-8]?x?|[a-h]x)[a-h][1-8](?:=[DTFC])?|O-O(?:-O)?))([+#]?)/u';
        $frames = LessonFrames::standard();
        $checked = 0;
        foreach (self::lessons() as $lesson) {
            $found = [];
            foreach (SeedLessons::texts($lesson) as $text) {
                preg_match_all($quoted, $text, $matches, PREG_SET_ORDER);
                $found = [...$found, ...$matches];
            }
            $variations = self::VARIATIONS[$lesson->id] ?? [];
            if ($found === [] && $variations === []) {
                continue;
            }
            $known = self::positions($frames, $lesson);
            foreach ($variations as $line) {
                $played = null;
                foreach ($known as $position) {
                    $played ??= self::replay($frames, $position, explode(' ', $line));
                }
                self::assertNotNull($played, "{$lesson->id} : la suite « $line » ne se joue dans aucune position de la leçon.");
                $known = [...$known, ...$played];
            }
            foreach ($found as [$whole, $number, $dots, $move, $mark]) {
                $san = strtr($move, ['R' => 'K', 'D' => 'Q', 'T' => 'R', 'F' => 'B', 'C' => 'N']);
                self::assertTrue(self::canBePlayed($frames, $known, $san, $mark, $number === '' ? null : $number . ($dots === '.' ? 'w' : 'b')), "{$lesson->id} : « $whole » ne peut pas se jouer.");
                $checked++;
            }
        }
        self::assertGreaterThan(30, $checked);
    }

    /** @var array<string, array<string, string>> coups légaux des positions déjà rencontrées : plusieurs textes citent les mêmes */
    private static array $legal = [];

    /** @return array<string, string> coups légaux, UCI vers notation algébrique anglaise */
    private static function legal(LessonFrames $frames, Position $position): array
    {
        return self::$legal[$position->toFen()] ??= $frames->legalSan($position);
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

    /**
     * @param list<string> $line
     * @return list<Position>|null les positions de la suite ; null si un coup ne peut pas se jouer tel qu'il est écrit
     */
    private static function replay(LessonFrames $frames, Position $position, array $line): ?array
    {
        $positions = [];
        foreach ($line as $san) {
            $uci = array_search($san, self::legal($frames, $position), true);
            $position = $uci === false ? null : $frames->after($position, $uci);
            if ($position === null) {
                return null;
            }
            $positions[] = $position;
        }

        return $positions;
    }

    /**
     * @param list<Position> $positions
     * @param string $mark « + » ou « # » écrit dans le texte, qui doit être exact ; rien n'est exigé d'un coup qui n'en porte pas
     * @param string|null $turn numéro du coup et camp au trait, « 24w » ; null si le texte ne les donne pas
     */
    private static function canBePlayed(LessonFrames $frames, array $positions, string $san, string $mark, ?string $turn): bool
    {
        foreach ($positions as $position) {
            $fen = explode(' ', $position->toFen());
            if ($turn !== null && $turn !== $fen[5] . $fen[1]) {
                continue;
            }
            foreach (self::legal($frames, $position) as $legal) {
                if ($mark === '' ? rtrim($legal, '+#') === $san : $legal === $san . $mark) {
                    return true;
                }
            }
        }

        return false;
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

        $statements = static fn(string $dir): array => array_values(array_filter(
            file(Driver::Mysql->migrationsDirectory() . "/../$dir/711-lecon-piege-elephant.sql", FILE_IGNORE_NEW_LINES) ?: [],
            static fn(string $line): bool => !str_starts_with($line, '--'),
        ));
        self::assertNotEmpty($statements('migrations'));
        self::assertSame($statements('migrations'), $statements('migrations-sqlite'));
    }
}
