<?php

declare(strict_types=1);

namespace LeCercle\User;

use LeCercle\Shared\Access;
use LeCercle\Shared\Clock;
use LeCercle\Shared\ConflictException;
use LeCercle\Shared\ForbiddenException;
use LeCercle\Shared\LoginPolicy;
use LeCercle\Shared\Millis;
use LeCercle\Shared\NotFoundException;
use LeCercle\Shared\Role;
use LeCercle\Shared\SessionLogin;
use LeCercle\Shared\Throttle;
use LeCercle\Shared\TooManyRequestsException;
use LeCercle\Shared\TransactionRunner;
use LeCercle\Shared\ValidationException;

/** Inscription, connexion, déconnexion et consultation du compte courant. */
final class AuthService
{
    public const GUEST_ATTEMPTS = 5;

    public const BAD_CREDENTIALS = 'Identifiant ou mot de passe incorrect.';

    public const TOO_MANY = 'Trop de tentatives de connexion. Réessaie dans quelques minutes.';

    public const ADDRESS_BLOCKED = 'Accès temporairement limité depuis cette connexion.';

    /** Échecs tolérés dans la fenêtre, par identifiant puis par adresse du client. */
    private const MAX_PER_IDENTIFIER = 5;

    public const WINDOW_MS = LoginPolicy::WINDOW_MS;

    /** Comptes créés par adresse du client et par heure : une soirée de club derrière une même connexion passe. */
    public const MAX_GUESTS_PER_ADDRESS = 30;

    public const MAX_REGISTRATIONS_PER_ADDRESS = 30;

    public const ACCOUNTS_WINDOW_MS = 3_600_000;

    public const TOO_MANY_GUESTS = 'Trop de comptes invités créés depuis cette connexion. Réessaie plus tard.';

    public const TOO_MANY_REGISTRATIONS = 'Trop d’inscriptions depuis cette connexion. Réessaie plus tard.';

    /** Validité d'un lien de confirmation, et nombre de renvois par heure et par compte. */
    public const CONFIRMATION_TTL = 'P2D';

    public const MAX_CONFIRMATION_MAILS = 3;

    public const INVALID_CONFIRMATION = 'Lien de confirmation invalide ou expiré.';

    public const ALREADY_CONFIRMED = 'Ton adresse e-mail est déjà confirmée.';

    public const TOO_MANY_CONFIRMATIONS = 'Trop de demandes de confirmation. Réessaie plus tard.';

    /** Empreinte bcrypt (coût 10) d'un mot de passe inconnu : sert à dépenser le même calcul pour un identifiant inexistant. */
    private const DUMMY_HASH = '$2y$10$//qkiFPmYYiuJVWLcGVtvOSaxRTIz/.xrvqcU3Up3p0xNkjEgINp2';

    public function __construct(
        private readonly UserRepository $users,
        private readonly PasswordHasher $hasher,
        private readonly SessionLogin $session,
        private readonly Access $access,
        private readonly Clock $clock,
        private readonly TransactionRunner $transactions,
        private readonly UserViews $views,
        private readonly LoginAttempts $attempts,
        private readonly Throttle $throttle,
        private readonly EmailTokens $emailTokens,
        private readonly ConfirmationMailer $mailer,
        /** Faux : les adresses ne sont pas vérifiées (poste de développement, intégration continue), tout compte est confirmé. */
        private readonly bool $confirmEmails = true,
    ) {}

