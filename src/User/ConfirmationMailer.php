<?php

declare(strict_types=1);

namespace LeCercle\User;

/** Port d'envoi de l'e-mail de confirmation d'adresse. */
interface ConfirmationMailer
{
    /**
     * Envoie le lien de confirmation construit avec ce jeton.
     *
     * @return bool faux si le message n'a pas pu être remis au service d'envoi
     */
    public function send(string $to, string $pseudo, string $token): bool;
}
