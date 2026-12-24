<?php

declare(strict_types=1);

namespace LeCercle\Infra\Http\Api;

use LeCercle\Infra\Pages\Language;
use LeCercle\Infra\User\GoogleClient;
use LeCercle\Shared\Clock;
use LeCercle\Shared\ConflictException;
use LeCercle\Shared\ForbiddenException;
use LeCercle\Shared\Millis;
use LeCercle\Shared\Throttle;
use LeCercle\User\GoogleLogin;

/**
 * L'aller et le retour de Google (api/google.php), les seules requêtes GET de l'API : le navigateur y navigue. Chacune
 * finit par une redirection, vers Google puis vers « #/google/<issue> », que l'application explique (js/core/auth.js).
 *
 * Le cookie lie le retour au navigateur parti : sans lui, un lien piégé connecterait un joueur au compte d'un autre.
 */
final class GoogleController
{
    public const COOKIE = 'lc_google';
    public const COOKIE_SECONDS = 600;

    /** Allers-retours par adresse du client et par heure. */
    public const MAX_PER_ADDRESS = 60;

    /**
     * @param GoogleClient|null $client null : le site n'a pas d'identifiants Google
     * @param \Closure(): GoogleLogin $login construit au retour seulement : l'aller ne touche pas aux comptes
     * @param \Closure(string): void $log
     */
    public function __construct(
        private readonly ?GoogleClient $client,
        private readonly \Closure $login,
        private readonly Throttle $throttle,
        private readonly Clock $clock,
        private readonly string $address,
        private readonly \Closure $log,
    ) {}

    /**
     * @param array<mixed> $query
     * @return array{string, string} adresse où aller, valeur du cookie (« » : l'effacer)
     */
    public function handle(array $query, mixed $cookie): array
    {
        if ($this->client === null) {
            return [self::app('', 'echec'), ''];
        }

        return isset($query['debut']) ? $this->start($this->client, $query['lang'] ?? '') : $this->back($this->client, $query, $cookie);
    }

    /** @return array{string, string} */
    private function start(GoogleClient $client, mixed $lang): array
    {
        $lang = Language::ofCode(\is_string($lang) ? $lang : '')->value;
        [$state, $nonce, $verifier] = [bin2hex(random_bytes(16)), bin2hex(random_bytes(16)), bin2hex(random_bytes(32))];

        return [$client->authorizationUrl($state, $nonce, $verifier, $lang), "$state.$nonce.$verifier.$lang"];
    }

    /**
     * @param array<mixed> $query
     * @return array{string, string}
     */
    private function back(GoogleClient $client, array $query, mixed $cookie): array
    {
        $given = \is_string($query['state'] ?? null) ? $query['state'] : '';
        if (!\is_string($cookie) || preg_match('/\A([0-9a-f]{32})\.([0-9a-f]{32})\.([0-9a-f]{64})\.([a-z]{2})\z/', $cookie, $m) !== 1 || !hash_equals($m[1], $given)) {
            return [self::app('', 'echec'), ''];
        }
        [, , $nonce, $verifier, $lang] = $m;
        $code = $query['code'] ?? null;
        if (!\is_string($code) || $code === '') {
            return [self::app($lang, ($query['error'] ?? null) === 'access_denied' ? 'annule' : 'echec'), ''];
        }

        try {
            if (!$this->throttle->allow('google:' . $this->address, self::MAX_PER_ADDRESS, 3_600_000, Millis::of($this->clock->now()))) {
                return [self::app($lang, 'echec'), ''];
            }
            $token = ($this->login)()->enter($client->identity($code, $nonce, $verifier), $this->address);

            return [self::app($lang, $token ?? 'ok'), ''];
        } catch (ForbiddenException) {
            return [self::app($lang, 'suspendu'), ''];
        } catch (ConflictException) {
            return [self::app($lang, 'autre'), ''];
        } catch (\Throwable $e) {
            // Ni code ni jeton dans le journal : les messages de GoogleClient ne les citent pas.
            ($this->log)($e::class . ': ' . $e->getMessage());

            return [self::app($lang, 'echec'), ''];
        }
    }

    private static function app(string $lang, string $outcome): string
    {
        return Language::ofCode($lang)->app('#/google/' . $outcome);
    }
}