    /**
     * @param string $lang langue de l'e-mail de confirmation (ConfirmationMailer)
     *
     * @return array<string, mixed>
     */
    public function register(string $pseudo, string $email, string $password, string $address = '', string $lang = ''): array
    {
        $pseudo = UserFields::pseudo($pseudo);
        $email = UserFields::email($email);
        $password = UserFields::password($password);
        // Avant le hachage : une inscription refusée ne coûte pas un calcul bcrypt.
        $this->limitAccounts('register', $address, self::MAX_REGISTRATIONS_PER_ADDRESS, self::TOO_MANY_REGISTRATIONS);
        $hash = $this->hasher->hash($password);

        $user = $this->transactions->run(function () use ($pseudo, $email, $hash): User {
            if ($this->users->pseudoTaken($pseudo)) {
                throw new ConflictException('Ce pseudo est déjà pris.');
            }
            if ($this->users->emailTaken($email)) {
                throw new ConflictException('Un compte existe déjà avec cet e-mail.');
            }
            $role = $this->users->countRegistered() === 0 ? Role::Admin : Role::User;
            $user = User::registered($this->users->nextId(), $pseudo, $email, $hash, $role, $this->clock->now(), !$this->confirmEmails);
            $this->users->add($user);

            return $user;
        });
        $this->session->logIn($user->id);
        // Après la transaction : une inscription ne dépend pas de la remise de l'e-mail (« Renvoyer » existe).
        if ($user->needsEmailConfirmation()) {
            $this->sendConfirmation($user, $lang);
        }

        return $this->views->user($user, $user->member());
    }

    /**
     * Ouvre le lien reçu par e-mail. Ne demande pas de session : le lien s'ouvre souvent dans un autre navigateur.
     *
     * @return array{confirmed: true}
     */
    public function confirmEmail(string $token): array
    {
        $token = trim($token);
        // Un jeton absurde ne coûte pas une requête.
        if (preg_match('/\A[0-9a-f]{48}\z/', $token) !== 1) {
            throw new ValidationException(self::INVALID_CONFIRMATION);
        }
        $this->transactions->run(function () use ($token): void {
            $userId = $this->emailTokens->consume($token, $this->clock->now());
            $user = $userId === null ? null : $this->users->find($userId);
            if ($user === null) {
                throw new ValidationException(self::INVALID_CONFIRMATION);
            }
            if ($user->needsEmailConfirmation()) {
                $this->users->save($user->withEmailConfirmed($this->clock->now()));
            }
        });

        return ['confirmed' => true];
    }

    /**
     * Nouveau lien de confirmation pour le compte connecté.
     *
     * @param string $lang langue de l'e-mail (ConfirmationMailer)
     *
     * @return array{sent: bool} faux si l'e-mail n'a pas pu être remis au service d'envoi
     */
    public function resendConfirmation(string $lang = ''): array
    {
        $member = $this->access->member();
        $user = $this->users->find($member->id) ?? throw new ForbiddenException(Access::LOGIN_REQUIRED);
        if (!$user->needsEmailConfirmation()) {
            throw new ConflictException(self::ALREADY_CONFIRMED);
        }
        $allowed = $this->throttle->allow(
            'confirm:' . $user->id,
            self::MAX_CONFIRMATION_MAILS,
            self::ACCOUNTS_WINDOW_MS,
            Millis::of($this->clock->now()),
        );
        if (!$allowed) {
            throw new TooManyRequestsException(self::TOO_MANY_CONFIRMATIONS);
        }

        return ['sent' => $this->sendConfirmation($user, $lang)];
    }

