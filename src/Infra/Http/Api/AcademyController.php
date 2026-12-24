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
            'catalogue' => fn(JsonRequest $r): JsonResponse => JsonResponse::ok(['lessons' => $this->in($r)->catalogue()]),
            'summary' => fn(JsonRequest $r): JsonResponse => JsonResponse::ok(['summary' => $this->in($r)->summary()]),
            'open' => fn(JsonRequest $r): JsonResponse => JsonResponse::ok(['step' => $this->in($r)->open($r->string('lessonId'))]),
            'restart' => fn(JsonRequest $r): JsonResponse => JsonResponse::ok(['step' => $this->in($r)->restart($r->string('lessonId'))]),
            'step' => fn(JsonRequest $r): JsonResponse => JsonResponse::ok([
                'step' => $this->in($r)->step($r->string('lessonId'), $r->int('index')),
            ]),
            'advance' => fn(JsonRequest $r): JsonResponse => JsonResponse::ok([
                'step' => $this->in($r)->advance($r->string('lessonId'), $r->int('index')),
            ]),
            'hint' => fn(JsonRequest $r): JsonResponse => JsonResponse::ok($this->in($r)->hint($r->string('lessonId'), $r->int('index'))),
            'solution' => fn(JsonRequest $r): JsonResponse => JsonResponse::ok([
                'step' => $this->in($r)->solution($r->string('lessonId'), $r->int('index')),
            ]),
            'answer' => fn(JsonRequest $r): JsonResponse => JsonResponse::ok(
                $this->in($r)->answer($r->string('lessonId'), $r->int('index'), $r->string('uci')),
            ),
            // Administration des leçons, toujours en français.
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

    /** Le service dans la langue de la page, qu'elle annonce par `lang` ; en français sans elle. */
    private function in(JsonRequest $r): AcademyService
    {
        return $this->service->in($r->optionalString('lang') ?? '');
    }
}
