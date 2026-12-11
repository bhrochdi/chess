<?php

declare(strict_types=1);

namespace LeCercle\Infra\Mail;

use LeCercle\Infra\Pages\SiteUrl;
use LeCercle\User\ConfirmationMailer;

/**
 * E-mail de confirmation envoyé par la fonction mail() de PHP : sur l'hébergement mutualisé OVH, le relais
 * est celui de l'hébergeur, sans identifiant à stocker. L'expéditeur est no-reply@ le domaine du site.
 * Le lien rouvre le site avec le jeton (« /?confirmer=… »), que le navigateur transmet à api/auth.php.
 */
final class MailConfirmationSender implements ConfirmationMailer
{
    /** @param (\Closure(string, string, string, string): bool)|null $mail remplace mail() (tests) */
    public function __construct(private readonly SiteUrl $site, private readonly ?\Closure $mail = null) {}

    public function send(string $to, string $pseudo, string $token): bool
    {
        // La saisie a déjà été contrôlée à l'inscription ; ce filtre interdit en plus les virgules et chevrons,
        // qui feraient partir le message vers d'autres destinataires.
        if (filter_var($to, FILTER_VALIDATE_EMAIL) === false || preg_match('/\A[0-9a-f]{48}\z/', $token) !== 1) {
            return false;
        }
        $host = parse_url($this->site->base, PHP_URL_HOST);
        $from = 'no-reply@' . (\is_string($host) && $host !== '' ? $host : 'le-cercle.space');
        $link = $this->site->to('/?confirmer=' . $token);

        $subject = '=?UTF-8?B?' . base64_encode('Confirme ton adresse e-mail · Le Cercle') . '?=';
        $body = "Bonjour $pseudo,\n\n"
            . "Bienvenue au Cercle ! Pour confirmer ton adresse e-mail et ouvrir les messages privés et les tournois, "
            . "ouvre ce lien (valable 48 heures) :\n\n"
            . "$link\n\n"
            . "Si tu n'as pas créé de compte sur {$this->site->base}, ignore simplement ce message.\n";
        $headers = implode("\r\n", [
            "From: Le Cercle <$from>",
            'MIME-Version: 1.0',
            'Content-Type: text/plain; charset=UTF-8',
            'Content-Transfer-Encoding: 8bit',
        ]);

        $send = $this->mail ?? static fn(string $t, string $s, string $b, string $h): bool => @mail($t, $s, $b, $h);

        return $send($to, $subject, $body, $headers);
    }
}
