<?php

declare(strict_types=1);

namespace LeCercle\Infra\Admin;

use LeCercle\Admin\SecurityStore;
use LeCercle\Infra\Session\SessionVersions;
use LeCercle\Infra\User\PdoLoginAttempts;
use LeCercle\Shared\ConflictException;
use LeCercle\Shared\LoginPolicy;

final readonly class PdoSecurityStore implements SecurityStore
{
    public function __construct(private \PDO $pdo) {}

    public function totals(int $now): array
    {
        // Un échec donne deux clés (adresse et identifiant). Ne compter que la première.
        $stmt = $this->pdo->prepare("SELECT COUNT(*) AS failures, COUNT(DISTINCT attempt_key) AS sources,
            SUM(CASE WHEN attempted_at > ? THEN 1 ELSE 0 END) AS recent
            FROM login_attempts WHERE attempt_key LIKE 'ip:%' AND attempted_at > ?");
        $stmt->execute([$now - LoginPolicy::WINDOW_MS, $now - PdoLoginAttempts::KEEP_MS]);
        $row = $stmt->fetch();

        return ['failures' => (int) $row['failures'], 'recent' => (int) $row['recent'], 'distinctSources' => (int) $row['sources']];
    }

    public function sources(int $now): array
    {
        // Le plafond des sources récentes ne doit jamais masquer un blocage à lever.
        $stmt = $this->pdo->prepare("SELECT attempt_key, COUNT(*) AS failures, MAX(attempted_at) AS last_at,
            SUM(CASE WHEN attempted_at > ? THEN 1 ELSE 0 END) AS recent
            FROM login_attempts WHERE attempt_key LIKE 'ip:%' AND attempted_at > ?
            GROUP BY attempt_key ORDER BY recent DESC, failures DESC, last_at DESC, attempt_key LIMIT 30");
        $stmt->execute([$now - LoginPolicy::WINDOW_MS, $now - PdoLoginAttempts::KEEP_MS]);
        $rows = [];
        foreach ($stmt as $row) {
            $key = (string) $row['attempt_key'];
            $rows[$key] = ['key' => $key, 'failures' => (int) $row['failures'], 'recent' => (int) $row['recent'],
                'lastAt' => (int) $row['last_at'], 'until' => null];
        }
        $active = $this->pdo->prepare('SELECT b.attempt_key, b.expires_at, COUNT(a.attempted_at) AS failures,
            MAX(a.attempted_at) AS last_at, SUM(CASE WHEN a.attempted_at > ? THEN 1 ELSE 0 END) AS recent
            FROM security_blocks b LEFT JOIN login_attempts a ON a.attempt_key = b.attempt_key AND a.attempted_at > ?
            WHERE b.expires_at > ? GROUP BY b.attempt_key, b.expires_at ORDER BY b.expires_at');
        $active->execute([$now - LoginPolicy::WINDOW_MS, $now - PdoLoginAttempts::KEEP_MS, $now]);
        $blocks = [];
        foreach ($active as $row) {
            $key = (string) $row['attempt_key'];
            $blocks[$key] = ['key' => $key, 'failures' => (int) $row['failures'], 'recent' => (int) $row['recent'],
                'lastAt' => $row['last_at'] === null ? null : (int) $row['last_at'], 'until' => (int) $row['expires_at']];
        }

        return array_values($blocks + $rows);
    }

    public function block(string $key, int $now, int $until): void
    {
        $this->pdo->prepare('DELETE FROM security_blocks WHERE expires_at <= ?')->execute([$now]);
        try {
            $this->pdo->prepare('INSERT INTO security_blocks (attempt_key, expires_at) VALUES (?, ?)')->execute([$key, $until]);
        } catch (\PDOException $e) {
            if ($e->getCode() === '23000') {
                throw new ConflictException('Source déjà bloquée.');
            }
            throw $e;
        }
    }

    public function unblock(string $key, int $now): void
    {
        $stmt = $this->pdo->prepare('DELETE FROM security_blocks WHERE attempt_key = ? AND expires_at > ?');
        $stmt->execute([$key, $now]);
        if ($stmt->rowCount() !== 1) {
            throw new ConflictException('Aucun blocage actif.');
        }
    }

    public function revoke(string $id): void
    {
        (new SessionVersions($this->pdo))->revoke($id);
    }

    public function audience(\DateTimeImmutable $now): array
    {
        $stmt = $this->pdo->prepare('SELECT screen, SUM(visits) AS visits FROM audience_daily WHERE visit_day >= ? GROUP BY screen');
        $stmt->execute([$now->modify('-6 days')->format('Y-m-d')]);
        $counts = ['mobile' => 0, 'tablet' => 0, 'desktop' => 0];
        foreach ($stmt as $row) {
            $counts[(string) $row['screen']] = (int) $row['visits'];
        }

        return $counts;
    }
}
