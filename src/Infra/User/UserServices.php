<?php

declare(strict_types=1);

namespace LeCercle\Infra\User;

use LeCercle\Infra\Http\Api\AuthController;
use LeCercle\Infra\Infrastructure;
use LeCercle\Infra\Mail\MailConfirmationSender;
use LeCercle\Infra\Mail\MailPasswordResetSender;
use LeCercle\Infra\Mail\SiteMail;
use LeCercle\Infra\Pages\SiteUrl;
use LeCercle\User\AuthService;
use LeCercle\User\GoogleLogin;
use LeCercle\User\PasswordResetService;
use LeCercle\User\PresenceService;
use LeCercle\User\UserAdminService;
use LeCercle\User\UserViews;

/** Services des comptes, assemblés une fois pour leurs deux points d'entrée : api/auth.php et api/google.php. */
final readonly class UserServices
{
    private PdoUserRepository $users;
    private UserViews $views;
    private PhpPasswordHasher $hasher;
    private PdoLoginAttempts $attempts;
    private SiteUrl $site;

    /** @param array<mixed> $server */
    public function __construct(private Infrastructure $infra, private array $server)
    {
        $this->users = new PdoUserRepository($infra->pdo());
        $this->views = new UserViews(new PdoGameStats($infra->pdo()));
        $this->hasher = new PhpPasswordHasher();
        $this->attempts = new PdoLoginAttempts($infra->pdo());
        $this->site = SiteUrl::forMail($server, $infra->siteUrl());
    }

    public function controller(): AuthController
    {
        $infra = $this->infra;
        $resets = new PdoEmailTokens($infra->pdo(), $infra->clock(), PdoEmailTokens::PASSWORD_RESETS);

        return new AuthController(
            $this->auth(),
            new UserAdminService($this->users, $infra->access(), $infra->adminJournal(), $infra->transactions(), $this->views, $infra->clock()),
            new PresenceService($this->users, $infra->access(), $infra->clock()),
            new PasswordResetService($this->users, $this->hasher, $infra->session(), $infra->clock(), $infra->transactions(), $this->views, $this->attempts, $infra->throttle(), $resets, new MailPasswordResetSender(new SiteMail($this->site)), $infra->confirmEmails()),
            $this->google(),
            $infra->google() !== null,
            $this->clientAddress(),
        );
    }

    public function google(): GoogleLogin
    {
        $infra = $this->infra;

        return new GoogleLogin($this->users, new PdoGoogleAccounts($infra->pdo()), $this->auth(), $infra->session(), $infra->clock(), $infra->transactions(), $this->views, $this->attempts, $infra->throttle());
    }

    /** Null si le site n'a pas d'identifiants Google : le bouton n'est alors pas proposé. */
    public function googleClient(): ?GoogleClient
    {
        $keys = $this->infra->google();

        // Même base que les liens des e-mails : le Host de la requête, choisi par le client, ne décide pas du retour.
        return $keys === null ? null : new GoogleClient($keys['id'], $keys['secret'], $this->site->to('/api/google.php'), $this->infra->clock());
    }

    /** Adresse vue par Apache ; aucun mandataire n'est placé devant l'application. */
    public function clientAddress(): string
    {
        return \is_string($this->server['REMOTE_ADDR'] ?? null) ? $this->server['REMOTE_ADDR'] : '';
    }

    private function auth(): AuthService
    {
        $infra = $this->infra;

        return new AuthService($this->users, $this->hasher, $infra->session(), $infra->access(), $infra->clock(), $infra->transactions(), $this->views, $this->attempts, $infra->throttle(), new PdoEmailTokens($infra->pdo(), $infra->clock()), new MailConfirmationSender(new SiteMail($this->site)), $infra->confirmEmails());
    }
}
