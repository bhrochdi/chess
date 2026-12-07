<?php

declare(strict_types=1);

namespace LeCercle\Academy;

/** Une leçon en brouillon n'est visible que des administrateurs ; publiée, elle est dans l'Académie. */
enum LessonStatus: string
{
    case Draft = 'draft';
    case Published = 'published';
}
