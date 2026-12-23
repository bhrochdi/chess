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

    /**
     * Base des liens envoyés par e-mail. Le Host vient du client : bâti dessus, un lien de mot de passe oublié mènerait,
     * jeton compris, au site de son choix. Seuls comptent donc l'adresse configurée, sinon le domaine du site ; un poste
     * de développement garde la sienne.
     *
     * @param array<mixed> $server
     * @param ?string $configured « https://club.exemple.fr » (Infrastructure::siteUrl())
     */
    public static function forMail(array $server, ?string $configured = null): self
    {
        if ($configured !== null && preg_match('#\Ahttps?://[a-z0-9.-]+(:\d{1,5})?/?\z#i', $configured) === 1) {
            return new self(strtolower(rtrim($configured, '/')));
        }
        $site = self::fromServer($server);
        $host = (string) parse_url($site->base, PHP_URL_HOST);
        $local = $host === 'localhost' || $host === '127.0.0.1' || str_ends_with($host, '.localhost');

        return $local ? $site : new self('https://' . self::FALLBACK_HOST);
    }

    public function to(string $path): string
    {
        return $this->base . $path;
    }
}
