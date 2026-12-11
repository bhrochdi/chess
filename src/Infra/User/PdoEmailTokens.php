<?php

declare(strict_types=1);

namespace LeCercle\Infra\User;

use LeCercle\Shared\Clock;
use LeCercle\Shared\Millis;
use LeCercle\User\EmailTokens;

/**
 * Jetons de confirmation d'adresse dans la table `email_confirmations`. Un jeton fait 48 caractères
 * hexadécimaux (192 bits) ; la base ne garde que son empreinte SHA-256, donc une lecture de la base
 * ne permet pas de confirmer une adresse à la place de son propriétaire.
 */
final class PdoEmailTokens implements EmailTokens
{
    public function __construct(private readonly \PDO $pdo, private readonly Clock $clock) {}

    public function issue(string $userId, \DateTimeImmutable $expiresAt): string
    {
        $token = bin2hex(random_bytes(24));
        // Un seul lien valable par compte ; les liens échus des autres comptes sont nettoyés au passage.
        $this->pdo->prepare('DELETE FROM email_confirmations WHERE user_id = ? OR expires_at < ?')
            ->execute([$userId, Millis::of($this->clock->now())]);
        $this->pdo->prepare('INSERT INTO email_confirmations (token_hash, user_id, expires_at) VALUES (?, ?, ?)')
            ->execute([hash('sha256', $token), $userId, Millis::of($expiresAt)]);

        return $token;
    }

    public function consume(string $token, \DateTimeImmutable $now): ?string
    {
        $hash = hash('sha256', $token);
        $stmt = $this->pdo->prepare('SELECT user_id, expires_at FROM email_confirmations WHERE token_hash = ?');
        $stmt->execute([$hash]);
        $row = $stmt->fetch(\PDO::FETCH_ASSOC);
        if ($row === false) {
            return null;
        }
        $this->pdo->prepare('DELETE FROM email_confirmations WHERE token_hash = ?')->execute([$hash]);

        return (int) $row['expires_at'] >= Millis::of($now) ? (string) $row['user_id'] : null;
    }
}
