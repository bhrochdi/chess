<?php

declare(strict_types=1);

namespace LeCercle\Shared;

/** Rôle d'un compte (valeurs de `users.role`). */
enum Role: string
{
    case User = 'user';
    /** Modère les comptes (suspension) et les parties, mais ne change aucun rôle et n'accède pas à la sécurité. */
    case Moderator = 'moderator';
    case Admin = 'admin';
}
