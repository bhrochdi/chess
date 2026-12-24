<?php

declare(strict_types=1);

namespace LeCercle\User;

/** Un compte Google, tel que Google vient de le certifier : adresse vérifiée, jamais de nom ni de photo. */
final readonly class GoogleIdentity
{
    public function __construct(
        /** « sub » : identifiant stable, jamais réattribué. L'adresse, elle, peut changer de propriétaire. */
        public string $id,
        public string $email,
        /** Vrai si Google tient lui-même la boîte (gmail.com, domaine Workspace) : son titulaire est bien celui de l'adresse. */
        public bool $ownsMailbox = false,
    ) {}
}
