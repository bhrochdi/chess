<?php

declare(strict_types=1);

namespace LeCercle\Infra\Http\Api;

use LeCercle\Game\GameAnalysisService;
use LeCercle\Infra\Http\ActionRouter;
use LeCercle\Infra\Http\JsonRequest;
use LeCercle\Infra\Http\JsonResponse;

/** Contrat HTTP de l'analyse de partie (api/analysis.php). */
final class AnalysisController
{
    public function __construct(private readonly GameAnalysisService $analysis) {}

    public function routes(): ActionRouter
    {
        return new ActionRouter([
            // Lecture seule : null tant que l'analyse n'a pas été demandée.
            'get' => fn(JsonRequest $r): JsonResponse => JsonResponse::ok(['analysis' => $this->analysis->find($r->string('id'))]),
            // Calcule l'analyse si elle manque (compte connecté, débit limité).
            'run' => fn(JsonRequest $r): JsonResponse => JsonResponse::ok(['analysis' => $this->analysis->analyze($r->string('id'))]),
        ]);
    }
}
