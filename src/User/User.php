<?php

declare(strict_types=1);

namespace LeCercle\User;

use LeCercle\Shared\Member;
use LeCercle\Shared\Role;

/** Compte utilisateur (local, invité ou fournisseur externe). Immuable. */
final readonly class User
{
    public function __construct(
        public string $id,
        public string $pseudo,
        public ?string $email,
        public Provider $provider,
        public Role $role,
        public ?string $passwordHash,
        public bool $suspended,
        public \DateTimeImmutable $createdAt,
        public ?\DateTimeImmutable $lastSeenAt = null,
        public ?\DateTimeImmutable $emailConfirmedAt = null,
        public int $rating = Elo::DEFAULT_RATING,
        /** Courte présentation libre, facultative. */
        public ?string $bio = null,
        /** Image hébergée ailleurs ; aucun envoi de fichier côté serveur. Null : initiales du pseudo. */
        public ?string $avatarUrl = null,
    ) {}

    public static function registered(
        string $id,
        string $pseudo,
        string $email,
        string $passwordHash,
        Role $role,
        \DateTimeImmutable $now,
        bool $emailConfirmed = false,
    ): self {
        return new self($id, $pseudo, $email, Provider::Local, $role, $passwordHash, false, $now, null, $emailConfirmed ? $now : null);
    }

    /** Compte créé avec Google : aucun mot de passe, adresse déjà vérifiée. */
    public static function withGoogle(string $id, string $pseudo, string $email, Role $role, \DateTimeImmutable $now): self
    {
        return new self($id, $pseudo, $email, Provider::Google, $role, null, false, $now, null, $now);
    }

    public static function guest(string $id, string $pseudo, \DateTimeImmutable $now): self
    {
        return new self($id, $pseudo, null, Provider::Guest, Role::User, null, false, $now);
    }

    public function withRole(Role $role): self
    {
        return new self(
            $this->id,
            $this->pseudo,
            $this->email,
            $this->provider,
            $role,
            $this->passwordHash,
            $this->suspended,
            $this->createdAt,
            $this->lastSeenAt,
            $this->emailConfirmedAt,
            $this->rating,
            $this->bio,
            $this->avatarUrl,
        );
    }

    public function withSuspended(bool $suspended): self
    {
        return new self(
            $this->id,
            $this->pseudo,
            $this->email,
            $this->provider,
            $this->role,
            $this->passwordHash,
            $suspended,
            $this->createdAt,
            $this->lastSeenAt,
            $this->emailConfirmedAt,
            $this->rating,
            $this->bio,
            $this->avatarUrl,
        );
    }

    public function withPasswordHash(string $hash): self
    {
        return new self(
            $this->id,
            $this->pseudo,
            $this->email,
            $this->provider,
            $this->role,
            $hash,
            $this->suspended,
            $this->createdAt,
            $this->lastSeenAt,
            $this->emailConfirmedAt,
            $this->rating,
            $this->bio,
            $this->avatarUrl,
        );
    }

    public function withEmailConfirmed(\DateTimeImmutable $now): self
    {
        return new self(
            $this->id,
            $this->pseudo,
            $this->email,
            $this->provider,
            $this->role,
            $this->passwordHash,
            $this->suspended,
            $this->createdAt,
            $this->lastSeenAt,
            $now,
            $this->rating,
            $this->bio,
            $this->avatarUrl,
        );
    }

    /** Nouveau classement Elo (après une partie en ligne terminée entre deux comptes inscrits). */
    public function withRating(int $rating): self
    {
        return new self(
            $this->id,
            $this->pseudo,
            $this->email,
            $this->provider,
            $this->role,
            $this->passwordHash,
            $this->suspended,
            $this->createdAt,
            $this->lastSeenAt,
            $this->emailConfirmedAt,
            $rating,
            $this->bio,
            $this->avatarUrl,
        );
    }

    /** Pseudo et e-mail modifiés par l'intéressé ou par un administrateur. */
    public function withIdentity(string $pseudo, ?string $email): self
    {
        return new self(
            $this->id,
            $pseudo,
            $email,
            $this->provider,
            $this->role,
            $this->passwordHash,
            $this->suspended,
            $this->createdAt,
            $this->lastSeenAt,
            $this->emailConfirmedAt,
            $this->rating,
            $this->bio,
            $this->avatarUrl,
        );
    }

    /** Bio et avatar modifiés par l'intéressé ou par un administrateur. */
    public function withProfile(?string $bio, ?string $avatarUrl): self
    {
        return new self(
            $this->id,
            $this->pseudo,
            $this->email,
            $this->provider,
            $this->role,
            $this->passwordHash,
            $this->suspended,
            $this->createdAt,
            $this->lastSeenAt,
            $this->emailConfirmedAt,
            $this->rating,
            $bio,
            $avatarUrl,
        );
    }

    /** Compte inscrit dont le lien de confirmation n'a pas encore été ouvert (un invité n'a pas d'adresse). */
    public function needsEmailConfirmation(): bool
    {
        return $this->provider === Provider::Local && $this->emailConfirmedAt === null;
    }

    public function canLogInWithPassword(): bool
    {
        return $this->provider === Provider::Local && $this->passwordHash !== null && $this->passwordHash !== '';
    }

    /** Ce compte tel que les contrôles d'accès le voient. */
    public function member(): Member
    {
        return new Member($this->id, $this->pseudo, $this->role, $this->suspended, $this->provider === Provider::Guest, $this->needsEmailConfirmation());
    }
}
