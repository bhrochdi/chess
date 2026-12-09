<?php

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use LeCercle\Infra\Infrastructure;
use LeCercle\Infra\Link\GameTournamentServices;
use LeCercle\Infra\Academy\PdoLessons;
use LeCercle\Infra\Pages\BlogLibrary;
use LeCercle\Infra\Pages\LiveData;
use LeCercle\Infra\Pages\PageLayout;
use LeCercle\Infra\Pages\PublicSite;
use LeCercle\Infra\Pages\Sitemap;
use LeCercle\Infra\Pages\SiteUrl;

// Pages publiques (tournois, leçons, aide) et plan du site, en lecture seule. Apache y mène les adresses
// /tournoi, /lecon, /aide et /sitemap.xml (AliasMatch dans le vhost, réécriture sur OVH : voir README), la page
// se déduit de l'adresse demandée ; l'application, elle, reste servie par public/index.html.
ini_set('display_errors', '0');
header_remove('X-Powered-By');

$send = static function (int $status, string $type, string $body, string $cache): void {
    http_response_code($status);
    header('Content-Type: ' . $type . '; charset=utf-8');
    header('Cache-Control: ' . $cache);
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header('Referrer-Policy: same-origin');
    header("Content-Security-Policy: default-src 'self'; script-src 'none'; style-src 'self' https://fonts.googleapis.com; "
        . "font-src https://fonts.gstatic.com; img-src 'self' data:; object-src 'none'; base-uri 'self'; form-action 'self'; frame-ancestors 'none'");
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'HEAD') {
        echo $body;
    }
};

if (!\in_array($_SERVER['REQUEST_METHOD'] ?? '', ['GET', 'HEAD'], true)) {
    header('Allow: GET, HEAD');
    $send(405, 'text/plain', "Méthode non autorisée.\n", 'no-store');
    exit;
}

try {
    $infra = Infrastructure::fromGlobals(__DIR__ . '/config.php');
    $site = SiteUrl::fromServer($_SERVER);
    $data = new LiveData(
        (new GameTournamentServices($infra))->tournaments(),
        new PdoLessons($infra->pdo()),
        __DIR__ . '/../public/index.html',
        new BlogLibrary(__DIR__ . '/../content/blog'),
    );
    $route = trim((string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH), '/');

    if ($route === 'sitemap.xml') {
        $send(200, 'application/xml', (new Sitemap($data, $site))->xml(), 'public, max-age=3600');
        exit;
    }
    $pages = new PublicSite($data, $site);
    $page = $pages->page($route) ?? $pages->notFound();
    $send($page->status, 'text/html', (new PageLayout($site))->render($page), $page->status === 200 ? 'public, max-age=300' : 'no-store');
} catch (\Throwable $e) {
    error_log($e::class . ': ' . $e->getMessage());
    $send(500, 'text/plain', "Service momentanément indisponible.\n", 'no-store');
}
