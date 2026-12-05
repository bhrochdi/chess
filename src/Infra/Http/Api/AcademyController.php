<?php

declare(strict_types=1);

namespace LeCercle\Infra\Http\Api;

use LeCercle\Academy\AcademyService;
use LeCercle\Infra\Http\ActionRouter;
use LeCercle\Infra\Http\JsonRequest;
use LeCercle\Infra\Http\JsonResponse;

/** Contrat HTTP de l'Académie (api/academy.php). */
final class AcademyController
{
    public function __construct(private readonly AcademyService $service) {}

    public function routes(): ActionRouter
    {
        return new ActionRouter([
            'catalogue' => fn(JsonRequest $r): JsonResponse => JsonResponse::ok(['lessons' => $this->service->catalogue()]),
            'summary' => fn(JsonRequest $r): JsonResponse => JsonResponse::ok(['summary' => $this->service->summary()]),
            'open' => fn(JsonRequest $r): JsonResponse => JsonResponse::ok(['step' => $this->service->open($r->string('lessonId'))]),
            'restart' => fn(JsonRequest $r): JsonResponse => JsonResponse::ok(['step' => $this->service->restart($r->string('lessonId'))]),
            'step' => fn(JsonRequest $r): JsonResponse => JsonResponse::ok([
                'step' => $this->service->step($r->string('lessonId'), $r->int('index')),
            ]),
            'advance' => fn(JsonRequest $r): JsonResponse => JsonResponse::ok([
                'step' => $this->service->advance($r->string('lessonId'), $r->int('index')),
            ]),
            'hint' => fn(JsonRequest $r): JsonResponse => JsonResponse::ok($this->service->hint($r->string('lessonId'), $r->int('index'))),
            'solution' => fn(JsonRequest $r): JsonResponse => JsonResponse::ok([
                'step' => $this->service->solution($r->string('lessonId'), $r->int('index')),
            ]),
            'answer' => fn(JsonRequest $r): JsonResponse => JsonResponse::ok(
                $this->service->answer($r->string('lessonId'), $r->int('index'), $r->string('uci')),
            ),
        ]);
    }
}
