<?php

declare(strict_types=1);

namespace LeCercle\Tests\Support;

use LeCercle\User\EmailTokens;

/** Double de test : jetons en mémoire, de la forme attendue (48 caractères hexadécimaux), numérotés dans l'ordre. */
final class InMemoryEmailTokens implements EmailTokens
{
    /** @var array<array-key, array{userId: string, expiresAt: \DateTimeImmutable}> clé : le jeton */
    private array $tokens = [];

    private int $counter = 0;

    public function issue(string $userId, \DateTimeImmutable $expiresAt): string
    {
        $this->tokens = array_filter($this->tokens, static fn(array $t): bool => $t['userId'] !== $userId);
        $token = \sprintf('%048x', ++$this->counter);
        $this->tokens[$token] = ['userId' => $userId, 'expiresAt' => $expiresAt];

        return $token;
    }

    public function consume(string $token, \DateTimeImmutable $now): ?string
    {
        $found = $this->tokens[$token] ?? null;
        if ($found === null) {
            return null;
        }
        unset($this->tokens[$token]);

        return $found['expiresAt'] >= $now ? $found['userId'] : null;
    }

    public function has(string $token): bool
    {
        return isset($this->tokens[$token]);
    }
}
