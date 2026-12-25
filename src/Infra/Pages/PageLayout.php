<?php

declare(strict_types=1);

namespace LeCercle\Infra\Pages;

/** Gabarit commun des pages publiques : balises de référencement et de partage, puis le contenu de la page. */
final readonly class PageLayout
{
    private const IMAGE = '/img/le-cercle-partage.jpg';

    public function __construct(private SiteUrl $site) {}

    public static function e(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    public function render(Page $page): string
    {
        $e = self::e(...);
        $lang = $page->lang;
        $t = static fn(string $text): string => self::e($lang->tx($text));
        $app = static fn(string $fragment): string => self::e($lang->app($fragment));
        $url = $this->site->to($page->path);
        $image = $this->site->to($page->image ?? self::IMAGE);
        $title = $page->title . ' — Le Cercle';
        $robots = $page->indexable ? '' : "<meta name=\"robots\" content=\"noindex, follow\">\n";
        $imageAlt = $t('Le Cercle, club d’échecs en ligne. Un cavalier d’ivoire devant un grand triangle bleu cobalt.');
        ['tags' => $languageTags, 'links' => $languageLinks] = $this->languages($page);
        $menu = '';
        foreach (['tournoi' => $t('Tournois'), 'blog' => $t('Blog'), 'aide' => $t('Aide')] as $section => $label) {
            $menu .= '<li><a href="' . $lang->path($section) . '">' . $label . "</a></li>\n          ";
        }
        $ld = '';
        foreach ($page->jsonLd as $data) {
            // JSON_HEX_TAG : aucune séquence « </script> » ne peut sortir du bloc, quel que soit le contenu.
            $ld .= '<script type="application/ld+json">'
                . json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_THROW_ON_ERROR)
                . "</script>\n";
        }

        $home = $lang->path('');
        $learn = $lang->path('lecon');
        // Sur téléphone, il ne reste que le premier mot.
        $puzzle = strtr($t('Problème<1> du jour</1>'), ['&lt;1&gt;' => '<span class="nav-long">', '&lt;/1&gt;' => '</span>']);

        return <<<HTML
            <!DOCTYPE html>
            <html lang="{$lang->value}">
            <head>
            <meta charset="UTF-8">
            <meta name="viewport" content="width=device-width, initial-scale=1.0">
            <title>{$e($title)}</title>
            <meta name="description" content="{$e($page->description)}">
            {$robots}<link rel="canonical" href="{$e($url)}">
            {$languageTags}
            <meta property="og:type" content="{$e($page->ogType)}">
            <meta property="og:site_name" content="Le Cercle">
            <meta property="og:locale" content="{$lang->locale()}">
            <meta property="og:url" content="{$e($url)}">
            <meta property="og:title" content="{$e($title)}">
            <meta property="og:description" content="{$e($page->description)}">
            <meta property="og:image" content="{$e($image)}">
            <meta property="og:image:width" content="1200">
            <meta property="og:image:height" content="630">
            <meta property="og:image:alt" content="{$imageAlt}">
            <meta name="twitter:card" content="summary_large_image">
            <meta name="twitter:title" content="{$e($title)}">
            <meta name="twitter:description" content="{$e($page->description)}">
            <meta name="twitter:image" content="{$e($image)}">
            <meta name="twitter:image:alt" content="{$imageAlt}">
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
              <a class="brand" href="{$home}" title="{$t('Retour à l’accueil')}"><img class="club-logo" src="/img/logo.svg" alt="Le Cercle" width="162" height="44">
                <img class="club-logo club-logo-night" src="/img/logo-blanc.svg" alt="Le Cercle" width="162" height="44"></a>
              <nav aria-label="{$t('Navigation principale')}">
                <a href="{$app('')}">{$t('Jouer')}</a>
                <a href="{$lang->path('probleme')}">{$puzzle}</a>
                <a href="{$learn}">{$t('Apprendre')}</a>
                <a href="{$app('#/club')}">{$t('Club')}</a>
              </nav>
              <details class="more">
                <summary aria-label="{$t('Plus : tournois, blog et aide')}"><svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true" focusable="false"><circle cx="5" cy="12" r="1"/><circle cx="12" cy="12" r="1"/><circle cx="19" cy="12" r="1"/></svg></summary>
                <ul>
                  {$menu}{$languageLinks}
                </ul>
              </details>
            </header>
            <main>
            {$page->bodyHtml}
            </main>
            <script src="/js/page-share.js" defer></script>
            <script src="/js/analytics.js" defer></script>
            <footer class="site-foot">
              <p>{$t('Le Cercle, club d’échecs en ligne : jouer contre l’ordinateur, à deux ou en ligne, tournois et leçons. Sans inscription pour jouer.')}</p>
              <ul class="site-links"><li><a href="{$lang->path('confidentialite')}">{$t('Confidentialité')}</a></li><li><a href="{$lang->path('conditions')}">{$t('Conditions d’utilisation')}</a></li>{$languageLinks}</ul>
            </footer>
            </body>
            </html>
            HTML . "\n";
    }

    /**
     * La page dans ses autres langues : balises hreflang pour les moteurs de recherche, liens pour le lecteur. Une page
     * sans traduction mène à l'accueil de l'autre langue.
     *
     * @return array{tags: string, links: string}
     */
    private function languages(Page $page): array
    {
        $alternates = $page->alternates === [] ? [$page->lang->value => $page->path] : $page->alternates;
        // Un lecteur d'une troisième langue reçoit l'anglais.
        if (isset($alternates[Language::English->value]) && \count($alternates) > 1) {
            $alternates['x-default'] = $alternates[Language::English->value];
        }
        $tags = [];
        foreach ($alternates as $code => $path) {
            $tags[] = '<link rel="alternate" hreflang="' . $code . '" href="' . self::e($this->site->to($path)) . '">';
        }
        $links = '';
        foreach (Language::cases() as $other) {
            if ($other === $page->lang) {
                continue;
            }
            $path = $page->alternates[$other->value] ?? $other->path('');
            // L'application s'ouvre dans la langue gardée par le navigateur : l'accueil français la redemande.
            $links .= '<li><a href="' . self::e($path === '/' ? '/?lang=fr' : (string) $path) . '" lang="' . $other->value
                . '" hreflang="' . $other->value . '">' . $other->label() . '</a></li>';
        }

        return ['tags' => implode("\n", $tags), 'links' => $links];
    }
}
