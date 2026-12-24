<?php

declare(strict_types=1);

namespace LeCercle\User;

use LeCercle\Shared\Access;
use LeCercle\Shared\AdminJournal;
use LeCercle\Shared\Clock;
use LeCercle\Shared\ConflictException;
use LeCercle\Shared\ForbiddenException;
use LeCercle\Shared\JournalLine;
use LeCercle\Shared\NotFoundException;
use LeCercle\Shared\Role;
use LeCercle\Shared\TransactionRunner;
use LeCercle\Shared\ValidationException;

/** Opérations d'administration sur les comptes : chacune est journalisée dans la même transaction. */
final class UserAdminService
{
    private const OPERATIONS = ['ban', 'unban', 'promote', 'demote', 'delete', 'setRole'];

    /** Ouvertes aux modérateurs comme aux administrateurs ; les autres sont réservées aux administrateurs. */
    private const STAFF_OPERATIONS = ['ban', 'unban'];

    /** Un invité sans activité depuis 30 jours peut être purgé. */
    private const GUEST_TTL = 'P30D';

    public function __construct(
        private readonly UserRepository $users,
        private readonly Access $access,
        private readonly AdminJournal $journal,
        private readonly TransactionRunner $transactions,
        private readonly UserViews $views,
        private readonly Clock $clock,
    ) {}

    /**
     * Tous les comptes, e-mails compris : une seule lecture du dépôt.
     *
     * @return list<array<string, mixed>>
     */
    public function list(): array
    {
        $admin = $this->access->admin();

        return $this->views->users($this->users->all(), $admin);
    }

    /** $role : requis pour `setRole` (« user », « moderator » ou « admin »), ignoré sinon. */
    public function update(string $targetId, string $op, ?string $role = null): void
    {
        if (!\in_array($op, self::OPERATIONS, true)) {
            throw new ValidationException('Opération inconnue.');
        }
        // Un modérateur peut suspendre et réactiver ; les autres opérations restent réservées aux administrateurs.
        $actor = \in_array($op, self::STAFF_OPERATIONS, true) ? $this->access->staff() : $this->access->admin();

        $this->transactions->run(function () use ($actor, $targetId, $op, $role): void {
            $target = $this->users->find($targetId) ?? throw new NotFoundException('Utilisateur introuvable.');
            $self = $target->id === $actor->id;
            $name = $target->pseudo;

            switch ($op) {
                case 'ban':
                    if ($self) {
                        throw new ConflictException('Impossible de se suspendre soi-même.');
                    }
                    if (!$actor->isAdmin() && $target->role !== Role::User) {
                        throw new ForbiddenException(Access::ADMIN_ONLY);
                    }
                    $this->users->save($target->withSuspended(true));
                    $action = JournalLine::of('Suspension de {0}', $name);
                    break;
                case 'unban':
                    if (!$actor->isAdmin() && $target->role !== Role::User) {
                        throw new ForbiddenException(Access::ADMIN_ONLY);
                    }
                    $this->users->save($target->withSuspended(false));
                    $action = JournalLine::of('Réactivation de {0}', $name);
                    break;
                case 'promote':
                    if ($target->provider === Provider::Guest) {
                        throw new ConflictException('Un compte invité ne peut pas devenir administrateur.');
                    }
                    $this->users->save($target->withRole(Role::Admin));
                    $action = JournalLine::of('Rôle de {0} → {1}', $name, Role::Admin->value);
                    break;
                case 'demote':
                    if ($target->role === Role::Admin && $this->users->countAdmins() <= 1) {
                        throw new ConflictException('Impossible de rétrograder le dernier administrateur.');
                    }
                    $this->users->save($target->withRole(Role::User));
                    $action = JournalLine::of('Rôle de {0} → {1}', $name, Role::User->value);
                    break;
                case 'setRole':
                    $newRole = Role::tryFrom((string) $role) ?? throw new ValidationException('Rôle inconnu.');
                    if ($target->provider === Provider::Guest && $newRole !== Role::User) {
                        throw new ConflictException('Un compte invité ne peut pas recevoir ce rôle.');
                    }
                    if ($target->role === Role::Admin && $newRole !== Role::Admin && $this->users->countAdmins() <= 1) {
                        throw new ConflictException('Impossible de rétrograder le dernier administrateur.');
                    }
                    $this->users->save($target->withRole($newRole));
                    $action = JournalLine::of('Rôle de {0} → {1}', $name, $newRole->value);
                    break;
                default:
                    if ($self) {
                        throw new ConflictException('Impossible de supprimer son propre compte.');
                    }
                    $this->users->delete($target->id);
                    $action = JournalLine::of('Suppression du compte {0}', $name);
            }

            $this->journal->record($actor->id, $action);
        });
    }

    /**
     * Modifie le pseudo, l'e-mail, la bio ou l'avatar d'un compte, à la place de son titulaire. Chaque champ
     * omis (null) reste inchangé ; une chaîne vide efface la bio ou l'avatar. Réservé aux administrateurs.
     */
    public function editProfile(string $targetId, ?string $pseudo, ?string $email, ?string $bio, ?string $avatarUrl): void
    {
        $admin = $this->access->admin();

        $this->transactions->run(function () use ($admin, $targetId, $pseudo, $email, $bio, $avatarUrl): void {
            $target = $this->users->find($targetId) ?? throw new NotFoundException('Utilisateur introuvable.');
            $name = $target->pseudo;

            $newPseudo = $pseudo === null ? $target->pseudo : UserFields::pseudo($pseudo);
            if ($newPseudo !== $target->pseudo && $this->users->pseudoTaken($newPseudo)) {
                throw new ConflictException('Ce pseudo est déjà pris.');
            }
            // L'e-mail d'un invité ou d'un fournisseur externe n'est pas modifiable ici.
            $newEmail = $email === null || $target->provider !== Provider::Local ? $target->email : UserFields::email($email);
            if ($newEmail !== null && $newEmail !== $target->email && $this->users->emailTaken($newEmail)) {
                throw new ConflictException('Un compte existe déjà avec cet e-mail.');
            }
            $newBio = $bio === null ? $target->bio : UserFields::bio($bio);
            $newAvatar = $avatarUrl === null ? $target->avatarUrl : UserFields::avatarUrl($avatarUrl);

            $updated = $target->withIdentity($newPseudo, $newEmail)->withProfile($newBio, $newAvatar);
            $this->users->save($updated);
            $this->journal->record($admin->id, JournalLine::of('Profil de {0} modifié par un administrateur', $name));
        });
    }

    /** Supprime les invités inactifs ; leurs parties restent, sous « (compte supprimé) ». */
    public function purgeGuests(): int
    {
        $admin = $this->access->admin();
        $before = $this->clock->now()->sub(new \DateInterval(self::GUEST_TTL));

        return $this->transactions->run(function () use ($admin, $before): int {
            $ids = $this->users->inactiveGuestIds($before);
            foreach ($ids as $id) {
                $this->users->delete($id);
            }
            $this->journal->record($admin->id, JournalLine::of('Purge de {0} compte(s) invité(s) inactif(s)', \count($ids)));

            return \count($ids);
        });
    }
}
