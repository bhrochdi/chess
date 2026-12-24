<?php

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use LeCercle\Infra\Infrastructure;
use LeCercle\Infra\Link\GameTournamentServices;
use LeCercle\Infra\Academy\PdoLessons;
use LeCercle\Infra\Pages\BlogLibrary;
use LeCercle\Infra\Pages\Language;
use LeCercle\Infra\Pages\LiveData;
use LeCercle\Infra\Pages\PageLayout;
use LeCercle\Infra\Pages\PublicSite;
use LeCercle\Infra\Pages\ShareCard;
use LeCercle\Infra\Pages\Sitemap;
use LeCercle\Infra\Pages\SiteUrl;

// Pages publiques (tournois, leçons, aide, confidentialité, conditions) et plan du site, en lecture seule. Apache y mène les adresses
// /tournoi, /lecon, /aide, /confidentialite, /conditions, leurs versions anglaises sous /en et /sitemap.xml (AliasMatch dans le vhost, réécriture sur OVH : voir README), la page
// se déduit de l'adresse demandée ; l'application, elle, reste servie par public/index.html.
ini_set('display_errors', '0');
header_remove('X-Powered-By');

$send = static function (int $status, string $type, string $body, string $cache): void {
    http_response_code($status);
    header('Content-Type: ' . $type);
    header('Cache-Control: ' . $cache);
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header('Referrer-Policy: same-origin');
    header("Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self' https://fonts.googleapis.com; "
        . "font-src https://fonts.gstatic.com; img-src 'self' data:; object-src 'none'; base-uri 'self'; form-action 'self'; frame-ancestors 'none'");
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'HEAD') {
        echo $body;
    }
};

if (!\in_array($_SERVER['REQUEST_METHOD'] ?? '', ['GET', 'HEAD'], true)) {
    header('Allow: GET, HEAD');
    $send(405, 'text/plain; charset=utf-8', "Méthode non autorisée.\n", 'no-store');
    exit;
}

try {
    $infra = Infrastructure::fromGlobals(__DIR__ . '/config.php');
    $site = SiteUrl::fromServer($_SERVER);
    $services = new GameTournamentServices($infra);
    $cards = new ShareCard(__DIR__ . '/../public/img/le-cercle-partage.jpg', __DIR__ . '/../content/share/BricolageGrotesque-Regular.ttf', __DIR__ . '/../content/share/BricolageGrotesque-ExtraBold.ttf');
    $data = static fn(Language $lang): LiveData => new LiveData(
        $services->tournaments(),
        $services->games(),
        new PdoLessons($infra->pdo()),
        __DIR__ . '/../public/index.html',
        new BlogLibrary(__DIR__ . '/../content/blog', $lang),
        $lang === Language::French ? null : __DIR__ . '/../public/js/i18n/' . $lang->value . '.js',
        $lang,
        __DIR__ . '/../content/legal',
    );
    $route = trim((string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH), '/');

    if ($route === 'sitemap.xml') {
        $send(200, 'application/xml; charset=utf-8', (new Sitemap($data(Language::French), $site, $data(Language::English)))->xml(), 'public, max-age=3600');
        exit;
    }

    // Image de partage d'une partie, d'un tournoi ou d'un article : /og/<genre>/<identifiant>.jpg, /og/en/… en anglais
    if (preg_match('#\Aog/(en/)?([a-z]+/[A-Za-z0-9_-]+)\.jpg\z#', $route, $m) === 1) {
        $lang = $m[1] === '' ? Language::French : Language::English;
        $text = $cards->available() ? (new PublicSite($data($lang), $site, true, $lang))->card($m[2]) : null;
        if ($text === null) {
            $send(404, 'text/plain; charset=utf-8', "Image introuvable.\n", 'no-store');
            exit;
        }
        $send(200, 'image/jpeg', $cards->jpeg($text['kicker'], $text['title'], $text['subtitle']), 'public, max-age=600');
        exit;
    }
    [$lang, $wanted] = Language::ofRoute($route);
    $pages = new PublicSite($data($lang), $site, $cards->available(), $lang);
    $page = ($wanted === null ? null : $pages->page($wanted)) ?? $pages->notFound();
    $send($page->status, 'text/html; charset=utf-8', (new PageLayout($site))->render($page), $page->status === 200 ? 'public, max-age=300' : 'no-store');
} catch (\Throwable $e) {
    error_log($e::class . ': ' . $e->getMessage());
    $send(500, 'text/plain; charset=utf-8', "Service momentanément indisponible.\n", 'no-store');
}
