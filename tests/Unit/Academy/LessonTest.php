<?php

declare(strict_types=1);

namespace LeCercle\Tests\Unit\Academy;

use LeCercle\Academy\Lesson;
use LeCercle\Academy\LessonKind;
use LeCercle\Shared\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class LessonTest extends TestCase
{
    private const START = 'rnbqkbnr/pppppppp/8/8/8/8/PPPPPPPP/RNBQKBNR w KQkq - 0 1';

    /** @return array<string, mixed> */
    private static function data(): array
    {
        return [
            'id' => 't',
            'kind' => 'cours',
            'title' => 'Titre',
            'summary' => 'Résumé',
            'fen' => self::START,
            'steps' => [
                ['text' => 'Ouverture', 'play' => ['e2e4', 'e7e5']],
                ['text' => 'À toi', 'find' => ['accept' => ['g1f3'], 'hint' => 'Un cavalier', 'then' => ['b8c6']]],
            ],
        ];
    }

    public function testFromArrayReadsAllFields(): void
    {
        $lesson = Lesson::fromArray(self::data());

        self::assertSame('t', $lesson->id);
        self::assertSame(LessonKind::Cours, $lesson->kind);
        self::assertSame('Titre', $lesson->title);
        self::assertSame('Résumé', $lesson->summary);
        self::assertSame(self::START, $lesson->fen);
        self::assertSame('white', $lesson->orientation);
        self::assertSame(2, $lesson->count());
        self::assertSame(['e2e4', 'e7e5'], $lesson->steps[0]->play);
        self::assertNull($lesson->steps[0]->find);
        self::assertSame([], $lesson->steps[1]->play);
        self::assertNotNull($lesson->steps[1]->find);
        self::assertSame(['g1f3'], $lesson->steps[1]->find->accept);
        self::assertSame('Un cavalier', $lesson->steps[1]->find->hint);
        self::assertSame(['b8c6'], $lesson->steps[1]->find->then);
    }

    public function testThenDefaultsToEmptyAndOrientationIsRead(): void
    {
        $data = self::data();
        $data['orientation'] = 'black';
        $data['steps'][1]['find'] = ['accept' => ['g1f3'], 'hint' => 'Un cavalier'];
        $lesson = Lesson::fromArray($data);

        self::assertSame('black', $lesson->orientation);
        self::assertSame([], $lesson->steps[1]->find?->then);
    }

    /** @return iterable<string, array{\Closure(array<string, mixed>): array<string, mixed>}> */
    public static function badShapes(): iterable
    {
        yield 'identifiant invalide' => [static fn(array $d): array => ['id' => 'Mauvais Id'] + $d];
        yield 'genre inconnu' => [static fn(array $d): array => ['kind' => 'roman'] + $d];
        yield 'titre vide' => [static fn(array $d): array => ['title' => ' '] + $d];
        yield 'aucune étape' => [static fn(array $d): array => ['steps' => []] + $d];
        yield 'étape sans texte' => [static fn(array $d): array => ['steps' => [['play' => ['e2e4']]]] + $d];
        yield 'question sans réponse' => [static fn(array $d): array => ['steps' => [['text' => 'x', 'find' => ['accept' => [], 'hint' => 'h']]]] + $d];
        yield 'question sans indice' => [static fn(array $d): array => ['steps' => [['text' => 'x', 'find' => ['accept' => ['e2e4'], 'hint' => '']]]] + $d];
        yield 'orientation inconnue' => [static fn(array $d): array => ['orientation' => 'red'] + $d];
        yield 'FEN refusée' => [static fn(array $d): array => ['fen' => 'pas une fen'] + $d];
        yield 'coup non textuel' => [static fn(array $d): array => ['steps' => [['text' => 'x', 'play' => [42]]]] + $d];
    }

    /** @param \Closure(array<string, mixed>): array<string, mixed> $change */
    #[DataProvider('badShapes')]
    public function testRejectsBadShape(\Closure $change): void
    {
        $data = $change(self::data());

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessageMatches('/\ALeçon « [^»]* » : /u');
        Lesson::fromArray($data);
    }
}
