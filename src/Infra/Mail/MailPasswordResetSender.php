<?php

declare(strict_types=1);

namespace LeCercle\Infra\Mail;

use LeCercle\User\PasswordResetMailer;

/**
 * E-mail « mot de passe oublié ». Le jeton est dans le fragment de l'adresse (« /#/mot-de-passe/… ») : le navigateur
 * ne l'envoie ni au serveur ni à un autre site, il ne figure donc dans aucun journal d'accès.
 */
final readonly class MailPasswordResetSender implements PasswordResetMailer
{
    public function __construct(private SiteMail $mail) {}

    public function send(string $to, string $pseudo, string $token): bool
    {
        if (preg_match('/\A[0-9a-f]{48}\z/', $token) !== 1) {
            return false;
        }

        return $this->mail->send($to, 'Choisis un nouveau mot de passe · Le Cercle', "Bonjour $pseudo,\n\n"
            . "Pour choisir un nouveau mot de passe, ouvre ce lien (valable une heure, une seule fois) :\n\n"
            . $this->mail->site->to('/#/mot-de-passe/' . $token) . "\n\n"
            . "Si tu n'as rien demandé, ignore ce message : ton mot de passe ne change pas.\n");
    }
}
