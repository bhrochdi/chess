<?php

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use LeCercle\Academy\AcademyService;
use LeCercle\Academy\AcademyViews;
use LeCercle\Academy\LessonFrames;
use LeCercle\Infra\Academy\JsonLessonLibrary;
use LeCercle\Infra\Academy\PdoProgressRepository;
use LeCercle\Infra\Http\ActionRouter;
use LeCercle\Infra\Http\Api\AcademyController;
use LeCercle\Infra\Http\HttpKernel;
use LeCercle\Infra\Infrastructure;

// Académie : catalogue des leçons, étapes, réponses et progression des comptes inscrits.
HttpKernel::serve(static function (): ActionRouter {
    $infra = Infrastructure::fromGlobals(__DIR__ . '/config.php');
    $frames = LessonFrames::standard();

    return (new AcademyController(new AcademyService(
        new JsonLessonLibrary(__DIR__ . '/../content/academy', $frames),
        new PdoProgressRepository($infra->pdo()),
        $frames,
        new AcademyViews($frames),
        $infra->access(),
        $infra->clock(),
    )))->routes();
});
