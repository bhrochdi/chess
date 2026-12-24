<?php

declare(strict_types=1);

namespace LeCercle\Infra\Pages;

/** Une page publique rendue par le serveur : de quoi remplir le gabarit, rien de plus. */
final readonly class Page
{
    /**
     * @param string $path adresse sur le site, avec le « / » initial (« /tournoi/t1 »)
     * @param string $bodyHtml contenu déjà échappé par l'appelant
     * @param list<array<string, mixed>> $jsonLd données structurées (schema.org)
     * @param array<string, string> $alternates la même page dans chaque langue où elle existe, code → adresse
     * @param string|null $image image de partage propre à la page (« /og/partie/abc.jpg ») ; null : l'image du site
     */
    public function __construct(
        public string $path,
        public string $title,
        public string $description,
        public string $bodyHtml,
        public array $jsonLd = [],
        public string $ogType = 'website',
        public bool $indexable = true,
        public int $status = 200,
        public ?string $image = null,
        public Language $lang = Language::French,
        public array $alternates = [],
    ) {}
}
