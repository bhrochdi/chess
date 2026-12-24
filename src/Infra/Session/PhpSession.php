<?php

declare(strict_types=1);

namespace LeCercle\Infra\Session;

use LeCercle\Shared\CurrentUser;
use LeCercle\Shared\ForbiddenException;
use LeCercle\Shared\SessionLogin;

/**
 * Session native. Le verrou est libéré avant toute lecture métier ou attente réseau. Seules la connexion et la
 * déconnexion touchent au cookie : une lecture n'en envoie jamais.
 */
final class PhpSession implements CurrentUser, SessionLogin
{
    public const IDLE_SECONDS = 1_800;
    public const MAX_SECONDS = 43_200;

    /** @var array<string, bool|string|int> */
    private readonly array $options;

    /** @param null|\Closure(string): ?int $version Version de session du compte en base. */
    public function __construct(
        private readonly bool $secure = false,
        private readonly ?\Closure $version = null,
        private readonly bool $activity = false,
    ) {
        $this->options = [
            'cookie_httponly' => true,
            'cookie_samesite' => 'Lax',
            'cookie_secure' => $secure,
            'cookie_lifetime' => 0,
            'cookie_path' => '/',
            'use_cookies' => true,
            'use_only_cookies' => true,
            'use_strict_mode' => true,
            'use_trans_sid' => false,
            'gc_maxlifetime' => self::IDLE_SECONDS,
        ];
    }

    public function id(): ?string
    {
        $open = session_status() === PHP_SESSION_ACTIVE;
        if (!$open && !$this->resume()) {
            return null;
        }
        $id = $_SESSION['user_id'] ?? null;
        $now = time();
        $valid = \is_string($id) && $id !== '';
        // En production, une ancienne session dépourvue de dates doit être renouvelée.
        if ($this->version !== null) {
            $valid = $valid && self::fresh($_SESSION, $now);
        }
        if (!$open && $this->activity) {
            if ($valid) {
                $_SESSION['last_activity'] = $now;
            }
            session_write_close();
        }
        if (!$valid || !\is_string($id)) {
            return null;
        }
        if ($this->version !== null) {
            $current = ($this->version)($id);
            if ($current === null || $current !== ($_SESSION['version'] ?? null)) {
                return null;
            }
        }

        return $id;
    }

    /** @param array<mixed> $state */
    public static function fresh(array $state, int $now): bool
    {
        $start = $state['issued_at'] ?? null;
        $last = $state['last_activity'] ?? null;

        return \is_int($start) && \is_int($last) && $start <= $last && $last <= $now
            && $now - $start < self::MAX_SECONDS && $now - $last < self::IDLE_SECONDS;
    }

    public function requireId(): string
    {
        return $this->id() ?? throw new ForbiddenException('Connexion requise.');
    }

    public function logIn(string $userId): void
    {
        $version = $this->version === null ? 0 : ($this->version)($userId);
        if ($version === null) {
            throw new ForbiddenException('Connexion requise.');
        }
        if (session_status() !== PHP_SESSION_ACTIVE) {
            session_start($this->options);
        }
        if (!session_regenerate_id(true)) {
            throw new \RuntimeException('Échec du renouvellement de session.');
        }
        $now = time();
        $_SESSION = ['user_id' => $userId, 'version' => $version, 'issued_at' => $now, 'last_activity' => $now];
        session_write_close();
    }

    public function logOut(): void
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            if (!$this->hasSessionId()) {
                return;
            }
            // Après read_and_close, rouvrir par l’identifiant déjà validé sans réémettre de cookie.
            if (session_id() !== '') {
                session_start(['use_cookies' => false, 'use_strict_mode' => true]);
            } else {
                session_start($this->options);
            }
        }
        $_SESSION = [];
        session_destroy();
        $name = session_name();
        if ($name === false) {
            return;
        }
        setcookie($name, '', [
            'expires' => 1, 'path' => '/', 'httponly' => true, 'secure' => $this->secure, 'samesite' => 'Lax',
        ]);
    }

    /**
     * Rouvre la session du navigateur ; faux si le serveur ne la connaît pas. Une requête partie juste avant une
     * connexion arrive avec l'identifiant que celle-ci vient de détruire : lui répondre par un cookie remplacerait,
     * dans le navigateur, celui de la nouvelle session, et le joueur se retrouverait déconnecté.
     */
    private function resume(): bool
    {
        $sent = session_id() ?: ($_COOKIE[(string) session_name()] ?? null);
        if (!\is_string($sent) || $sent === '') {
            return false;
        }
        $silent = ['use_cookies' => false] + $this->options;
        session_id($sent);
        session_start($silent + ['read_and_close' => !$this->activity]);
        if (session_id() === $sent) {
            return true;
        }
        // Le mode strict vient d'ouvrir une session vide, que le navigateur ne connaîtra pas : rien à garder.
        if (session_status() !== PHP_SESSION_ACTIVE) {
            session_start($silent);
        }
        session_destroy();

        return false;
    }

    private function hasSessionId(): bool
    {
        return session_id() !== '' || isset($_COOKIE[session_name()]);
    }
}
