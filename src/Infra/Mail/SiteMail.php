<?php

declare(strict_types=1);

namespace LeCercle\Infra\Mail;

use LeCercle\Infra\Pages\SiteUrl;

/**
 * Message du site à un compte, en texte UTF-8, par la fonction mail() de PHP : sur un hébergement mutualisé, le relais
 * est celui de l'hébergeur, sans identifiant à stocker. L'expéditeur est no-reply@ le domaine du site.
 */
final readonly class SiteMail
{
    /** @param (\Closure(string, string, string, string): bool)|null $mail remplace mail() (tests) */
    public function __construct(public SiteUrl $site, private ?\Closure $mail = null) {}

    /** @return bool faux si l'adresse est douteuse ou si le service d'envoi refuse le message */
    public function send(string $to, string $subject, string $body): bool
    {
        // La saisie a déjà été contrôlée à l'inscription ; ce filtre interdit en plus les virgules et chevrons,
        // qui feraient partir le message vers d'autres destinataires.
        if (filter_var($to, FILTER_VALIDATE_EMAIL) === false) {
            return false;
        }
        $host = parse_url($this->site->base, PHP_URL_HOST);
        $from = 'no-reply@' . (\is_string($host) && $host !== '' ? $host : 'le-cercle.space');
        $headers = implode("\r\n", [
            "From: Le Cercle <$from>",
            'MIME-Version: 1.0',
            'Content-Type: text/plain; charset=UTF-8',
            'Content-Transfer-Encoding: 8bit',
        ]);
        $send = $this->mail ?? static function (string $t, string $s, string $b, string $h): bool {
            $sent = @mail($t, $s, $b, $h);
            if (!$sent) {
                // Sans l'adresse : le journal du serveur ne garde pas qui a demandé quoi.
                error_log('Le Cercle : e-mail refusé par le service d’envoi.');
            }

            return $sent;
        };

        return $send($to, '=?UTF-8?B?' . base64_encode($subject) . '?=', $body, $headers);
    }
}
