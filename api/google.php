<?php

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use LeCercle\Infra\Http\Api\GoogleController;
use LeCercle\Infra\Infrastructure;
use LeCercle\Infra\User\UserServices;

// Connexion avec Google : ?debut=1 envoie le joueur chez Google, qui le renvoie ici avec un code. Adresse déclarée chez
// Google (« URI de redirection autorisé ») : la changer ici sans la changer là-bas coupe la connexion.
ini_set('display_errors', '0');
header_remove('X-Powered-By');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
    http_response_code(405);
    header('Allow: GET');
    exit;
}

$secure = Infrastructure::isHttps($_SERVER);
try {
    $infra = Infrastructure::fromGlobals(__DIR__ . '/config.php');
    $services = new UserServices($infra, $_SERVER);
    [$location, $cookie] = (new GoogleController(
        $services->googleClient(),
        $services->google(...),
        $infra->throttle(),
        $infra->clock(),
        $services->clientAddress(),
        static function (string $line): void {
            error_log($line);
        },
    ))->handle($_GET, $_COOKIE[GoogleController::COOKIE] ?? null);
} catch (\Throwable $e) {
    error_log($e::class . ': ' . $e->getMessage());
    [$location, $cookie] = ['/#/google/echec', ''];
}
// Lax : Google renvoie le joueur par une navigation, le cookie revient donc avec lui.
setcookie(GoogleController::COOKIE, $cookie, [
    'expires' => $cookie === '' ? 1 : time() + GoogleController::COOKIE_SECONDS,
    'path' => '/api/google.php', 'secure' => $secure, 'httponly' => true, 'samesite' => 'Lax',
]);
header('Location: ' . $location, true, 302);
