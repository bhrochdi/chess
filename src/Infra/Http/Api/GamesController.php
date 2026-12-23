<?php

declare(strict_types=1);

namespace LeCercle\Infra\Http\Api;

use LeCercle\Game\GameService;
use LeCercle\Infra\Http\ActionRouter;
use LeCercle\Infra\Http\JsonRequest;
use LeCercle\Infra\Http\JsonResponse;

/** Contrat HTTP des parties (api/games.php). */
final class GamesController
{
    public function __construct(private readonly GameService $games) {}

    public function routes(): ActionRouter
    {
        return new ActionRouter([
            'create' => fn(JsonRequest $r): JsonResponse => $this->game($this->games->create(
                $r->string('mode'),
                $r->optionalString('level'),
                $r->optionalArray('tc'),
                $r->optionalString('color'),
                $r->optionalString('variant'),
            )),
            'join' => fn(JsonRequest $r): JsonResponse => $this->game($this->games->join($r->string('id'))),
            'rematch' => fn(JsonRequest $r): JsonResponse => $this->game($this->games->rematch($r->string('id'))),
            'cancel' => function (JsonRequest $r): JsonResponse {
                $this->games->cancel($r->string('id'));

                return JsonResponse::ok();
            },
            'get' => function (JsonRequest $r): JsonResponse {
                $known = $r->optionalString('known');
                $view = $known === null ? $this->games->get($r->string('id')) : $this->games->getIfChanged($r->string('id'), $known);

                return $view === null ? JsonResponse::unchanged() : $this->game($view);
            },
            'move' => fn(JsonRequest $r): JsonResponse => $this->game(
                $this->games->move($r->string('id'), $r->string('uci'), $r->int('ply')),
            ),
            'resign' => fn(JsonRequest $r): JsonResponse => $this->game($this->games->resign($r->string('id'))),
            'offerDraw' => fn(JsonRequest $r): JsonResponse => $this->game($this->games->offerDraw($r->string('id'))),
            'acceptDraw' => fn(JsonRequest $r): JsonResponse => $this->game($this->games->acceptDraw($r->string('id'))),
            'undo' => fn(JsonRequest $r): JsonResponse => $this->game($this->games->undo($r->string('id'))),
            'list' => fn(): JsonResponse => JsonResponse::ok(['games' => $this->games->lobby()]),
            'mine' => fn(): JsonResponse => JsonResponse::ok(['games' => $this->games->mine()]),
            'history' => fn(JsonRequest $r): JsonResponse => JsonResponse::ok($this->games->history($r->optionalInt('offset') ?? 0)),
            'playerHistory' => fn(JsonRequest $r): JsonResponse => JsonResponse::ok(['games' => $this->games->playerHistory($r->string('id'))]),
            'replay' => fn(JsonRequest $r): JsonResponse => JsonResponse::ok(['replay' => $this->games->replay($r->string('id'))]),
            'pgn' => fn(JsonRequest $r): JsonResponse => JsonResponse::ok($this->games->pgn($r->string('id'))),
            'adminList' => fn(): JsonResponse => JsonResponse::ok(['games' => $this->games->adminList()]),
            'adminClose' => fn(JsonRequest $r): JsonResponse => $this->game(
                $this->games->adminClose($r->string('id'), $r->optionalString('result')),
            ),
            'adminDelete' => function (JsonRequest $r): JsonResponse {
                $this->games->adminDelete($r->string('id'));

                return JsonResponse::ok();
            },
            'purge' => fn(): JsonResponse => JsonResponse::ok(['deleted' => $this->games->purgeFinished()]),
        ]);
    }

    /** @param array<string, mixed> $view */
    private function game(array $view): JsonResponse
    {
        return JsonResponse::ok(['game' => $view]);
    }
}
