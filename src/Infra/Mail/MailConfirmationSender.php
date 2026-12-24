<?php

declare(strict_types=1);

namespace LeCercle\Infra\Mail;

use LeCercle\Infra\Pages\Language;
use LeCercle\User\ConfirmationMailer;

/**
 * E-mail de confirmation d'adresse. Le lien rouvre le site, dans la langue du message, avec le jeton
 * (« /?confirmer=… »), que le navigateur transmet à api/auth.php.
 */
final readonly class MailConfirmationSender implements ConfirmationMailer
{
    public function __construct(private SiteMail $mail) {}

    public function send(string $to, string $pseudo, string $token, string $lang): bool
    {
        if (preg_match('/\A[0-9a-f]{48}\z/', $token) !== 1) {
            return false;
        }

        $language = Language::ofCode($lang);

        return $this->mail->send($to, $language->tx('Confirme ton adresse e-mail · Le Cercle'), implode("\n\n", [
            $language->tx('Bonjour {0},', $pseudo),
            $language->tx('Bienvenue au Cercle ! Pour confirmer ton adresse e-mail et ouvrir les messages privés et les tournois, ouvre ce lien (valable 48 heures) :'),
            $this->mail->site->to($language->app('', ['confirmer' => $token])),
            $language->tx('Si tu n\'as pas créé de compte sur {0}, ignore simplement ce message.', $this->mail->site->base),
        ]) . "\n");
    }
}
