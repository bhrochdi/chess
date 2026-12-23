<?php

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use LeCercle\Chess\Ai\GameAnalyzer;
use LeCercle\Chess\Ai\MateByChecks;
use LeCercle\Chess\Ai\PieceSquareEvaluator;
use LeCercle\Chess\Ai\PositionSearch;
use LeCercle\Game\ChessRules;
use LeCercle\Game\GameAnalysisService;
use LeCercle\Infra\Analysis\PdoAnalysisRepository;
use LeCercle\Infra\Game\PdoGameRepository;
use LeCercle\Infra\Http\ActionRouter;
use LeCercle\Infra\Http\Api\AnalysisController;
use LeCercle\Infra\Http\HttpKernel;
use LeCercle\Infra\Infrastructure;

// Analyse d'une partie terminée : l'ordinateur annote chaque coup (?!, ?, ??) ; calculée à la demande, gardée ensuite.
HttpKernel::serve(static function (): ActionRouter {
    $infra = Infrastructure::fromGlobals(__DIR__ . '/config.php');
    $rules = ChessRules::standard();

    return (new AnalysisController(new GameAnalysisService(
        new PdoGameRepository($infra->pdo(), $rules),
        new PdoAnalysisRepository($infra->pdo()),
        $infra->access(),
        $infra->clock(),
        $infra->throttle(),
        $rules,
        new GameAnalyzer(new PositionSearch($rules->generator(), new PieceSquareEvaluator()), new MateByChecks($rules->generator()), 3),
    )))->routes();
});
