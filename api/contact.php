<?php

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use LeCercle\Contact\ContactService;
use LeCercle\Infra\Http\ActionRouter;
use LeCercle\Infra\Http\Api\ContactController;
use LeCercle\Infra\Http\HttpKernel;
use LeCercle\Infra\Infrastructure;
use LeCercle\Infra\Mail\MailContactSender;
use LeCercle\Infra\Pages\SiteUrl;

// Formulaire de contact : message envoyé par e-mail à contact@le-cercle.space, rien n'est gardé en base.
HttpKernel::serve(static function (): ActionRouter {
    $infra = Infrastructure::fromGlobals(__DIR__ . '/config.php');

    return (new ContactController(
        new ContactService(new MailContactSender(SiteUrl::fromServer($_SERVER)), $infra->throttle(), $infra->clock()),
        // Adresse vue par Apache ; aucun mandataire n'est placé devant l'application.
        \is_string($_SERVER['REMOTE_ADDR'] ?? null) ? $_SERVER['REMOTE_ADDR'] : '',
    ))->routes();
});
