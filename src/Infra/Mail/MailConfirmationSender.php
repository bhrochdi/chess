<?php

declare(strict_types=1);

namespace LeCercle\Infra\Mail;

use LeCercle\User\ConfirmationMailer;

/**
 * E-mail de confirmation d'adresse. Le lien rouvre le site avec le jeton (« /?confirmer=… »), que le navigateur
 * transmet à api/auth.php.
 */
final readonly class MailConfirmationSender implements ConfirmationMailer
{
    public function __construct(private SiteMail $mail) {}

    public function send(string $to, string $pseudo, string $token): bool
    {
        if (preg_match('/\A[0-9a-f]{48}\z/', $token) !== 1) {
            return false;
        }

        return $this->mail->send($to, 'Confirme ton adresse e-mail · Le Cercle', "Bonjour $pseudo,\n\n"
            . "Bienvenue au Cercle ! Pour confirmer ton adresse e-mail et ouvrir les messages privés et les tournois, "
            . "ouvre ce lien (valable 48 heures) :\n\n"
            . $this->mail->site->to('/?confirmer=' . $token) . "\n\n"
            . "Si tu n'as pas créé de compte sur {$this->mail->site->base}, ignore simplement ce message.\n");
    }
}
