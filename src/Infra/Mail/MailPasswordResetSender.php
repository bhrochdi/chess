<?php

declare(strict_types=1);

namespace LeCercle\Infra\Mail;

use LeCercle\Infra\Pages\Language;
use LeCercle\User\PasswordResetMailer;

/**
 * E-mail « mot de passe oublié ». Le jeton est dans le fragment de l'adresse (« /#/mot-de-passe/… ») : le navigateur
 * ne l'envoie ni au serveur ni à un autre site, il ne figure donc dans aucun journal d'accès.
 */
final readonly class MailPasswordResetSender implements PasswordResetMailer
{
    public function __construct(private SiteMail $mail) {}

    public function send(string $to, string $pseudo, string $token, string $lang): bool
    {
        if (preg_match('/\A[0-9a-f]{48}\z/', $token) !== 1) {
            return false;
        }

        $language = Language::ofCode($lang);

        return $this->mail->send($to, $language->tx('Choisis un nouveau mot de passe · Le Cercle'), implode("\n\n", [
            $language->tx('Bonjour {0},', $pseudo),
            $language->tx('Pour choisir un nouveau mot de passe, ouvre ce lien (valable une heure, une seule fois) :'),
            $this->mail->site->to($language->app('#/mot-de-passe/' . $token)),
            $language->tx('Si tu n\'as rien demandé, ignore ce message : ton mot de passe ne change pas.'),
        ]) . "\n");
    }
}
