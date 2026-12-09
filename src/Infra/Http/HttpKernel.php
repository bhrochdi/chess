<?php

declare(strict_types=1);

namespace LeCercle\Infra\Http;

use LeCercle\Infra\Infrastructure;

/**
 * Noyau des points d'entrée api/*.php : POST uniquement, corps JSON, routage
 * par action ; toute exception passe par l'ExceptionMapper.
 */
final class HttpKernel
{
    public const MAX_BYTES = 65_536;

    public function __construct(private readonly ExceptionMapper $errors) {}

    /** @param \Closure(): ActionRouter $routes construites dans la zone protégée (base indisponible → 500 JSON) */
    public function handle(
        string $method,
        string $body,
        \Closure $routes,
        string $contentType = 'application/json',
        string $fetchSite = '',
        string $origin = '',
        string $expectedOrigin = '',
    ): JsonResponse {
        try {
            if ($method !== 'POST') {
                throw new HttpException(405, 'Méthode non autorisée : POST requis.');
            }
            // Refuser les envois directs de formulaires et les requêtes issues d'autres origines.
            if (($fetchSite !== '' && !\in_array($fetchSite, ['same-origin', 'none'], true))
                || ($origin !== '' && strcasecmp($origin, $expectedOrigin) !== 0)) {
                throw new HttpException(403, 'Origine de la requête refusée.');
            }
            if (strtolower(trim(explode(';', $contentType, 2)[0])) !== 'application/json') {
                throw new HttpException(415, 'Le type application/json est requis.');
            }
            if (\strlen($body) > self::MAX_BYTES) {
                throw new HttpException(413, 'Requête trop volumineuse.');
            }
            $request = JsonRequest::fromBody($body);

            return $routes()->dispatch($request);
        } catch (\Throwable $e) {
            return $this->errors->toResponse($e);
        }
    }

    /** @param \Closure(): ActionRouter $routes */
    public static function serve(\Closure $routes): void
    {
        ini_set('display_errors', '0');
        header_remove('X-Powered-By');
        set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
            if ((error_reporting() & $severity) === 0) {
                return false;
            }

            throw new \ErrorException($message, 0, $severity, $file, $line);
        });

        $method = $_SERVER['REQUEST_METHOD'] ?? '';
        $kernel = new self(new ExceptionMapper(static function (string $line): void {
            error_log($line);
        }));
        $kernel->handle(
            \is_string($method) ? $method : '',
            file_get_contents('php://input', false, null, 0, self::MAX_BYTES + 1) ?: '',
            $routes,
            (string) ($_SERVER['CONTENT_TYPE'] ?? ''),
            (string) ($_SERVER['HTTP_SEC_FETCH_SITE'] ?? ''),
            (string) ($_SERVER['HTTP_ORIGIN'] ?? ''),
            (Infrastructure::isHttps($_SERVER) ? 'https://' : 'http://') . (string) ($_SERVER['HTTP_HOST'] ?? ''),
        )->send();
    }
}
