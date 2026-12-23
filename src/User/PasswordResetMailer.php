<?php

declare(strict_types=1);

namespace LeCercle\User;

/** Port d'envoi de l'e-mail « mot de passe oublié ». */
interface PasswordResetMailer
{
    /**
     * Envoie le lien de réinitialisation construit avec ce jeton.
     *
     * @return bool faux si le message n'a pas pu être remis au service d'envoi
     */
    public function send(string $to, string $pseudo, string $token): bool;
}
