<?php

declare(strict_types=1);

namespace LeCercle\Infra\Http\Api;

use LeCercle\Academy\AcademyService;
use LeCercle\Academy\LessonEditor;
use LeCercle\Infra\Http\ActionRouter;
use LeCercle\Infra\Http\JsonRequest;
use LeCercle\Infra\Http\JsonResponse;

/** Contrat HTTP de l'Académie (api/academy.php). */
final class AcademyController
{
    public function __construct(private readonly AcademyService $service, private readonly LessonEditor $editor) {}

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
            // Administration des leçons.
            'adminList' => fn(JsonRequest $r): JsonResponse => JsonResponse::ok(['lessons' => $this->editor->list()]),
            'adminGet' => fn(JsonRequest $r): JsonResponse => JsonResponse::ok(['lesson' => $this->editor->get($r->string('lessonId'))]),
            'preview' => fn(JsonRequest $r): JsonResponse => JsonResponse::ok(['preview' => $this->editor->preview($r->array('lesson'))]),
            'create' => fn(JsonRequest $r): JsonResponse => JsonResponse::ok($this->editor->create($r->array('lesson'))),
            'update' => fn(JsonRequest $r): JsonResponse => JsonResponse::ok(
                $this->editor->update($r->string('lessonId'), $r->array('lesson')),
            ),
            'setStatus' => fn(JsonRequest $r): JsonResponse => JsonResponse::ok([
                'lesson' => $this->editor->setStatus($r->string('lessonId'), $r->string('status')),
            ]),
            'move' => fn(JsonRequest $r): JsonResponse => JsonResponse::ok([
                'lessons' => $this->editor->move($r->string('lessonId'), $r->string('direction')),
            ]),
            'delete' => function (JsonRequest $r): JsonResponse {
                $this->editor->delete($r->string('lessonId'));

                return JsonResponse::ok([]);
            },
        ]);
    }
}