    /** @return array<string, mixed> */
    public function login(string $identifier, string $password, string $address = ''): array
    {
        $this->checkAddress($address);
        $identifier = strtolower(trim($identifier));
        if ($identifier === '' || $password === '') {
            throw new ValidationException('Renseigne ton identifiant et ton mot de passe.');
        }
        $user = $this->users->findByLogin($identifier);
        // Un compte existant est compté par son id : passer du pseudo à l'e-mail ne remet pas le compteur à zéro.
        // Clés hachées : la table des tentatives ne garde ni identifiant ni adresse en clair.
        $limits = [LoginPolicy::accountKey($user === null ? $identifier : $user->id) => self::MAX_PER_IDENTIFIER];
        if ($address !== '') {
            $limits[LoginPolicy::addressKey($address)] = LoginPolicy::MAX_PER_ADDRESS;
        }
        $now = Millis::of($this->clock->now());
        // Vérifié avant le mot de passe : un compte bloqué ne dit pas si le mot de passe essayé est le bon.
        foreach ($limits as $key => $max) {
            if ($this->attempts->failuresSince($key, $now - self::WINDOW_MS + 1) >= $max) {
                throw new TooManyRequestsException(self::TOO_MANY);
            }
        }

        $usable = $user !== null && $user->canLogInWithPassword();
        // Un identifiant inconnu coûte le même calcul qu'un mot de passe erroné.
        $hash = $usable ? (string) $user->passwordHash : self::DUMMY_HASH;
        $verified = $this->hasher->verify($password, $hash);
        // bcrypt ignore tout après 72 octets : un mot de passe plus long ne peut pas être celui d'un compte.
        if ($user === null || !$usable || !$verified || strlen($password) > 72) {
            foreach (array_keys($limits) as $key) {
                $this->attempts->record($key, $now);
            }
            throw new ForbiddenException(self::BAD_CREDENTIALS);
        }
        // Seul l'identifiant est remis à zéro : un compte valide ne doit pas effacer les essais d'une adresse.
        $this->attempts->clear(array_key_first($limits));
        if ($user->suspended) {
            throw new ForbiddenException(Access::SUSPENDED);
        }
        if ($this->hasher->needsRehash($hash)) {
            $user = $user->withPasswordHash($this->hasher->hash($password));
            $this->users->save($user);
        }
        $this->session->logIn($user->id);

        return $this->views->user($user, $user->member());
    }

    /**
     * Compte invité : pseudo choisi, ou « Invite_ » suivi de 8 caractères hexadécimaux de l'identifiant.
     *
     * @return array<string, mixed>
     */
    public function guest(?string $pseudo, string $address = ''): array
    {
        if ($this->access->viewer() !== null) {
            throw new ConflictException('Tu es déjà connecté.');
        }
        $chosen = $pseudo === null ? null : UserFields::pseudo($pseudo);
        $this->limitAccounts('guest', $address, self::MAX_GUESTS_PER_ADDRESS, self::TOO_MANY_GUESTS);

        $user = $this->transactions->run(function () use ($chosen): User {
            if ($chosen !== null) {
                if ($this->users->pseudoTaken($chosen)) {
                    throw new ConflictException('Ce pseudo est déjà pris.');
                }
                $id = $this->users->nextId();
                $name = $chosen;
            } else {
                for ($attempt = 0; $attempt < self::GUEST_ATTEMPTS; ++$attempt) {
                    $id = $this->users->nextId();
                    $name = 'Invite_' . substr($id, -8);
                    if (!$this->users->pseudoTaken($name)) {
                        break;
                    }
                    $name = null;
                }
                if ($name === null) {
                    throw new ConflictException('Pseudo d’invité indisponible, réessaie.');
                }
            }
            $user = User::guest($id, $name, $this->clock->now());
            $this->users->add($user);

            return $user;
        });
        $this->session->logIn($user->id);

        return $this->views->user($user, $user->member());
    }

    /**
     * Le premier compte inscrit qui le demande devient administrateur tant qu'il n'y en a aucun.
     *
     * @return array<string, mixed>
     */
    public function claimAdmin(): array
    {
        $member = $this->access->member();
        if ($member->guest) {
            throw new ForbiddenException('Réservé aux comptes inscrits.');
        }

        $user = $this->transactions->run(function () use ($member): User {
            if ($this->users->countAdmins() > 0) {
                throw new ConflictException('Un administrateur existe déjà.');
            }
            $current = $this->users->find($member->id) ?? throw new ForbiddenException(Access::LOGIN_REQUIRED);
            $admin = $current->withRole(Role::Admin);
            $this->users->save($admin);

            return $admin;
        });

        $this->session->logIn($user->id);

        return $this->views->user($user, $user->member());
    }

    public function logout(): void
    {
        $this->session->logOut();
    }

