<?php

declare(strict_types=1);

namespace LeCercle\Infra\Pages;

/** Gabarit commun des pages publiques : balises de référencement et de partage, puis le contenu de la page. */
final readonly class PageLayout
{
    private const IMAGE = '/img/le-cercle-partage.jpg';
    private const IMAGE_ALT = 'Le Cercle, club d’échecs en ligne. Un cavalier d’ivoire devant un grand triangle bleu cobalt.';

    public function __construct(private SiteUrl $site) {}

    public static function e(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    public function render(Page $page): string
    {
        $e = self::e(...);
        $url = $this->site->to($page->path);
        $image = $this->site->to($page->image ?? self::IMAGE);
        $title = $page->title . ' — Le Cercle';
        $robots = $page->indexable ? '' : "<meta name=\"robots\" content=\"noindex, follow\">\n";
        $ld = '';
        foreach ($page->jsonLd as $data) {
            // JSON_HEX_TAG : aucune séquence « </script> » ne peut sortir du bloc, quel que soit le contenu.
            $ld .= '<script type="application/ld+json">'
                . json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_THROW_ON_ERROR)
                . "</script>\n";
        }

        return <<<HTML
            <!DOCTYPE html>
            <html lang="fr">
            <head>
            <meta charset="UTF-8">
            <meta name="viewport" content="width=device-width, initial-scale=1.0">
            <title>{$e($title)}</title>
            <meta name="description" content="{$e($page->description)}">
            {$robots}<link rel="canonical" href="{$e($url)}">
            <link rel="alternate" hreflang="fr" href="{$e($url)}">
            <meta property="og:type" content="{$e($page->ogType)}">
            <meta property="og:site_name" content="Le Cercle">
            <meta property="og:locale" content="fr_FR">
            <meta property="og:url" content="{$e($url)}">
            <meta property="og:title" content="{$e($title)}">
            <meta property="og:description" content="{$e($page->description)}">
            <meta property="og:image" content="{$e($image)}">
            <meta property="og:image:width" content="1200">
            <meta property="og:image:height" content="630">
            <meta property="og:image:alt" content="{$e(self::IMAGE_ALT)}">
            <meta name="twitter:card" content="summary_large_image">
            <meta name="twitter:title" content="{$e($title)}">
            <meta name="twitter:description" content="{$e($page->description)}">
            <meta name="twitter:image" content="{$e($image)}">
            <meta name="twitter:image:alt" content="{$e(self::IMAGE_ALT)}">
            <link rel="icon" href="/favicon.ico" sizes="48x48">
            <link rel="icon" href="/img/logo-marque.svg" type="image/svg+xml" sizes="any">
            <link rel="icon" href="/img/favicon-32.png" type="image/png" sizes="32x32">
            <link rel="icon" href="/img/favicon-96.png" type="image/png" sizes="96x96">
            <link rel="icon" href="/img/favicon-192.png" type="image/png" sizes="192x192">
            <link rel="apple-touch-icon" href="/img/apple-touch-icon.png">
            <meta name="theme-color" content="#f8f3ed">
            <link rel="preconnect" href="https://fonts.googleapis.com">
            <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
            <link href="https://fonts.googleapis.com/css2?family=Bricolage+Grotesque:opsz,wght@12..96,600;12..96,700&family=Geist:wght@400;500;600&display=swap" rel="stylesheet">
            <link rel="stylesheet" href="/css/tokens.css">
            <link rel="stylesheet" href="/css/pages.css">
            <script src="/js/theme.js"></script>
            {$ld}</head>
            <body>
            <header class="site-head">
              <a class="brand" href="/" title="Retour à l’accueil"><img class="club-logo" src="/img/logo.svg" alt="Le Cercle" width="162" height="44">
                <img class="club-logo club-logo-night" src="/img/logo-blanc.svg" alt="Le Cercle" width="162" height="44"></a>
              <nav aria-label="Navigation principale">
                <a href="/">Jouer</a>
                <a href="/#/probleme">Problème<span class="nav-long"> du jour</span></a>
                <a href="/lecon">Apprendre</a>
                <a href="/#/club">Club</a>
              </nav>
              <details class="more">
                <summary aria-label="Plus : tournois, blog et aide"><svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true" focusable="false"><circle cx="5" cy="12" r="1"/><circle cx="12" cy="12" r="1"/><circle cx="19" cy="12" r="1"/></svg></summary>
                <ul>
                  <li><a href="/tournoi">Tournois</a></li>
                  <li><a href="/blog">Blog</a></li>
                  <li><a href="/aide">Aide</a></li>
                </ul>
              </details>
            </header>
            <main>
            {$page->bodyHtml}
            </main>
            <script src="/js/page-share.js" defer></script>
            <script src="/js/analytics.js" defer></script>
            <footer class="site-foot">
              <p>Le Cercle, club d’échecs en ligne : jouer contre l’ordinateur, à deux ou en ligne, tournois et leçons. Sans inscription pour jouer.</p>
            </footer>
            </body>
            </html>
            HTML . "\n";
    }
}
