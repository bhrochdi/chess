<?php

declare(strict_types=1);

namespace LeCercle\User;

use LeCercle\Shared\Access;
use LeCercle\Shared\Clock;
use LeCercle\Shared\ConflictException;
use LeCercle\Shared\ForbiddenException;
use LeCercle\Shared\LoginPolicy;
use LeCercle\Shared\Millis;
use LeCercle\Shared\Role;
use LeCercle\Shared\SessionLogin;
use LeCercle\Shared\Throttle;
use LeCercle\Shared\TooManyRequestsException;
use LeCercle\Shared\TransactionRunner;
use LeCercle\Shared\ValidationException;

/**
 * Connexion avec un compte Google. L'identité reçue ici a déjà été certifiée par Google (Infra\User\GoogleClient).
 * Trois issues : le compte est reconnu ; l'adresse est nouvelle et il manque un pseudo ; l'adresse a déjà un compte
 * dont il faut le mot de passe, une fois, pour relier les deux.
 */
final class GoogleLogin
{
    /** Temps laissé pour choisir un pseudo ou donner son mot de passe. */
    public const HOLD = 'PT15M';

    public const EXPIRED = 'Cette connexion avec Google a expiré. Recommence.';

    public const OTHER_GOOGLE = 'Ce compte est déjà relié à un autre compte Google.';

    public function __construct(
        private readonly UserRepository $users,
        private readonly GoogleAccounts $accounts,
        private readonly AuthService $auth,
        private readonly SessionLogin $session,
        private readonly Clock $clock,
        private readonly TransactionRunner $transactions,
        private readonly UserViews $views,
        private readonly LoginAttempts $attempts,
        private readonly Throttle $throttle,
    ) {}

    /** Retour de Google : connecte et répond null, ou répond le jeton de l'étape qui manque (pending()). */
    public function enter(GoogleIdentity $google, string $address = ''): ?string
    {
        $this->checkAddress($address);
        $now = $this->clock->now();
        $google = new GoogleIdentity($google->id, UserFields::email($google->email), $google->ownsMailbox);
        $linked = $this->accounts->userIdOf($google->id);
        $user = $linked === null ? null : $this->users->find($linked);
        if ($user === null) {
            $user = $this->users->findByLogin($google->email);
            if ($user === null || (!$user->suspended && !self::sameOwner($user, $google))) {
                return $this->accounts->hold($google, $now, $now->add(new \DateInterval(self::HOLD)));
            }
        }
        if ($user->suspended) {
            throw new ForbiddenException(Access::SUSPENDED);
        }
        if ($linked === null) {
            $this->link($user, $google);
        }
        $this->session->logIn($user->id);

        return null;
    }

    /**
     * Ce qui manque à cette connexion : un pseudo, ou le mot de passe du compte qui a déjà cette adresse.
     *
     * @return array{email: string, exists: bool}
     */
    public function pending(string $token): array
    {
        $google = $this->held($token);

        return ['email' => $google->email, 'exists' => $this->users->emailTaken($google->email)];
    }

    /**
     * Crée le compte, sans mot de passe ; son adresse est déjà vérifiée.
     *
     * @return array<string, mixed>
     */
    public function signUp(string $token, string $pseudo, string $address = ''): array
    {
        $google = $this->held($token);
        $pseudo = UserFields::pseudo($pseudo);
        $this->checkAddress($address);
        if ($address !== '' && !$this->throttle->allow(
            'register:' . $address,
            AuthService::MAX_REGISTRATIONS_PER_ADDRESS,
            AuthService::ACCOUNTS_WINDOW_MS,
            Millis::of($this->clock->now()),
        )) {
            throw new TooManyRequestsException(AuthService::TOO_MANY_REGISTRATIONS);
        }

        $user = $this->transactions->run(function () use ($google, $token, $pseudo): User {
            // Avant le jeton : un pseudo pris ne le dépense pas.
            if ($this->users->pseudoTaken($pseudo)) {
                throw new ConflictException('Ce pseudo est déjà pris.');
            }
            if ($this->users->emailTaken($google->email)) {
                throw new ConflictException('Un compte existe déjà avec cet e-mail.');
            }
            $this->spend($token);
            $role = $this->users->countRegistered() === 0 ? Role::Admin : Role::User;
            $user = User::withGoogle($this->users->nextId(), $pseudo, $google->email, $role, $this->clock->now());
            $this->users->add($user);
            $this->accounts->link($user->id, $google->id, $this->clock->now());

            return $user;
        });
        $this->session->logIn($user->id);

        return $this->views->user($user, $user->member());
    }

    /**
     * Relie le compte qui a déjà cette adresse, après son mot de passe : mêmes limites d'essais que la connexion.
     *
     * @return array<string, mixed>
     */
    public function linkWithPassword(string $token, string $password, string $address = ''): array
    {
        $google = $this->held($token);
        $user = $this->users->findByLogin($google->email);
        if ($user !== null && $this->accounts->isLinked($user->id)) {
            throw new ConflictException(self::OTHER_GOOGLE);
        }
        $this->auth->login($google->email, $password, $address);
        $user = $this->users->findByLogin($google->email) ?? throw new ForbiddenException(AuthService::BAD_CREDENTIALS);

        $user = $this->transactions->run(function () use ($user, $google, $token): User {
            $this->spend($token);
            $this->link($user, $google);
            // Google a vérifié cette même adresse : elle n'attend plus le lien envoyé par e-mail.
            if ($user->needsEmailConfirmation() && self::sameEmail($user, $google)) {
                $user = $user->withEmailConfirmed($this->clock->now());
                $this->users->save($user);
            }

            return $user;
        });

        return $this->views->user($user, $user->member());
    }

    /**
     * Le titulaire du compte Google est-il, sans autre preuve, celui du compte du site ? Oui si les deux ont vérifié la
     * même adresse et que Google tient la boîte. Une adresse jamais confirmée a pu être inscrite par quelqu'un d'autre ;
     * une adresse d'un autre fournisseur a pu changer de mains depuis que Google l'a vérifiée.
     */
    private static function sameOwner(User $user, GoogleIdentity $google): bool
    {
        return $google->ownsMailbox && $user->emailConfirmedAt !== null && self::sameEmail($user, $google);
    }

    /** À l'octet près : la base tient pour égales deux adresses qui ne diffèrent que d'un accent. */
    private static function sameEmail(User $user, GoogleIdentity $google): bool
    {
        return $user->email !== null && strtolower($user->email) === $google->email;
    }

    private function link(User $user, GoogleIdentity $google): void
    {
        if ($this->accounts->isLinked($user->id)) {
            throw new ConflictException(self::OTHER_GOOGLE);
        }
        $this->accounts->link($user->id, $google->id, $this->clock->now());
    }

    private function held(string $token): GoogleIdentity
    {
        $token = trim($token);

        return (preg_match('/\A[0-9a-f]{48}\z/', $token) === 1 ? $this->accounts->held($token, $this->clock->now()) : null)
            ?? throw new ValidationException(self::EXPIRED);
    }

    private function spend(string $token): void
    {
        if (!$this->accounts->release(trim($token))) {
            throw new ValidationException(self::EXPIRED);
        }
    }

    private function checkAddress(string $address): void
    {
        if ($address !== '' && $this->attempts->blocked(LoginPolicy::addressKey($address), Millis::of($this->clock->now()))) {
            throw new TooManyRequestsException(AuthService::ADDRESS_BLOCKED);
        }
    }
}
