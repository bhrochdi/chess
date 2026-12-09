<?php

declare(strict_types=1);

namespace LeCercle\Infra\Pages;

use LeCercle\Infra\Infrastructure;

/** Adresse de base du site (« https://le-cercle.space »), pour les liens absolus du sitemap et des balises. */
final readonly class SiteUrl
{
    private const FALLBACK_HOST = 'le-cercle.space';

    public function __construct(public string $base) {}

    /** @param array<mixed> $server */
    public static function fromServer(array $server): self
    {
        $host = \is_string($server['HTTP_HOST'] ?? null) ? $server['HTTP_HOST'] : '';
        // Le Host est fourni par le client : une valeur étrange ne doit pas finir dans les balises.
        if (preg_match('/\A[a-z0-9]([a-z0-9.-]{0,251}[a-z0-9])?(:\d{1,5})?\z/i', $host) !== 1) {
            $host = self::FALLBACK_HOST;
        }

        return new self((Infrastructure::isHttps($server) ? 'https://' : 'http://') . strtolower($host));
    }

    public function to(string $path): string
    {
        return $this->base . $path;
    }
}
