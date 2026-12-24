<?php

declare(strict_types=1);

namespace LeCercle\Infra\User;

use LeCercle\Shared\Clock;
use LeCercle\User\GoogleIdentity;

/**
 * Dialogue avec Google (OpenID Connect, code d'autorisation et PKCE) : l'adresse où envoyer le joueur, puis l'échange du
 * code reçu contre son identité. Seuls l'identifiant et l'adresse e-mail sont demandés, ni nom ni photo.
 */
final readonly class GoogleClient
{
    private const AUTHORIZE = 'https://accounts.google.com/o/oauth2/v2/auth';
    private const TOKEN = 'https://oauth2.googleapis.com/token';
    private const ISSUERS = ['https://accounts.google.com', 'accounts.google.com'];

    /** @param null|\Closure(string, array<string, string>): string $post envoi d'un formulaire, réponse en texte ; null : cURL */
    public function __construct(
        private string $clientId,
        #[\SensitiveParameter]
        private string $clientSecret,
        private string $redirectUri,
        private Clock $clock,
        private ?\Closure $post = null,
    ) {}

    public function authorizationUrl(string $state, string $nonce, string $verifier, string $lang): string
    {
        return self::AUTHORIZE . '?' . http_build_query([
            'client_id' => $this->clientId,
            'redirect_uri' => $this->redirectUri,
            'response_type' => 'code',
            'scope' => 'openid email',
            'state' => $state,
            'nonce' => $nonce,
            'code_challenge' => self::base64Url(hash('sha256', $verifier, true)),
            'code_challenge_method' => 'S256',
            // Sur un appareil partagé, chacun choisit son compte.
            'prompt' => 'select_account',
            'hl' => $lang,
        ], '', '&', PHP_QUERY_RFC3986);
    }

    /** @throws \RuntimeException si Google refuse le code ou si sa réponse ne nous est pas destinée */
    public function identity(string $code, string $nonce, string $verifier): GoogleIdentity
    {
        $answer = ($this->post ?? self::curl(...))(self::TOKEN, [
            'client_id' => $this->clientId,
            'client_secret' => $this->clientSecret,
            'code' => $code,
            'code_verifier' => $verifier,
            'grant_type' => 'authorization_code',
            'redirect_uri' => $this->redirectUri,
        ]);
        $data = json_decode($answer, true);
        $token = \is_array($data) ? $data['id_token'] ?? null : null;
        if (!\is_string($token)) {
            $error = \is_array($data) && \is_string($data['error'] ?? null) ? $data['error'] : 'réponse illisible';
            throw new \RuntimeException('Google a refusé le code : ' . $error);
        }

        return $this->read($token, $nonce);
    }

    /**
     * Le jeton arrive de Google lui-même, par une liaison TLS vérifiée : OpenID Connect (§ 3.1.3.7) dispense alors d'en
     * contrôler la signature. Tout le reste l'est : émetteur, destinataire, échéance, demande d'origine.
     */
    private function read(string $token, string $nonce): GoogleIdentity
    {
        $claims = json_decode((string) base64_decode(strtr(explode('.', $token)[1] ?? '', '-_', '+/'), true), true);
        if (!\is_array($claims)) {
            throw new \RuntimeException('Jeton de Google illisible.');
        }
        ['iss' => $issuer, 'aud' => $audience, 'exp' => $expires, 'nonce' => $asked, 'sub' => $id, 'email' => $email, 'email_verified' => $verified, 'hd' => $domain]
            = $claims + array_fill_keys(['iss', 'aud', 'exp', 'nonce', 'sub', 'email', 'email_verified', 'hd'], null);
        $fault = match (true) {
            !\in_array($issuer, self::ISSUERS, true) => 'émetteur',
            $audience !== $this->clientId => 'destinataire',
            !\is_int($expires) || $expires <= $this->clock->now()->getTimestamp() => 'échéance',
            !\is_string($asked) || !hash_equals($nonce, $asked) => 'demande d’origine',
            !\is_string($id) || preg_match('/\A[\x21-\x7e]{1,255}\z/', $id) !== 1 => 'identifiant',
            !\is_string($email) || $verified !== true => 'adresse non vérifiée',
            default => null,
        };
        if ($fault !== null) {
            throw new \RuntimeException('Jeton de Google refusé : ' . $fault);
        }

        return new GoogleIdentity($id, $email, str_ends_with(strtolower($email), '@gmail.com') || (\is_string($domain) && $domain !== ''));
    }

    public static function base64Url(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }

    /** @param array<string, string> $fields */
    private static function curl(string $url, array $fields): string
    {
        $curl = curl_init($url);
        if ($curl === false) {
            throw new \RuntimeException('cURL indisponible.');
        }
        curl_setopt_array($curl, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => http_build_query($fields, '', '&'),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => 10,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
        ]);
        $answer = curl_exec($curl);
        if (!\is_string($answer)) {
            throw new \RuntimeException('Google injoignable : ' . curl_error($curl));
        }

        return $answer;
    }
}
