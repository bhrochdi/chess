<?php

declare(strict_types=1);

namespace LeCercle\Infra\User;

use LeCercle\Infra\Db\Driver;
use LeCercle\Infra\Db\SqlTime;
use LeCercle\Infra\Db\UniqueViolation;
use LeCercle\Shared\ConflictException;
use LeCercle\Shared\Millis;
use LeCercle\Shared\Role;
use LeCercle\User\Provider;
use LeCercle\User\RatingPoint;
use LeCercle\User\User;
use LeCercle\User\UserRepository;

/** Comptes stockés dans la table `users`. */
final class PdoUserRepository implements UserRepository
{
    private const SELECT = 'SELECT id, pseudo, email, provider, role, pass_hash, banned, created_at, last_seen_at, email_confirmed_at, rating, bio, avatar_url FROM users';

    public function __construct(private readonly \PDO $pdo) {}

    public function nextId(): string
    {
        return 'u' . bin2hex(random_bytes(6));
    }

    public function add(User $user): void
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO users (id, pseudo, email, provider, role, pass_hash, banned, created_at, last_seen_at, email_confirmed_at, rating, bio, avatar_url)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
        );
        try {
            $stmt->execute([
                $user->id,
                $user->pseudo,
                $user->email,
                $user->provider->value,
                $user->role->value,
                $user->passwordHash,
                $user->suspended ? 1 : 0,
                Millis::of($user->createdAt),
                $user->lastSeenAt === null ? null : SqlTime::format($user->lastSeenAt),
                $user->emailConfirmedAt === null ? null : SqlTime::format($user->emailConfirmedAt),
                $user->rating,
                $user->bio,
                $user->avatarUrl,
            ]);
        } catch (\PDOException $e) {
            // Deux inscriptions simultanées peuvent passer les contrôles du service : la base tranche.
            throw match (true) {
                UniqueViolation::of($e, 'uniq_pseudo', 'users.pseudo') => new ConflictException('Ce pseudo est déjà pris.', 0, $e),
                UniqueViolation::of($e, 'uniq_email', 'users.email') => new ConflictException('Un compte existe déjà avec cet e-mail.', 0, $e),
                // MySQL : deux premières inscriptions simultanées se verrouillent mutuellement
                // (countRegistered() FOR UPDATE). SQLite les fait attendre l'une l'autre.
                ($e->errorInfo[1] ?? null) === 1213 => new ConflictException('Inscription simultanée, réessaie.', 0, $e),
                default => $e,
            };
        }
    }

    public function save(User $user): void
    {
        $stmt = $this->pdo->prepare(
            // Une ancienne session ne doit ni hériter d'un nouveau rôle, ni survivre à une suspension.
            'UPDATE users SET session_version = session_version + CASE WHEN role <> ? OR banned <> ? THEN 1 ELSE 0 END,
                pseudo = ?, email = ?, role = ?, pass_hash = ?, banned = ?, email_confirmed_at = ?, rating = ?, bio = ?, avatar_url = ? WHERE id = ?',
        );
        $stmt->execute([
            $user->role->value,
            $user->suspended ? 1 : 0,
            $user->pseudo,
            $user->email,
            $user->role->value,
            $user->passwordHash,
            $user->suspended ? 1 : 0,
            $user->emailConfirmedAt === null ? null : SqlTime::format($user->emailConfirmedAt),
            $user->rating,
            $user->bio,
            $user->avatarUrl,
            $user->id,
        ]);
    }

    public function changePassword(string $id, string $hash): void
    {
        $this->pdo->prepare('UPDATE users SET pass_hash = ?, session_version = session_version + 1 WHERE id = ?')->execute([$hash, $id]);
    }

    public function topByRating(int $limit): array
    {
        return $this->fetch(" WHERE provider <> 'guest' ORDER BY rating DESC, pseudo LIMIT " . max(0, $limit), []);
    }

    public function updateRatings(string $whiteId, int $whiteRating, string $blackId, int $blackRating): void
    {
        $stmt = $this->pdo->prepare('UPDATE users SET rating = ? WHERE id = ?');
        $stmt->execute([$whiteRating, $whiteId]);
        $stmt->execute([$blackRating, $blackId]);
    }

    public function recordRating(string $userId, string $gameId, int $rating, int $delta, \DateTimeImmutable $at): void
    {
        $this->pdo->prepare('INSERT INTO rating_history (user_id, game_id, rating, delta, created_at) VALUES (?, ?, ?, ?, ?)')
            ->execute([$userId, $gameId, $rating, $delta, Millis::of($at)]);
    }

    public function ratingHistory(string $userId, int $limit): array
    {
        $stmt = $this->pdo->prepare('SELECT game_id, rating, delta, created_at FROM rating_history WHERE user_id = ? ORDER BY id DESC LIMIT ' . max(0, $limit));
        $stmt->execute([$userId]);

        $points = [];
        foreach ($stmt->fetchAll(\PDO::FETCH_ASSOC) as $row) {
            $points[] = new RatingPoint((string) $row['game_id'], (int) $row['rating'], (int) $row['delta'], Millis::toDateTime((int) $row['created_at']));
        }

        return array_reverse($points);
    }

    public function find(string $id): ?User
    {
        return $this->fetch(' WHERE id = ?', [$id])[0] ?? null;
    }

    public function findByLogin(string $identifier): ?User
    {
        // Le pseudo est comparé en minuscules ; l'e-mail l'est par la collation de la colonne
        // (utf8mb4_unicode_ci sous MySQL, unicode_ci sous SQLite).
        return $this->fetch(' WHERE LOWER(pseudo) = ? OR email = ? LIMIT 1', [$identifier, $identifier])[0] ?? null;
    }

    public function pseudoTaken(string $pseudo): bool
    {
        return $this->exists('pseudo', $pseudo);
    }

    public function emailTaken(string $email): bool
    {
        return $this->exists('email', $email);
    }

    /**
     * Comptes inscrits, lignes verrouillées : sérialise deux premières inscriptions
     * simultanées. provider n'est pas indexé, donc le verrou couvre toute la table,
     * même quand elle ne contient que des invités (SQLite : toute la base).
     */
    public function countRegistered(): int
    {
        return $this->scalar("SELECT COUNT(*) FROM users WHERE provider <> 'guest'" . Driver::of($this->pdo)->forUpdate());
    }

    /**
     * Administrateurs non suspendus uniquement, lignes verrouillées (FOR
     * UPDATE) : le garde-fou « dernier administrateur » et claimAdmin() ne
     * doivent pas se croiser dans deux transactions concurrentes.
     */
    public function countAdmins(): int
    {
        return $this->scalar("SELECT COUNT(*) FROM users WHERE role = 'admin' AND banned = 0" . Driver::of($this->pdo)->forUpdate());
    }

    public function delete(string $id): void
    {
        $this->pdo->prepare('DELETE FROM users WHERE id = ?')->execute([$id]);
    }

    public function all(): array
    {
        return $this->fetch(' ORDER BY created_at, id', []);
    }

    public function seenSince(\DateTimeImmutable $since): array
    {
        return $this->fetch(' WHERE last_seen_at >= ? ORDER BY pseudo', [SqlTime::format($since)]);
    }

    public function inactiveGuestIds(\DateTimeImmutable $before): array
    {
        // last_seen_at est un DATETIME UTC, created_at un BIGINT en millisecondes.
        $stmt = $this->pdo->prepare(
            "SELECT id FROM users WHERE provider = 'guest'
             AND (last_seen_at < ? OR (last_seen_at IS NULL AND created_at < ?)) ORDER BY id",
        );
        $stmt->execute([SqlTime::format($before), Millis::of($before)]);

        return array_values(array_map('strval', $stmt->fetchAll(\PDO::FETCH_COLUMN)));
    }

    public function touch(string $id, \DateTimeImmutable $now): void
    {
        $this->pdo->prepare('UPDATE users SET last_seen_at = ? WHERE id = ?')->execute([SqlTime::format($now), $id]);
    }

    private function exists(string $column, string $value): bool
    {
        // Insensible à la casse grâce à la collation de la colonne.
        $stmt = $this->pdo->prepare("SELECT 1 FROM users WHERE $column = ? LIMIT 1");
        $stmt->execute([$value]);

        return $stmt->fetchColumn() !== false;
    }

    private function scalar(string $sql): int
    {
        $stmt = $this->pdo->query($sql);
        if ($stmt === false) {
            throw new \RuntimeException('Requête de comptage impossible.');
        }

        return (int) $stmt->fetchColumn();
    }

    /**
     * @param list<string> $params
     *
     * @return list<User>
     */
    private function fetch(string $suffix, array $params): array
    {
        $stmt = $this->pdo->prepare(self::SELECT . $suffix);
        $stmt->execute($params);

        $users = [];
        foreach ($stmt->fetchAll(\PDO::FETCH_ASSOC) as $row) {
            $users[] = new User(
                (string) $row['id'],
                (string) $row['pseudo'],
                $row['email'] === null ? null : (string) $row['email'],
                Provider::tryFrom((string) $row['provider']) ?? Provider::Local,
                Role::tryFrom((string) $row['role']) ?? Role::User,
                $row['pass_hash'] === null ? null : (string) $row['pass_hash'],
                (int) $row['banned'] === 1,
                Millis::toDateTime((int) $row['created_at']),
                $row['last_seen_at'] === null ? null : SqlTime::parse((string) $row['last_seen_at']),
                $row['email_confirmed_at'] === null ? null : SqlTime::parse((string) $row['email_confirmed_at']),
                (int) $row['rating'],
                $row['bio'] === null ? null : (string) $row['bio'],
                $row['avatar_url'] === null ? null : (string) $row['avatar_url'],
            );
        }

        return $users;
    }
}
