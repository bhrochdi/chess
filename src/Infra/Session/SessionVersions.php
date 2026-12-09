<?php

declare(strict_types=1);

namespace LeCercle\Infra\Session;

final readonly class SessionVersions
{
    public function __construct(private \PDO $pdo) {}

    public function current(string $id): ?int
    {
        $stmt = $this->pdo->prepare('SELECT session_version FROM users WHERE id = ?');
        $stmt->execute([$id]);
        $version = $stmt->fetchColumn();

        return $version === false ? null : (int) $version;
    }

    public function revoke(string $id): void
    {
        $stmt = $this->pdo->prepare('UPDATE users SET session_version = session_version + 1, last_seen_at = NULL WHERE id = ?');
        $stmt->execute([$id]);
        if ($stmt->rowCount() !== 1) {
            throw new \LeCercle\Shared\NotFoundException('Compte introuvable.');
        }
    }
}
