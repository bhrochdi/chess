<?php

declare(strict_types=1);

namespace LeCercle\Shared;

/** Garde d'accès : résout l'acteur de la requête et refuse ce qu'il n'a pas le droit de faire. */
final class Access
{
    public const LOGIN_REQUIRED = 'Connexion requise.';
    public const SUSPENDED = 'Compte suspendu par l’administration.';
    public const ADMIN_ONLY = 'Action réservée aux administrateurs.';
    public const STAFF_ONLY = 'Action réservée aux administrateurs et modérateurs.';
    public const EMAIL_PENDING = 'Confirme ton adresse e-mail pour utiliser cette fonction.';

    public function __construct(private readonly CurrentUser $user, private readonly Members $members) {}

    /** Le visiteur connecté, même suspendu (les lectures restent permises) ; null sinon. */
    public function viewer(): ?Member
    {
        $id = $this->user->id();

        return $id === null ? null : $this->members->find($id);
    }

    /** @throws ForbiddenException non connecté ou compte suspendu */
    public function member(): Member
    {
        $member = $this->viewer() ?? throw new ForbiddenException(self::LOGIN_REQUIRED);

        return $member->suspended ? throw new ForbiddenException(self::SUSPENDED) : $member;
    }

    /**
     * Membre actif dont l'adresse e-mail est confirmée : pour les fonctions ouvertes aux seuls comptes joignables
     * (messages privés, inscription à un tournoi).
     *
     * @throws ForbiddenException non connecté, suspendu, ou adresse e-mail à confirmer
     */
    public function confirmedMember(): Member
    {
        $member = $this->member();

        return $member->emailPending ? throw new ForbiddenException(self::EMAIL_PENDING) : $member;
    }

    /** @throws ForbiddenException */
    public function admin(): Member
    {
        $member = $this->member();

        return $member->isAdmin() ? $member : throw new ForbiddenException(self::ADMIN_ONLY);
    }

    /** Administrateur ou modérateur : droits de modération courants (suspension des comptes, parties). */
    public function staff(): Member
    {
        $member = $this->member();

        return $member->isStaff() ? $member : throw new ForbiddenException(self::STAFF_ONLY);
    }
}
