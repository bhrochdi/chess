<?php

declare(strict_types=1);

namespace LeCercle\Contact;

/** Message validé, prêt à partir : nom sur une ligne, adresse e-mail valide, texte aux fins de ligne « \n ». */
final readonly class ContactMessage
{
    public function __construct(
        public string $name,
        public string $email,
        public ContactTopic $topic,
        public string $text,
        public \DateTimeImmutable $sentAt,
    ) {}
}