    /** @return array<string, mixed>|null */
    public function me(): ?array
    {
        $viewer = $this->access->viewer();
        $user = $viewer === null ? null : $this->users->find($viewer->id);

        return $user === null ? null : $this->views->user($user, $viewer);
    }

    /**
     * Profil public d'un compte (pseudo, rôle, classement, bilan, bio, avatar) ; l'e-mail n'y figure que pour
     * le titulaire ou un administrateur (UserViews::user()).
     *
     * @return array<string, mixed>
     *
     * @throws NotFoundException « Utilisateur introuvable. »
     */
    public function profile(string $id): array
    {
        $user = $this->users->find($id) ?? throw new NotFoundException('Utilisateur introuvable.');

        return $this->views->user($user, $this->access->viewer());
    }

    /**
     * Bio et avatar du compte connecté. Une chaîne vide efface le champ (bio : aucune présentation ; avatar :
     * initiales du pseudo).
     *
     * @return array<string, mixed>
     */
    public function updateProfile(?string $bio, ?string $avatarUrl): array
    {
        $member = $this->access->member();

        return $this->transactions->run(function () use ($member, $bio, $avatarUrl): array {
            $user = $this->users->find($member->id) ?? throw new ForbiddenException(Access::LOGIN_REQUIRED);
            $updated = $user->withProfile(UserFields::bio($bio), UserFields::avatarUrl($avatarUrl));
            $this->users->save($updated);

            return $this->views->user($updated, $member);
        });
    }

    /**
     * Classement Elo public, du mieux classé au moins bien classé ; les invités n'y figurent pas.
     *
     * @return list<array<string, mixed>>
     */
    public function leaderboard(int $limit = 50): array
    {
        $viewer = $this->access->viewer();

        return $this->views->users($this->users->topByRating($limit), $viewer);
    }

    /** Nombre de points renvoyés pour la courbe : les parties les plus récentes. */
    public const RATING_HISTORY_POINTS = 100;

    /**
     * Courbe Elo d'un compte : `start` est son classement avant le premier point renvoyé, `points` les parties
     * comptées, de la plus ancienne à la plus récente. Sans partie, `start` est le classement actuel.
     *
     * @return array{start: int, points: list<array{game: string, rating: int, delta: int, at: int}>}
     *
     * @throws NotFoundException « Utilisateur introuvable. »
     */
    public function ratingHistory(string $id): array
    {
        $user = $this->users->find($id) ?? throw new NotFoundException('Utilisateur introuvable.');
        $points = $this->users->ratingHistory($id, self::RATING_HISTORY_POINTS);

        return [
            'start' => $points === [] ? $user->rating : $points[0]->rating - $points[0]->delta,
            'points' => array_map(
                static fn(RatingPoint $p): array => ['game' => $p->gameId, 'rating' => $p->rating, 'delta' => $p->delta, 'at' => Millis::of($p->at)],
                $points,
            ),
        ];
    }

    private function sendConfirmation(User $user, string $lang): bool
    {
        if ($user->email === null) {
            return false;
        }
        $expires = $this->clock->now()->add(new \DateInterval(self::CONFIRMATION_TTL));
        $token = $this->emailTokens->issue($user->id, $expires);

        return $this->mailer->send($user->email, $user->pseudo, $token, $lang);
    }

    private function checkAddress(string $address): void
    {
        if ($address !== '' && $this->attempts->blocked(LoginPolicy::addressKey($address), Millis::of($this->clock->now()))) {
            throw new TooManyRequestsException(self::ADDRESS_BLOCKED);
        }
    }

    /** Créations de comptes par adresse du client ; sans adresse connue, rien n'est compté. */
    private function limitAccounts(string $kind, string $address, int $max, string $message): void
    {
        if ($address === '') {
            return;
        }
        $this->checkAddress($address);
        if (!$this->throttle->allow($kind . ':' . $address, $max, self::ACCOUNTS_WINDOW_MS, Millis::of($this->clock->now()))) {
            throw new TooManyRequestsException($message);
        }
    }
}
