<?php

declare(strict_types=1);

namespace LeCercle\Tests\Support;

use LeCercle\User\ConfirmationMailer;

/** Double de test : garde les messages « envoyés » ; $deliver à faux simule un service d'envoi qui refuse. */
final class RecordingConfirmationMailer implements ConfirmationMailer
{
    /** @var list<array{to: string, pseudo: string, token: string}> */
    public array $sent = [];

    public bool $deliver = true;

    public function send(string $to, string $pseudo, string $token): bool
    {
        $this->sent[] = ['to' => $to, 'pseudo' => $pseudo, 'token' => $token];

        return $this->deliver;
    }

    public function lastToken(): string
    {
        return $this->sent[\count($this->sent) - 1]['token'] ?? throw new \LogicException('Aucun e-mail envoyé.');
    }
}
