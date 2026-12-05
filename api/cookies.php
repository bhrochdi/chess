<?php

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use LeCercle\Infra\Admin\PdoAudience;
use LeCercle\Infra\Http\ActionRouter;
use LeCercle\Infra\Http\HttpKernel;
use LeCercle\Infra\Http\JsonRequest;
use LeCercle\Infra\Http\JsonResponse;
use LeCercle\Infra\Infrastructure;
use LeCercle\Shared\ForbiddenException;
use LeCercle\Shared\Millis;

// Aucune ouverture de session. Ni identifiant unique, ni pixel, ni service tiers.
HttpKernel::serve(static function (): ActionRouter {
    $choice = match ($_COOKIE['lc_audience'] ?? '') {
        'on' => true, 'off' => false, default => null,
    };
    $options = [
        'path' => '/', 'secure' => Infrastructure::isHttps($_SERVER),
        'httponly' => true, 'samesite' => 'Lax',
    ];

    return new ActionRouter([
        'status' => static fn(): JsonResponse => JsonResponse::ok(['allowed' => $choice]),
        'choose' => static function (JsonRequest $r) use ($options): JsonResponse {
            $allowed = $r->bool('allowed');
            setcookie('lc_audience', $allowed ? 'on' : 'off', $options + ['expires' => time() + 180 * 86400]);
            if (!$allowed) {
                setcookie('lc_visit', '', $options + ['expires' => 1]);
            }

            return JsonResponse::ok(['allowed' => $allowed]);
        },
        'visit' => static function (JsonRequest $r) use ($choice, $options): JsonResponse {
            if ($choice !== true) {
                throw new ForbiddenException('Mesure d’audience désactivée.');
            }
            if (($_COOKIE['lc_visit'] ?? '') === '1') {
                return JsonResponse::ok();
            }
            $infra = Infrastructure::fromGlobals(__DIR__ . '/config.php');
            $now = $infra->clock()->now();
            $address = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
            if ($address !== '' && $infra->throttle()->allow('audience:' . $address, 60, 3_600_000, Millis::of($now))) {
                (new PdoAudience($infra->pdo()))->countVisit($r->string('screen'), $now);
                setcookie('lc_visit', '1', $options + ['expires' => time() + 1800]);
            }

            return JsonResponse::ok();
        },
    ]);
});
