<?php

declare(strict_types=1);

namespace LeCercle\Contact;

/** Sujet choisi dans le formulaire de contact ; la valeur est celle de l'interface. */
enum ContactTopic: string
{
    case Question = 'question';
    case Account = 'compte';
    case Bug = 'bug';
    case Tournament = 'tournoi';
    case Partnership = 'partenariat';
    case Other = 'autre';

    /** Libellé repris dans l'objet de l'e-mail. */
    public function label(): string
    {
        return match ($this) {
            self::Question => 'Question',
            self::Account => 'Mon compte',
            self::Bug => 'Signaler un problème',
            self::Tournament => 'Tournois / club',
            self::Partnership => 'Partenariat',
            self::Other => 'Autre',
        };
    }
}
