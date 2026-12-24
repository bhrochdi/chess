<?php

declare(strict_types=1);

namespace LeCercle\User;

use LeCercle\Shared\Access;
use LeCercle\Shared\Clock;
use LeCercle\Shared\ConflictException;
use LeCercle\Shared\ForbiddenException;
use LeCercle\Shared\LoginPolicy;
use LeCercle\Shared\Millis;
use LeCercle\Shared\SessionLogin;
use LeCercle\Shared\Throttle;
use LeCercle\Shared\TooManyRequestsException;
use LeCercle\Shared\TransactionRunner;
use LeCercle\Shared\ValidationException;

/** Mot de passe oublié : un lien à usage unique part par e-mail, et permet d'en choisir un autre. */
final class PasswordResetService
{
    /** Validité du lien. */
    public const TTL = 'PT1H';

    /** Demandes par heure et par adresse du client, puis e-mails par heure et par compte. */
    public const MAX_PER_ADDRESS = 10;

    public const MAX_PER_ACCOUNT = 3;

    public const WINDOW_MS = 3_600_000;

    public const INVALID_LINK = 'Ce lien ne marche plus : il sert une seule fois, pendant une heure.';

    public const TOO_MANY = 'Trop de demandes depuis cette connexion. Réessaie plus tard.';

    public const NO_MAIL = 'Ce site n’envoie pas d’e-mail. Écris à l’équipe par la page Contact.';

    public function __construct(
        private readonly UserRepository $users,
        private readonly PasswordHasher $hasher,
        private readonly SessionLogin $session,
        private readonly Clock $clock,
        private readonly TransactionRunner $transactions,
        private readonly UserViews $views,
        private readonly LoginAttempts $attempts,
        private readonly Throttle $throttle,
        private readonly EmailTokens $tokens,
        private readonly PasswordResetMailer $mailer,
        /** Faux : le site n'a pas de service d'envoi (poste de développement, intégration continue). */
        private readonly bool $mailEnabled = true,
    ) {}

    /**
     * Envoie un lien au compte qui porte ce pseudo ou cette adresse. L'issue est la même, qu'il existe ou non : ni
     * compte inconnu, ni limite atteinte, ni envoi refusé ne se devinent à la réponse.
     *
     * @param string $lang langue de l'e-mail (PasswordResetMailer)
     */
    public function request(string $identifier, string $address = '', string $lang = ''): void
    {
        if (!$this->mailEnabled) {
            throw new ConflictException(self::NO_MAIL);
        }
        $identifier = strtolower(trim($identifier));
        if ($identifier === '') {
            throw new ValidationException('Écris ton pseudo ou ton adresse e-mail.');
        }
        $this->limitAddress($address);

        $user = $this->users->findByLogin($identifier);
        if ($user === null || $user->email === null || $user->suspended || !$user->canLogInWithPassword()) {
            return;
        }
        $now = $this->clock->now();
        if (!$this->throttle->allow('reset-account:' . $user->id, self::MAX_PER_ACCOUNT, self::WINDOW_MS, Millis::of($now))) {
            return;
        }
        // À l'adresse enregistrée, jamais à celle de la saisie : la base peut les tenir pour égales à un accent près.
        $token = $this->tokens->issue($user->id, $now->add(new \DateInterval(self::TTL)));
        $this->mailer->send($user->email, $user->pseudo, $token, $lang);
    }

    /**
     * Change le mot de passe avec le lien reçu, ferme les autres sessions du compte et connecte ce navigateur.
     *
     * @return array<string, mixed>
     */
    public function reset(string $token, string $password): array
    {
        $token = trim($token);
        if (preg_match('/\A[0-9a-f]{48}\z/', $token) !== 1) {
            throw new ValidationException(self::INVALID_LINK);
        }
        // Avant le jeton : un mot de passe trop court ne le dépense pas.
        $password = UserFields::password($password);

        $user = $this->transactions->run(function () use ($token, $password): User {
            $now = $this->clock->now();
            $userId = $this->tokens->consume($token, $now);
            $user = $userId === null ? null : $this->users->find($userId);
            if ($user === null || !$user->canLogInWithPassword()) {
                throw new ValidationException(self::INVALID_LINK);
            }
            if ($user->suspended) {
                throw new ForbiddenException(Access::SUSPENDED);
            }
            // Le lien est arrivé dans cette boîte : il vaut confirmation de l'adresse.
            if ($user->needsEmailConfirmation()) {
                $this->users->save($user->withEmailConfirmed($now));
            }
            $this->users->changePassword($user->id, $this->hasher->hash($password));

            return $this->users->find($user->id) ?? throw new ValidationException(self::INVALID_LINK);
        });
        // Un compte bloqué par ses essais ratés se rouvre avec le nouveau mot de passe.
        $this->attempts->clear(LoginPolicy::accountKey($user->id));
        $this->session->logIn($user->id);

        return $this->views->user($user, $user->member());
    }

    private function limitAddress(string $address): void
    {
        if ($address === '') {
            return;
        }
        $now = Millis::of($this->clock->now());
        if ($this->attempts->blocked(LoginPolicy::addressKey($address), $now)
            || !$this->throttle->allow('reset:' . $address, self::MAX_PER_ADDRESS, self::WINDOW_MS, $now)) {
            throw new TooManyRequestsException(self::TOO_MANY);
        }
    }
}
