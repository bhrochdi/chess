<?php

declare(strict_types=1);

namespace LeCercle\Shared;

/** Même fenêtre et même clé pour la limitation et le tableau de sécurité. */
final class LoginPolicy
{
    public const MAX_PER_ADDRESS = 20;
    public const WINDOW_MS = 900_000;

    /** Clé d'un compte (son identifiant), ou d'une saisie qui n'en désigne aucun. */
    public static function accountKey(string $id): string
    {
        return 'id:' . hash('sha256', $id);
    }

    public static function addressKey(string $address): string
    {
        return 'ip:' . hash('sha256', $address);
    }
}
