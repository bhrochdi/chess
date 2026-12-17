<?php

declare(strict_types=1);

namespace LeCercle\Tests\Support;

use LeCercle\Contact\ContactMailer;
use LeCercle\Contact\ContactMessage;

/** Double de test : garde les messages « envoyés » ; $deliver à faux simule un service d'envoi qui refuse. */
final class RecordingContactMailer implements ContactMailer
{
    /** @var list<ContactMessage> */
    public array $sent = [];

    public bool $deliver = true;

    public function send(ContactMessage $message): bool
    {
        $this->sent[] = $message;

        return $this->deliver;
    }
}
