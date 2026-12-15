<?php

declare(strict_types=1);

namespace LeCercle\Contact;

/** Port d'envoi d'un message du formulaire de contact à l'équipe du club. */
interface ContactMailer
{
    /** @return bool faux si le message n'a pas pu être remis au service d'envoi */
    public function send(ContactMessage $message): bool;
}
