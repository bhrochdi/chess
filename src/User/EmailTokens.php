<?php

declare(strict_types=1);

namespace LeCercle\User;

/** Port des jetons de confirmation d'adresse e-mail : à usage unique, valables jusqu'à une échéance. */
interface EmailTokens
{
    /**
     * Nouveau jeton pour ce compte ; les jetons précédents du compte cessent d'être valables.
     * Seule l'empreinte du jeton est conservée : il n'existe en clair que dans l'e-mail.
     */
    public function issue(string $userId, \DateTimeImmutable $expiresAt): string;

    /**
     * Consomme le jeton : renvoie l'identifiant du compte s'il existe et n'est pas échu, null sinon.
     * Un jeton connu est supprimé même échu ; un second essai avec le même jeton échoue donc toujours.
     */
    public function consume(string $token, \DateTimeImmutable $now): ?string;
}
