<?php

declare(strict_types=1);

namespace LeCercle\Infra;

use LeCercle\Infra\Admin\PdoAdminJournal;
use LeCercle\Infra\Db\DbConfig;
use LeCercle\Infra\Db\Driver;
use LeCercle\Infra\Db\Migrator;
use LeCercle\Infra\Db\PdoFactory;
use LeCercle\Infra\Db\PdoThrottle;
use LeCercle\Infra\Db\PdoTransactionRunner;
use LeCercle\Infra\Session\PhpSession;
use LeCercle\Infra\Session\SessionVersions;
use LeCercle\Infra\User\PdoMembers;
use LeCercle\Shared\Access;
use LeCercle\Shared\AdminJournal;
use LeCercle\Shared\Clock;
use LeCercle\Shared\Members;
use LeCercle\Shared\Throttle;
use LeCercle\Shared\TransactionRunner;
use PDO;

/**
 * Partie commune de la racine de composition : chaque point d'entrée api/*.php
 * construit ses services à partir de ces briques, créées à la demande une
 * seule fois. La configuration n'est lue qu'au premier accès à la base.
 */
final class Infrastructure
{
    private ?PDO $pdo = null;
    private ?Clock $clock = null;
    private ?PhpSession $session = null;
    private ?TransactionRunner $transactions = null;
    private ?Members $members = null;
    private ?Access $access = null;
    private ?AdminJournal $adminJournal = null;
    private ?Throttle $throttle = null;

    /**
     * @param \Closure(): DbConfig $config
     * @param bool                 $https  requête reçue en HTTPS : le cookie de session est alors « Secure »
     */
    public function __construct(
        private readonly \Closure $config,
        private readonly bool $https = false,
        private readonly bool $activity = false,
        private readonly ?string $configFile = null,
    ) {}

    public static function fromGlobals(string $configFile): self
    {
        return new self(static fn(): DbConfig => DbConfig::load(getenv(), $configFile), self::isHttps($_SERVER), ($_SERVER['HTTP_X_LC_ACTIVE'] ?? '') === '1', $configFile);
    }

    /**
     * Vrai si Apache a reçu la requête en HTTPS. Aucun mandataire n'est placé devant l'application :
     * les en-têtes X-Forwarded-* ne sont pas lus, un client pourrait les forger.
     *
     * @param array<mixed> $server
     */
    public static function isHttps(array $server): bool
    {
        $https = $server['HTTPS'] ?? null;

        return (\is_string($https) && $https !== '' && strtolower($https) !== 'off')
            || (string) ($server['SERVER_PORT'] ?? '') === '443';
    }

    /** Sous SQLite, la première connexion de la requête met aussi le schéma à niveau (Migrator::migrateIfBehind). */
    public function pdo(): PDO
    {
        if ($this->pdo === null) {
            $config = ($this->config)();
            $pdo = PdoFactory::create($config);
            if ($config->driver === Driver::Sqlite) {
                (new Migrator($pdo, Driver::Sqlite->migrationsDirectory()))->migrateIfBehind();
            }
            $this->pdo = $pdo;
        }

        return $this->pdo;
    }

    /**
     * Vrai par défaut : une adresse e-mail doit être confirmée par le lien reçu. Faux avec MAIL_CONFIRMATION=off dans
     * l'environnement ou « 'mail_confirmation' => false » dans api/config.php (poste de développement, intégration
     * continue : aucun service d'envoi), et tout compte inscrit est alors confirmé d'emblée.
     */
    public function confirmEmails(): bool
    {
        $env = getenv('MAIL_CONFIRMATION');
        if (\is_string($env) && $env !== '') {
            return !\in_array(strtolower($env), ['off', '0', 'false', 'no'], true);
        }

        return ($this->configured('mail_confirmation') ?? true) !== false;
    }

    /**
     * Adresse du site pour les liens des e-mails, quand ce n'est pas https://le-cercle.space : SITE_URL dans
     * l'environnement ou « 'site_url' => 'https://…' » dans api/config.php ; null sinon (voir SiteUrl::forMail()).
     */
    public function siteUrl(): ?string
    {
        $url = getenv('SITE_URL') ?: $this->configured('site_url');

        return \is_string($url) ? $url : null;
    }

    /**
     * Identifiants de la connexion avec Google : GOOGLE_CLIENT_ID et GOOGLE_CLIENT_SECRET dans l'environnement, ou
     * « google_client_id » et « google_client_secret » dans api/config.php ; null s'il en manque un, et la connexion
     * avec Google n'est alors pas proposée.
     *
     * @return array{id: string, secret: string}|null
     */
    public function google(): ?array
    {
        $id = getenv('GOOGLE_CLIENT_ID') ?: $this->configured('google_client_id');
        $secret = getenv('GOOGLE_CLIENT_SECRET') ?: $this->configured('google_client_secret');

        return \is_string($id) && $id !== '' && \is_string($secret) && $secret !== '' ? ['id' => $id, 'secret' => $secret] : null;
    }

    private function configured(string $key): mixed
    {
        $data = $this->configFile !== null && is_file($this->configFile) ? require $this->configFile : null;

        return \is_array($data) ? $data[$key] ?? null : null;
    }

    public function clock(): Clock
    {
        return $this->clock ??= new SystemClock();
    }

    /** À typer CurrentUser ou SessionLogin là où la session est consommée. */
    public function session(): PhpSession
    {
        return $this->session ??= new PhpSession(
            $this->https,
            fn(string $id): ?int => (new SessionVersions($this->pdo()))->current($id),
            $this->activity,
        );
    }

    public function transactions(): TransactionRunner
    {
        return $this->transactions ??= new PdoTransactionRunner($this->pdo());
    }

    public function members(): Members
    {
        return $this->members ??= new PdoMembers($this->pdo());
    }

    public function access(): Access
    {
        return $this->access ??= new Access($this->session(), $this->members());
    }

    public function adminJournal(): AdminJournal
    {
        return $this->adminJournal ??= new PdoAdminJournal($this->pdo(), $this->clock());
    }

    public function throttle(): Throttle
    {
        return $this->throttle ??= new PdoThrottle($this->pdo());
    }
}
