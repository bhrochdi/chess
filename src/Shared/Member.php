<?php

declare(strict_types=1);

namespace LeCercle\Shared;

/** Compte tel que les services le voient : identité, rôle et état. */
final readonly class Member
{
    public function __construct(
        public string $id,
        public string $pseudo,
        public Role $role,
        public bool $suspended,
        public bool $guest,
        /** Compte inscrit dont l'adresse e-mail n'est pas encore confirmée : certaines fonctions lui sont fermées. */
        public bool $emailPending = false,
    ) {}

    public function isAdmin(): bool
    {
        return $this->role === Role::Admin;
    }

    public function isModerator(): bool
    {
        return $this->role === Role::Moderator;
    }

    /** Administrateur ou modérateur : droits de modération courants (suspension des comptes, parties). */
    public function isStaff(): bool
    {
        return $this->role === Role::Admin || $this->role === Role::Moderator;
    }
}
