<?php

declare(strict_types=1);

namespace LeCercle\Infra\Http\Api;

use LeCercle\Contact\ContactService;
use LeCercle\Infra\Http\ActionRouter;
use LeCercle\Infra\Http\JsonRequest;
use LeCercle\Infra\Http\JsonResponse;

/** Contrat HTTP du formulaire de contact (api/contact.php). */
final class ContactController
{
    public function __construct(
        private readonly ContactService $contact,
        private readonly string $clientAddress,
    ) {}

    public function routes(): ActionRouter
    {
        return new ActionRouter([
            'send' => fn(JsonRequest $r): JsonResponse => JsonResponse::ok($this->contact->send(
                $r->string('name'),
                $r->string('email'),
                $r->string('topic'),
                $r->string('message'),
                $this->clientAddress,
                $r->optionalString('website') ?? '',
            )),
        ]);
    }
}
