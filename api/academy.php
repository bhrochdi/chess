<?php

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use LeCercle\Academy\AcademyService;
use LeCercle\Academy\AcademyViews;
use LeCercle\Academy\LessonCheck;
use LeCercle\Academy\LessonEditor;
use LeCercle\Academy\LessonForm;
use LeCercle\Academy\LessonFrames;
use LeCercle\Infra\Academy\PdoLessons;
use LeCercle\Infra\Academy\PdoProgressRepository;
use LeCercle\Infra\Http\ActionRouter;
use LeCercle\Infra\Http\Api\AcademyController;
use LeCercle\Infra\Http\HttpKernel;
use LeCercle\Infra\Infrastructure;

// Académie : catalogue des leçons, étapes, réponses et progression des comptes inscrits ;
// écriture des leçons par les administrateurs.
HttpKernel::serve(static function (): ActionRouter {
    $infra = Infrastructure::fromGlobals(__DIR__ . '/config.php');
    $frames = LessonFrames::standard();
    $lessons = new PdoLessons($infra->pdo());

    return (new AcademyController(
        new AcademyService(
            $lessons,
            new PdoProgressRepository($infra->pdo()),
            $frames,
            new AcademyViews($frames),
            $infra->access(),
            $infra->clock(),
        ),
        new LessonEditor(
            $lessons,
            LessonForm::standard(),
            LessonCheck::standard(),
            $frames,
            $infra->access(),
            $infra->adminJournal(),
            $infra->clock(),
            $infra->transactions(),
        ),
    ))->routes();
});
