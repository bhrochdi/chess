<?php

declare(strict_types=1);

namespace LeCercle\Tests\Support;

use LeCercle\Shared\ConflictException;
use LeCercle\User\GoogleAccounts;
use LeCercle\User\GoogleIdentity;
use LeCercle\User\GoogleLogin;

/** Double de test : liens et attentes en mémoire, jetons de la forme attendue, numérotés dans l'ordre. */
final class InMemoryGoogleAccounts implements GoogleAccounts
{
    /** @var array<array-key, string> identifiant Google → compte du site */
    public array $links = [];

    /** @var array<array-key, array{identity: GoogleIdentity, expiresAt: \DateTimeImmutable}> clé : le jeton */
    private array $holds = [];

    private int $counter = 0;

    public function userIdOf(string $googleId): ?string
    {
        return $this->links[$googleId] ?? null;
    }

    public function isLinked(string $userId): bool
    {
        return \in_array($userId, $this->links, true);
    }

    public function link(string $userId, string $googleId, \DateTimeImmutable $now): void
    {
        if (isset($this->links[$googleId]) || $this->isLinked($userId)) {
            throw new ConflictException(GoogleLogin::OTHER_GOOGLE);
        }
        $this->links[$googleId] = $userId;
    }

    public function hold(GoogleIdentity $identity, \DateTimeImmutable $now, \DateTimeImmutable $expiresAt): string
    {
        $token = \sprintf('%048x', ++$this->counter);
        // Comme en base : la propriété de la boîte n'est pas gardée.
        $this->holds[$token] = ['identity' => new GoogleIdentity($identity->id, $identity->email), 'expiresAt' => $expiresAt];

        return $token;
    }

    public function held(string $token, \DateTimeImmutable $now): ?GoogleIdentity
    {
        $hold = $this->holds[$token] ?? null;

        return $hold === null || $hold['expiresAt'] < $now ? null : $hold['identity'];
    }

    public function release(string $token): bool
    {
        $known = isset($this->holds[$token]);
        unset($this->holds[$token]);

        return $known;
    }
}
