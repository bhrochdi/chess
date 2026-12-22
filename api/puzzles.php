<?php

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use LeCercle\Chess\AttackDetector;
use LeCercle\Chess\MoveGenerator;
use LeCercle\Chess\SanFormatter;
use LeCercle\Infra\Http\ActionRouter;
use LeCercle\Infra\Http\Api\PuzzlesController;
use LeCercle\Infra\Http\HttpKernel;
use LeCercle\Infra\Infrastructure;
use LeCercle\Infra\Puzzle\JsonPuzzleCatalogue;
use LeCercle\Infra\Puzzle\PdoSolveRepository;
use LeCercle\Puzzle\MateSolver;
use LeCercle\Puzzle\PuzzleService;

// Problème du jour : un mat en 2 pour tous, jugé par le serveur ; série de jours résolus pour les comptes inscrits.
HttpKernel::serve(static function (): ActionRouter {
    $infra = Infrastructure::fromGlobals(__DIR__ . '/config.php');
    $moves = new MoveGenerator(new AttackDetector());

    return (new PuzzlesController(new PuzzleService(
        new JsonPuzzleCatalogue(__DIR__ . '/../content/puzzles/catalogue.json'),
        new PdoSolveRepository($infra->pdo()),
        new MateSolver($moves),
        $moves,
        new SanFormatter($moves),
        $infra->access(),
        $infra->clock(),
    )))->routes();
});
