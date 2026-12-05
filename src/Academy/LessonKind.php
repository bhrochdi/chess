<?php

declare(strict_types=1);

namespace LeCercle\Academy;

/** Genre d'une leçon : cours, partie de maître commentée ou piège expliqué. */
enum LessonKind: string
{
    case Cours = 'cours';
    case Partie = 'partie';
    case Piege = 'piege';
}
