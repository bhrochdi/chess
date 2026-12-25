<?php

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use LeCercle\Chess\AttackDetector;
use LeCercle\Chess\MoveGenerator;
use LeCercle\Chess\SanFormatter;
use LeCercle\Infra\Infrastructure;
use LeCercle\Infra\Link\GameTournamentServices;
use LeCercle\Infra\Academy\PdoLessons;
use LeCercle\Infra\Pages\BlogLibrary;
use LeCercle\Infra\Pages\Language;
use LeCercle\Infra\Pages\LiveData;
use LeCercle\Infra\Pages\Page;
use LeCercle\Infra\Pages\PageLayout;
use LeCercle\Infra\Pages\PublicSite;
use LeCercle\Infra\Pages\ShareCard;
use LeCercle\Infra\Pages\Sitemap;
use LeCercle\Infra\Pages\SiteUrl;
use LeCercle\Infra\Puzzle\FileSolutionMemo;
use LeCercle\Infra\Puzzle\JsonPuzzleCatalogue;
use LeCercle\Infra\Puzzle\PdoSolveRepository;
use LeCercle\Puzzle\MateSolver;
use LeCercle\Puzzle\PuzzleService;

// Pages publiques (problème du jour, tournois, leçons, aide, confidentialité, conditions) et plan du site, en lecture seule. Apache y mène les adresses
// /probleme, /tournoi, /lecon, /aide, /confidentialite, /conditions, leurs versions anglaises sous /en, /sitemap.xml et toute adresse sans
// fichier (AliasMatch et FallbackResource dans le vhost, réécriture sur un mutualisé : voir README) ; la page se déduit de
// l'adresse demandée. L'application, elle, reste servie par public/index.html.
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

$sendPage = static function (Page $page, SiteUrl $site, int $maxAge = 300) use ($send): void {
    $send($page->status, 'text/html; charset=utf-8', (new PageLayout($site))->render($page), $page->status === 200 ? 'public, max-age=' . $maxAge : 'no-store');
};

try {
    $path = (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH);
    $route = trim($path, '/');
    $site = SiteUrl::fromServer($_SERVER);
    [$lang, $wanted] = Language::ofRoute($route);
    // Une adresse qui n'est celle d'aucune page n'ouvre pas la base : c'est là que mènent les robots qui cherchent des failles.
    $image = preg_match('#\Aog/(en/)?([a-z]+/[A-Za-z0-9_-]+)\.jpg\z#', $route, $m) === 1;
    if ($route !== 'sitemap.xml' && !$image && ($wanted === null || Language::English->path($wanted) === null)) {
        $sendPage(PublicSite::missing($lang), $site);
        exit;
    }

    $infra = Infrastructure::fromGlobals(__DIR__ . '/config.php');
    $services = new GameTournamentServices($infra);
    $cards = new ShareCard(__DIR__ . '/../public/img/le-cercle-partage.jpg', __DIR__ . '/../content/share/BricolageGrotesque-Regular.ttf', __DIR__ . '/../content/share/BricolageGrotesque-ExtraBold.ttf');
    $moves = new MoveGenerator(new AttackDetector());
    $puzzles = new PuzzleService(
        new JsonPuzzleCatalogue(__DIR__ . '/../content/puzzles/catalogue.json'),
        new PdoSolveRepository($infra->pdo()),
        new MateSolver($moves),
        $moves,
        new SanFormatter($moves),
        $infra->access(),
        $infra->clock(),
    );
    // Le problème du jour change à minuit UTC : aucun cache ne garde sa page, ni le plan du site qui la date, au-delà.
    $untilMidnight = 86400 - time() % 86400;
    $data = static fn(Language $lang): LiveData => new LiveData(
        $services->tournaments(),
        $services->games(),
        new PdoLessons($infra->pdo()),
        $puzzles,
        new FileSolutionMemo(sys_get_temp_dir() . '/le-cercle-veille-' . hash('crc32b', __DIR__) . '.json'),
        __DIR__ . '/../public/index.html',
        new BlogLibrary(__DIR__ . '/../content/blog', $lang),
        $lang === Language::French ? null : __DIR__ . '/../public/js/i18n/' . $lang->value . '.js',
        $lang,
        __DIR__ . '/../content/legal',
    );

    if ($route === 'sitemap.xml') {
        $send(200, 'application/xml; charset=utf-8', (new Sitemap($data(Language::French), $site, $data(Language::English)))->xml(), 'public, max-age=' . min(3600, $untilMidnight));
        exit;
    }

    // Image de partage d'une partie, d'un tournoi ou d'un article : /og/<genre>/<identifiant>.jpg, /og/en/… en anglais
    if ($image) {
        $lang = $m[1] === '' ? Language::French : Language::English;
        $text = $cards->available() ? (new PublicSite($data($lang), $site, true, $lang))->card($m[2]) : null;
        if ($text === null) {
            $send(404, 'text/plain; charset=utf-8', "Image introuvable.\n", 'no-store');
            exit;
        }
        $send(200, 'image/jpeg', $cards->jpeg($text['kicker'], $text['title'], $text['subtitle']), 'public, max-age=600');
        exit;
    }
    $pages = new PublicSite($data($lang), $site, $cards->available(), $lang);
    $page = $pages->page((string) $wanted) ?? $pages->notFound();
    // Une seule adresse par page : la barre finale renvoie à l'adresse sans barre.
    if ($page->status === 200 && str_ends_with($path, '/') && $page->path !== '/') {
        $query = (string) ($_SERVER['QUERY_STRING'] ?? '');
        header('Location: ' . $site->to($page->path) . ($query === '' ? '' : '?' . $query));
        $send(301, 'text/plain; charset=utf-8', '', 'public, max-age=300');
        exit;
    }
    $sendPage($page, $site, $wanted === 'probleme' ? min(300, $untilMidnight) : 300);
} catch (\Throwable $e) {
    error_log($e::class . ': ' . $e->getMessage());
    $send(500, 'text/plain; charset=utf-8', "Service momentanément indisponible.\n", 'no-store');
}
