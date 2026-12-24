<?php

declare(strict_types=1);

namespace LeCercle\User;

use LeCercle\Shared\ConflictException;

/** Port : comptes du site reliés à un compte Google, et connexions en attente d'une dernière réponse du joueur. */
interface GoogleAccounts
{
    /** Le compte du site relié à cet identifiant Google. */
    public function userIdOf(string $googleId): ?string;

    public function isLinked(string $userId): bool;

    /** @throws ConflictException si l'un des deux est déjà relié */
    public function link(string $userId, string $googleId, \DateTimeImmutable $now): void;

    /** Garde l'identité le temps de choisir un pseudo ou de donner un mot de passe ; répond un jeton à usage unique. */
    public function hold(GoogleIdentity $identity, \DateTimeImmutable $now, \DateTimeImmutable $expiresAt): string;

    /** L'identité gardée sous ce jeton, sans le dépenser ; null s'il est inconnu ou échu. */
    public function held(string $token, \DateTimeImmutable $now): ?GoogleIdentity;

    /** Dépense le jeton ; faux si une autre requête l'a déjà fait. */
    public function release(string $token): bool;
}
