<?php

declare(strict_types=1);

namespace LeCercle\Contact;

use LeCercle\Shared\Clock;
use LeCercle\Shared\Millis;
use LeCercle\Shared\Throttle;
use LeCercle\Shared\TooManyRequestsException;
use LeCercle\Shared\ValidationException;

/**
 * Formulaire de contact : ouvert à tous, compte ou non. Le message est validé ici, limité en débit par adresse
 * du client et pour tout le site, puis remis au service d'envoi ; rien n'est gardé en base.
 */
final class ContactService
{
    public const NAME_MIN = 2;
    public const NAME_MAX = 80;
    public const EMAIL_MAX = 160;
    public const TEXT_MIN = 10;
    public const TEXT_MAX = 5000;

    /** Envois par adresse du client et par heure. */
    public const MAX_PER_ADDRESS = 5;
    /** Envois pour tout le site et par heure : borne la boîte de réception face à des envois venus de partout. */
    public const MAX_PER_SITE = 60;
    public const WINDOW_MS = 3_600_000;

    public const INVALID_NAME = 'Indique ton nom ou ton pseudo (2 à 80 caractères).';
    public const INVALID_EMAIL = 'Adresse e-mail invalide.';
    public const INVALID_TOPIC = 'Choisis un sujet.';
    public const INVALID_TEXT = 'Ton message doit compter de 10 à 5000 caractères.';
    public const TOO_MANY = 'Trop de messages envoyés depuis cette connexion. Réessaie dans une heure.';
    public const SITE_BUSY = 'Le formulaire reçoit trop de messages en ce moment. Réessaie plus tard.';

    public function __construct(
        private readonly ContactMailer $mailer,
        private readonly Throttle $throttle,
        private readonly Clock $clock,
    ) {}

    /**
     * Envoie le message. $trap est le champ piège, invisible pour un humain : rempli, la réponse est la même
     * qu'un envoi réussi, sans rien envoyer ni compter.
     *
     * @return array{sent: bool} faux si le service d'envoi a refusé le message
     */
    public function send(string $name, string $email, string $topic, string $text, string $address = '', string $trap = ''): array
    {
        if (trim($trap) !== '') {
            return ['sent' => true];
        }
        $message = $this->validate($name, $email, $topic, $text);

        $now = Millis::of($this->clock->now());
        if ($address !== '' && !$this->throttle->allow('contact:' . $address, self::MAX_PER_ADDRESS, self::WINDOW_MS, $now)) {
            throw new TooManyRequestsException(self::TOO_MANY);
        }
        if (!$this->throttle->allow('contact:site', self::MAX_PER_SITE, self::WINDOW_MS, $now)) {
            throw new TooManyRequestsException(self::SITE_BUSY);
        }

        return ['sent' => $this->mailer->send($message)];
    }

    private function validate(string $name, string $email, string $topic, string $text): ContactMessage
    {
        // Le nom finit dans un en-tête : une seule ligne, sans caractère de contrôle.
        $name = trim((string) preg_replace('/[\p{Cc}\s]+/u', ' ', $name));
        $length = mb_strlen($name);
        if (preg_match('//u', $name) !== 1 || $length < self::NAME_MIN || $length > self::NAME_MAX) {
            throw new ValidationException(self::INVALID_NAME);
        }

        // filter_var refuse déjà retours à la ligne, virgules et chevrons, qui ouvriraient d'autres destinataires.
        $email = trim($email);
        if (\strlen($email) > self::EMAIL_MAX || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            throw new ValidationException(self::INVALID_EMAIL);
        }

        $kind = ContactTopic::tryFrom($topic) ?? throw new ValidationException(self::INVALID_TOPIC);

        // Fins de ligne unifiées ; les autres caractères de contrôle (hors tabulation) sont retirés.
        $text = str_replace(["\r\n", "\r"], "\n", $text);
        $text = trim((string) preg_replace('/[^\P{Cc}\n\t]/u', '', $text));
        $length = mb_strlen($text);
        if (preg_match('//u', $text) !== 1 || $length < self::TEXT_MIN || $length > self::TEXT_MAX) {
            throw new ValidationException(self::INVALID_TEXT);
        }

        return new ContactMessage($name, $email, $kind, $text, $this->clock->now());
    }
}
