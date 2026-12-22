<?php

declare(strict_types=1);

namespace LeCercle\Tests\Unit\Puzzle;

use LeCercle\Chess\AttackDetector;
use LeCercle\Chess\MoveGenerator;
use LeCercle\Chess\Position;
use LeCercle\Infra\Puzzle\JsonPuzzleCatalogue;
use LeCercle\Puzzle\MateSolver;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/** Chaque problème du site est jugé par le solveur : position légale, mat annoncé forcé, coup clé unique. */
final class CatalogueIntegrityTest extends TestCase
{
    #[Group('slow')]
    public function testEveryPuzzleHasAForcedMateAndAUniqueKeyMove(): void
    {
        $solver = new MateSolver(new MoveGenerator(new AttackDetector()));
        $all = (new JsonPuzzleCatalogue(\dirname(__DIR__, 3) . '/content/puzzles/catalogue.json'))->all();

        foreach ($all as $puzzle) {
            $position = Position::fromFen($puzzle->fen);
            self::assertSame($puzzle->fen, $position->toFen(), $puzzle->id . ' : FEN canonique');
            self::assertContains($puzzle->mateIn, [1, 2], $puzzle->id);
            self::assertCount(1, $solver->keyMoves($position, $puzzle->mateIn), $puzzle->id . ' : un seul coup clé');
            if ($puzzle->mateIn === 2) {
                self::assertSame([], $solver->keyMoves($position, 1), $puzzle->id . ' : pas de mat en 1');
            }
        }
    }
}
