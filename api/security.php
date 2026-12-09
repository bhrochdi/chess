<?php

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use LeCercle\Admin\SecurityService;
use LeCercle\Infra\Admin\PdoSecurityStore;
use LeCercle\Infra\Http\ActionRouter;
use LeCercle\Infra\Http\HttpKernel;
use LeCercle\Infra\Http\JsonRequest;
use LeCercle\Infra\Http\JsonResponse;
use LeCercle\Infra\Infrastructure;
use LeCercle\Infra\Session\SessionVersions;
use LeCercle\Shared\ForbiddenException;

HttpKernel::serve(static function (): ActionRouter {
    $infra = Infrastructure::fromGlobals(__DIR__ . '/config.php');
    $security = new SecurityService(
        $infra->access(),
        $infra->members(),
        $infra->clock(),
        $infra->adminJournal(),
        $infra->transactions(),
        new PdoSecurityStore($infra->pdo()),
        (string) ($_SERVER['REMOTE_ADDR'] ?? ''),
    );

    return new ActionRouter([
        'logoutAll' => static function () use ($infra): JsonResponse {
            $member = $infra->access()->member();
            if ($member->guest) {
                throw new ForbiddenException('Réservé aux comptes inscrits.');
            }
            (new SessionVersions($infra->pdo()))->revoke($member->id);
            $infra->session()->logOut();

            return JsonResponse::ok();
        },
        'dashboard' => fn(): JsonResponse => JsonResponse::ok($security->dashboard()),
        'block' => static function (JsonRequest $r) use ($security): JsonResponse {
            $security->changeBlock($r->string('source'), $r->bool('blocked'));

            return JsonResponse::ok();
        },
        'revoke' => static function (JsonRequest $r) use ($security): JsonResponse {
            $security->revoke($r->string('targetId'));

            return JsonResponse::ok();
        },
    ]);
});
