<?php

declare(strict_types=1);

namespace LeCercle\Infra\Http\Api;

use LeCercle\Infra\Http\ActionRouter;
use LeCercle\Infra\Http\JsonRequest;
use LeCercle\Infra\Http\JsonResponse;
use LeCercle\Puzzle\PuzzleService;
use LeCercle\Shared\ValidationException;

/** Contrat HTTP du problème du jour (api/puzzles.php). */
final class PuzzlesController
{
    public function __construct(private readonly PuzzleService $service) {}

    /**
     * @param array<mixed> $moves
     *
     * @return list<string>
     */
    private static function moves(array $moves): array
    {
        foreach ($moves as $move) {
            if (!\is_string($move) || \strlen($move) > 5) {
                throw new ValidationException('Coup illégal.');
            }
        }

        return array_values($moves);
    }

    public function routes(): ActionRouter
    {
        return new ActionRouter([
            'today' => fn(JsonRequest $r): JsonResponse => JsonResponse::ok(['puzzle' => $this->service->today()]),
            'attempt' => fn(JsonRequest $r): JsonResponse => JsonResponse::ok(
                $this->service->attempt($r->string('day'), self::moves($r->array('moves'))),
            ),
            'solution' => fn(JsonRequest $r): JsonResponse => JsonResponse::ok($this->service->solution($r->string('day'))),
        ]);
    }
}
