<?php

declare(strict_types=1);

namespace LeCercle\Tests\Support;

use LeCercle\User\ConfirmationMailer;
use LeCercle\User\PasswordResetMailer;

/** Double de test (confirmation et mot de passe oublié) : garde les messages « envoyés » ; $deliver à faux simule un service d'envoi qui refuse. */
final class RecordingConfirmationMailer implements ConfirmationMailer, PasswordResetMailer
{
    /** @var list<array{to: string, pseudo: string, token: string, lang: string}> */
    public array $sent = [];

    public bool $deliver = true;

    public function send(string $to, string $pseudo, string $token, string $lang): bool
    {
        $this->sent[] = ['to' => $to, 'pseudo' => $pseudo, 'token' => $token, 'lang' => $lang];

        return $this->deliver;
    }

    public function lastToken(): string
    {
        return $this->sent[\count($this->sent) - 1]['token'] ?? throw new \LogicException('Aucun e-mail envoyé.');
    }
}
