<?php

declare(strict_types=1);

namespace LeCercle\Infra\Mail;

use LeCercle\Contact\ContactMailer;
use LeCercle\Contact\ContactMessage;
use LeCercle\Infra\Pages\SiteUrl;

/**
 * Message du formulaire de contact, envoyé par mail() comme l'e-mail de confirmation (relais de l'hébergeur,
 * sans identifiant). Il part de no-reply@ le domaine du site vers l'adresse du club ; « Reply-To » porte
 * l'adresse du visiteur, pour lui répondre directement.
 */
final class MailContactSender implements ContactMailer
{
    public const TO = 'contact@le-cercle.space';

    /** @param (\Closure(string, string, string, string): bool)|null $mail remplace mail() (tests) */
    public function __construct(
        private readonly SiteUrl $site,
        private readonly string $to = self::TO,
        private readonly ?\Closure $mail = null,
    ) {}

    public function send(ContactMessage $message): bool
    {
        // Le service a validé l'adresse et le nom ; ce contrôle garde les en-têtes sûrs quel que soit l'appelant.
        if (filter_var($message->email, FILTER_VALIDATE_EMAIL) === false || preg_match('/[\r\n]/', $message->name) === 1) {
            return false;
        }
        $host = parse_url($this->site->base, PHP_URL_HOST);
        $from = 'no-reply@' . (\is_string($host) && $host !== '' ? $host : 'le-cercle.space');

        $subject = self::encode('[Le Cercle] ' . $message->topic->label() . ' — ' . $message->name);
        $body = "Message reçu par le formulaire de contact de {$this->site->base}\n"
            . "\n"
            . "Nom    : {$message->name}\n"
            . "E-mail : {$message->email}\n"
            . 'Sujet  : ' . $message->topic->label() . "\n"
            . 'Date   : ' . $message->sentAt->setTimezone(new \DateTimeZone('UTC'))->format('d/m/Y H:i') . " UTC\n"
            . "\n"
            . $message->text . "\n";
        $headers = implode("\r\n", [
            "From: Le Cercle <$from>",
            'Reply-To: ' . self::encode($message->name) . " <{$message->email}>",
            'MIME-Version: 1.0',
            'Content-Type: text/plain; charset=UTF-8',
            'Content-Transfer-Encoding: 8bit',
        ]);

        $send = $this->mail ?? static fn(string $t, string $s, string $b, string $h): bool => @mail($t, $s, $b, $h);

        return $send($this->to, $subject, $body, $headers);
    }

    private static function encode(string $text): string
    {
        return '=?UTF-8?B?' . base64_encode($text) . '?=';
    }
}
