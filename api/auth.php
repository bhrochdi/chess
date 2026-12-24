<?php

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use LeCercle\Infra\Http\ActionRouter;
use LeCercle\Infra\Http\HttpKernel;
use LeCercle\Infra\Infrastructure;
use LeCercle\Infra\User\UserServices;

// Comptes et session : inscription, connexion, invités, administration des comptes, présence.
HttpKernel::serve(static fn(): ActionRouter => (new UserServices(Infrastructure::fromGlobals(__DIR__ . '/config.php'), $_SERVER))->controller()->routes());
