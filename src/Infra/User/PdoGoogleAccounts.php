<?php

declare(strict_types=1);

namespace LeCercle\Infra\User;

use LeCercle\Infra\Db\UniqueViolation;
use LeCercle\Shared\ConflictException;
use LeCercle\Shared\Millis;
use LeCercle\User\GoogleAccounts;
use LeCercle\User\GoogleIdentity;
use LeCercle\User\GoogleLogin;

/**
 * Tables `google_accounts` et `google_holds`. Le jeton d'attente fait 192 bits et seule son empreinte SHA-256 est en
 * base, comme ceux des e-mails (PdoEmailTokens).
 */
final class PdoGoogleAccounts implements GoogleAccounts
{
    public function __construct(private readonly \PDO $pdo) {}

    public function userIdOf(string $googleId): ?string
    {
        $stmt = $this->pdo->prepare('SELECT user_id FROM google_accounts WHERE google_id = ?');
        $stmt->execute([$googleId]);
        $id = $stmt->fetchColumn();

        return $id === false ? null : (string) $id;
    }

    public function isLinked(string $userId): bool
    {
        $stmt = $this->pdo->prepare('SELECT 1 FROM google_accounts WHERE user_id = ?');
        $stmt->execute([$userId]);

        return $stmt->fetchColumn() !== false;
    }

    public function link(string $userId, string $googleId, \DateTimeImmutable $now): void
    {
        try {
            $this->pdo->prepare('INSERT INTO google_accounts (google_id, user_id, linked_at) VALUES (?, ?, ?)')
                ->execute([$googleId, $userId, Millis::of($now)]);
        } catch (\PDOException $e) {
            // Deux retours de Google simultanés peuvent passer les contrôles du service : la base tranche.
            throw UniqueViolation::any($e) ? new ConflictException(GoogleLogin::OTHER_GOOGLE, 0, $e) : $e;
        }
    }

    public function hold(GoogleIdentity $identity, \DateTimeImmutable $now, \DateTimeImmutable $expiresAt): string
    {
        $token = bin2hex(random_bytes(24));
        // Une seule attente par compte Google ; les attentes échues des autres sont nettoyées au passage.
        $this->pdo->prepare('DELETE FROM google_holds WHERE google_id = ? OR expires_at < ?')->execute([$identity->id, Millis::of($now)]);
        $this->pdo->prepare('INSERT INTO google_holds (token_hash, google_id, email, expires_at) VALUES (?, ?, ?, ?)')
            ->execute([hash('sha256', $token), $identity->id, $identity->email, Millis::of($expiresAt)]);

        return $token;
    }

    public function held(string $token, \DateTimeImmutable $now): ?GoogleIdentity
    {
        $stmt = $this->pdo->prepare('SELECT google_id, email FROM google_holds WHERE token_hash = ? AND expires_at >= ?');
        $stmt->execute([hash('sha256', $token), Millis::of($now)]);
        $row = $stmt->fetch(\PDO::FETCH_ASSOC);

        return $row === false ? null : new GoogleIdentity((string) $row['google_id'], (string) $row['email']);
    }

    public function release(string $token): bool
    {
        $stmt = $this->pdo->prepare('DELETE FROM google_holds WHERE token_hash = ?');
        $stmt->execute([hash('sha256', $token)]);

        return $stmt->rowCount() === 1;
    }
}
