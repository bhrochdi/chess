<?php

declare(strict_types=1);

namespace LeCercle\Infra\User;

use LeCercle\Shared\Clock;
use LeCercle\Shared\Millis;
use LeCercle\User\EmailTokens;

/**
 * Jetons envoyés par e-mail, une table par usage. Un jeton fait 48 caractères hexadécimaux (192 bits) ; la base ne
 * garde que son empreinte SHA-256, donc une lecture de la base ne permet ni de confirmer une adresse ni de changer
 * un mot de passe à la place de son propriétaire.
 */
final class PdoEmailTokens implements EmailTokens
{
    public const CONFIRMATIONS = 'email_confirmations';
    public const PASSWORD_RESETS = 'password_resets';

    /** @param self::CONFIRMATIONS|self::PASSWORD_RESETS $table */
    public function __construct(
        private readonly \PDO $pdo,
        private readonly Clock $clock,
        private readonly string $table = self::CONFIRMATIONS,
    ) {}

    public function issue(string $userId, \DateTimeImmutable $expiresAt): string
    {
        $token = bin2hex(random_bytes(24));
        // Un seul lien valable par compte ; les liens échus des autres comptes sont nettoyés au passage.
        $this->pdo->prepare("DELETE FROM {$this->table} WHERE user_id = ? OR expires_at < ?")
            ->execute([$userId, Millis::of($this->clock->now())]);
        $this->pdo->prepare("INSERT INTO {$this->table} (token_hash, user_id, expires_at) VALUES (?, ?, ?)")
            ->execute([hash('sha256', $token), $userId, Millis::of($expiresAt)]);

        return $token;
    }

    public function consume(string $token, \DateTimeImmutable $now): ?string
    {
        $hash = hash('sha256', $token);
        $stmt = $this->pdo->prepare("SELECT user_id, expires_at FROM {$this->table} WHERE token_hash = ?");
        $stmt->execute([$hash]);
        $row = $stmt->fetch(\PDO::FETCH_ASSOC);
        if ($row === false) {
            return null;
        }
        $delete = $this->pdo->prepare("DELETE FROM {$this->table} WHERE token_hash = ?");
        $delete->execute([$hash]);

        // Deux requêtes simultanées peuvent lire le même jeton : seule celle qui l'efface s'en sert.
        return $delete->rowCount() === 1 && (int) $row['expires_at'] >= Millis::of($now) ? (string) $row['user_id'] : null;
    }
}
