<?php

declare(strict_types=1);

namespace LeCercle\Infra\Pages;

use LeCercle\Shared\MemberRef;

/**
 * Les pages publiques, lisibles sans compte ni JavaScript : liste et fiche des tournois, leçons de l'Académie
 * (texte entier ; les jouer reste réservé aux comptes), problème du jour, blog, aide et questions fréquentes,
 * confidentialité et conditions d'utilisation.
 * Chaque page ouvre l'application à la même ressource, par son adresse en « #/ », et dans la même langue. L'accueil
 * n'est ici qu'en anglais, le français étant l'application elle-même.
 */
final readonly class PublicSite
{
    /** Dernière mise à jour affichée en tête de chaque texte, et donnée au plan du site : à changer avec lui, dans les deux langues à la fois. */
    public const LEGAL_UPDATED = ['confidentialite' => '2026-12-24', 'conditions' => '2026-12-24'];

    /**
     * Dernier changement de ce que montre la page d'une leçon, par langue : à changer quand la page, ou la traduction des
     * leçons, change. Le plan du site donne cette date, ou celle de la leçon si l'administration l'a modifiée depuis.
     */
    public const LESSONS_UPDATED = ['fr' => '2026-12-25', 'en' => '2026-12-25'];

    public function __construct(
        private PublicData $data,
        private SiteUrl $site,
        private bool $cards = false,
        private Language $lang = Language::French,
    ) {}

    /** @param string $route page sans « / » initial ni final, sous son nom français (« tournoi/t1 ») ; null si aucune ne correspond */
    public function page(string $route): ?Page
    {
        $parts = $route === '' ? [] : explode('/', $route);
        $id = $parts[1] ?? null;
        if ($id !== null && preg_match('/\A[A-Za-z0-9_-]{1,64}\z/', $id) !== 1) {
            return null;
        }

        if ($parts === [] ? $this->lang === Language::French : $this->lang->path($route) === null) {
            return null;
        }

        return match (true) {
            $parts === [] => $this->home(),
            $parts === ['tournoi'] => $this->tournamentList(),
            \count($parts) === 2 && $parts[0] === 'tournoi' => $this->tournament((string) $id),
            $parts === ['probleme'] => $this->puzzle(),
            $parts === ['lecon'] => $this->lessonList(),
            \count($parts) === 2 && $parts[0] === 'lecon' => $this->lesson((string) $id),
            $parts === ['blog'] => $this->blogList(),
            count($parts) === 2 && $parts[0] === 'blog' => $this->article((string) $id),
            \count($parts) === 2 && $parts[0] === 'partie' => $this->game((string) $id),
            $parts === ['aide'] => $this->help(),
            $parts === ['confidentialite'], $parts === ['conditions'] => $this->legal($parts[0]),
            default => null,
        };
    }

    /**
     * Textes de l'image de partage d'une page (« partie/abc », « tournoi/t1 », « blog/slug », ou « site/accueil » hors du
     * français, dont l'image fixe porte le texte) : le serveur les tire de ses données, la requête n'apporte que l'identifiant.
     *
     * @return array{kicker: string, title: string, subtitle: string}|null
     */
    public function card(string $route): ?array
    {
        $parts = explode('/', $route);
        if (\count($parts) !== 2 || preg_match('/\A[A-Za-z0-9_-]{1,64}\z/', $parts[1]) !== 1) {
            return null;
        }

        return match ($parts[0]) {
            'site' => $parts[1] !== 'accueil' || $this->lang === Language::French ? null : [
                'kicker' => $this->lang->tx('Club d’échecs en ligne, gratuit'),
                'title' => $this->lang->tx('Joue aux échecs, tout de suite.'),
                'subtitle' => $this->lang->tx('Contre l’ordinateur, un ami ou le club'),
            ],
            'partie' => ($g = $this->data->game($parts[1])) === null ? null : $this->gameCard($g),
            'tournoi' => ($t = $this->data->tournament($parts[1])) === null ? null : [
                'kicker' => $this->lang->tx('Tournoi') . ' · ' . ($this->format((string) $t['format']) ?? $this->lang->tx('Échecs')),
                'title' => (string) $t['name'],
                'subtitle' => ($this->status((string) $t['status']) ?? '') . ' · ' . $this->players(\count($t['players'])),
            ],
            'blog' => ($a = $this->data->article($parts[1])) === null ? null : [
                'kicker' => $this->lang->tx('Le blog du Cercle'),
                'title' => $a['title'],
                'subtitle' => $this->lang->tx('Échecs : guides et conseils'),
            ],
            default => null,
        };
    }

    private function image(string $route): ?string
    {
        return $this->cards ? '/og/' . ($this->lang === Language::French ? '' : $this->lang->value . '/') . $route . '.jpg' : null;
    }

    /** Image d'une page sans sujet propre : null en français, qui a l'image fixe du site. */
    private function siteImage(): ?string
    {
        return $this->lang === Language::French ? null : $this->image('site/accueil');
    }

    /** @return array<string, string> la même page dans chaque langue où elle existe, code → adresse */
    private static function alternates(string $page): array
    {
        $paths = [];
        foreach (Language::cases() as $lang) {
            $path = $lang->path($page);
            if ($path !== null) {
                $paths[$lang->value] = $path;
            }
        }

        return $paths;
    }

    /**
     * La même chose pour une page qui a un nom propre à chaque langue : article, leçon.
     *
     * @param array<string, string> $names code de langue → nom dans l'adresse
     * @return array<string, string>
     */
    private static function named(string $section, array $names): array
    {
        $paths = [];
        foreach ($names as $code => $name) {
            $paths[$code] = (string) Language::from($code)->path("$section/$name");
        }

        return $paths;
    }

    /**
     * Fil d'Ariane pour les moteurs de recherche : l'accueil, la liste, la page.
     *
     * @return array<string, mixed>
     */
    private function breadcrumb(string $section, string $sectionName, string $name, string $path): array
    {
        $items = [];
        foreach ([['Le Cercle', (string) $this->lang->path('')], [$sectionName, (string) $this->lang->path($section)], [$name, $path]] as $i => [$label, $address]) {
            $items[] = ['@type' => 'ListItem', 'position' => $i + 1, 'name' => $label, 'item' => $this->site->to($address)];
        }

        return ['@context' => 'https://schema.org', '@type' => 'BreadcrumbList', 'itemListElement' => $items];
    }

    public function notFound(): Page
    {
        return self::missing($this->lang);
    }

    /** Page « introuvable » : elle ne lit aucune donnée. */
    public static function missing(Language $lang): Page
    {
        $title = $lang->tx('Page introuvable');
        $text = $lang->tx('Cette page n’existe pas ou n’existe plus.');

        return new Page(
            '/introuvable',
            $title,
            $text,
            "<section class=\"card\"><h1>$title</h1><p>$text</p>"
            . '<p><a class="btn" href="' . $lang->path('') . '">' . $lang->tx('Retour à l’accueil') . '</a></p></section>',
            indexable: false,
            status: 404,
            lang: $lang,
        );
    }

    /** Accueil d'une langue autre que le français : ce qu'on fait sur le site, sans JavaScript, et l'entrée de l'application. */
    private function home(): Page
    {
        $tx = $this->lang->tx(...);
        $app = $this->lang->app(...);
        $item = static fn(string $href, string $title, string $text): string => '<li><h3><a href="' . PageLayout::e($href) . '">'
            . PageLayout::e($title) . '</a></h3><p>' . PageLayout::e($text) . '</p></li>';
        $guides = '';
        foreach ($this->data->articles() as $a) {
            $guides .= $this->articleRow($a);
        }
        $description = $tx('Joue aux échecs en ligne gratuitement : contre l’ordinateur sans compte, avec un ami par un simple lien, ou en tournoi avec le club. Un problème chaque jour.');
        $home = (string) $this->lang->path('');

        return new Page(
            $home,
            $tx('Jouer aux échecs en ligne, gratuitement'),
            $description,
            '<section class="welcome"><div class="welcome-text"><p class="kicker">' . $tx('Club d’échecs en ligne, gratuit') . '</p>'
            . '<h1>' . $tx('Joue aux échecs, tout de suite.') . '</h1>'
            . '<p class="lead">' . $tx('Une partie contre l’ordinateur en un clic, sans compte. Puis un problème chaque jour et des amis à défier.') . '</p>'
            . '<p class="actions"><a class="btn" href="' . PageLayout::e($app('#/jouer/ordinateur/debutant')) . '">' . $tx('Jouer maintenant') . '</a>'
            . '<a class="quiet" href="' . PageLayout::e($app('#/jouer/en-ligne')) . '">' . $tx('ou défier un ami') . '</a></p>'
            . '<p class="hint">' . $tx('Rien à installer : le site se joue dans le navigateur, sur ordinateur comme sur téléphone.') . '</p></div>'
            . '<div class="welcome-visual"><img src="/img/accueil-cavalier.webp" alt="" width="1672" height="546"></div></section>'
            . '<section><h2>' . $tx('Choisis ta partie') . '</h2><ul class="offers">'
            . $item($app('#/jouer/ordinateur'), $tx('Contre l’ordinateur'), $tx('Trois niveaux, Débutant, Club et Maître, avec ou sans pendule. Tu peux reprendre un coup.'))
            . $item($app('#/jouer/en-ligne'), $tx('En ligne avec un ami'), $tx('Crée un défi et envoie son lien : ton ami joue même sans compte.'))
            . $item($app('#/jouer/a-deux'), $tx('À deux sur un écran'), $tx('Un échiquier partagé pour jouer côte à côte, sur une tablette ou un ordinateur.'))
            . $item((string) $this->lang->path('probleme'), $tx('Problème du jour'), $tx('Un mat en deux coups, le même pour tous, renouvelé chaque nuit.'))
            . $item((string) $this->lang->path('tournoi'), $tx('Tournois'), $tx('Toutes rondes, élimination directe ou système suisse, avec un compte gratuit.'))
            . $item((string) $this->lang->path('aide'), $tx('Aide'), $tx('Compte, pendule, règles et notation : les réponses aux questions fréquentes.'))
            . '</ul></section>'
            . ($guides === '' ? '' : '<section><h2>' . $tx('Apprendre avec le blog') . '</h2><ul class="rows">' . $guides . '</ul>'
                . '<p><a class="quiet" href="' . $this->lang->path('lecon') . '">' . $tx('Voir les leçons') . '</a></p></section>'),
            [['@context' => 'https://schema.org', '@type' => 'WebPage', 'name' => $tx('Jouer aux échecs en ligne, gratuitement'), 'description' => $description,
                'inLanguage' => $this->lang->value, 'url' => $this->site->to($home),
                'publisher' => ['@type' => 'Organization', 'name' => 'Le Cercle', 'url' => $this->site->to('/')]]],
            image: $this->siteImage(),
            lang: $this->lang,
            alternates: self::alternates(''),
        );
    }

    private function tournamentList(): Page
    {
        $rows = '';
        foreach ($this->data->tournaments() as $t) {
            $rows .= '<li><a href="' . PageLayout::e((string) $this->lang->path('tournoi/' . $t['id'])) . '">' . PageLayout::e((string) $t['name']) . '</a>'
                . '<span class="meta">' . PageLayout::e($this->summaryLine($t)) . '</span></li>';
        }
        $list = $rows === '' ? '<p>' . $this->lang->tx('Aucun tournoi pour le moment. Reviens bientôt : le club en organise régulièrement.') . '</p>' : "<ul class=\"rows\">$rows</ul>";

        $title = $this->lang->tx('Tournois d’échecs en ligne');

        return new Page(
            (string) $this->lang->path('tournoi'),
            $title,
            $this->lang->tx('Les tournois d’échecs du Cercle : toutes rondes, élimination directe ou système suisse. Inscris-toi et joue en ligne, gratuitement.'),
            "<section class=\"card\"><h1>$title</h1>\n<p>"
            . $this->lang->tx('Le Cercle organise des tournois ouverts à tous les comptes inscrits : toutes rondes, élimination directe ou système suisse.')
            . "</p>\n$list\n</section>" . $this->tournamentRules(),
            image: $this->siteImage(),
            lang: $this->lang,
            alternates: self::alternates('tournoi'),
        );
    }

    /** Comment se joue un tournoi : les règles de docs/architecture/tournois.md, que l'aide de l'application résume aussi. */
    private function tournamentRules(): string
    {
        $tx = $this->lang->tx(...);
        $colon = $this->lang === Language::French ? ' : ' : ': ';

        return '<article class="prose"><h2>' . $tx('Trois formats') . '</h2><ul>'
            . '<li><strong>' . $tx('Toutes rondes') . '</strong>' . $colon . $tx('chacun rencontre tous les autres, une fois. Avec un nombre impair de joueurs, l’un d’eux se repose à chaque ronde, à tour de rôle.') . '</li>'
            . '<li><strong>' . $tx('Élimination directe') . '</strong>' . $colon . $tx('le vainqueur passe à la ronde suivante, le perdant quitte le tournoi. Les premiers inscrits sont têtes de série et ne se croisent pas d’entrée. Une nulle se départage avant la ronde suivante.') . '</li>'
            . '<li><strong>' . $tx('Système suisse') . '</strong>' . $colon . $tx('le nombre de rondes est fixé d’avance et personne n’est éliminé. À chaque ronde, tu affrontes le joueur le mieux classé que tu n’as pas encore rencontré.') . '</li></ul>'
            . '<h2>' . $tx('Les points') . '</h2><p>'
            . $tx('Une victoire vaut 1 point, une nulle un demi-point, une défaite 0. À égalité de points, celui qui a le plus de victoires passe devant. Au système suisse, un joueur sans adversaire pour une ronde marque 1 point ; cela n’arrive qu’une fois à chacun tant que d’autres n’en ont pas eu.') . '</p>'
            . '<h2>' . $tx('S’inscrire et jouer') . '</h2><p>'
            . $tx('Il faut un compte gratuit dont l’adresse e-mail est confirmée : un compte invité ne suffit pas. Ouvre la fiche d’un tournoi et inscris-toi ; tant que les inscriptions sont ouvertes, tu peux changer d’avis.') . '</p><p>'
            . $tx('Au lancement, chaque rencontre devient une partie en ligne, à la cadence du tournoi. La pendule ne part qu’au premier coup des Blancs. Le résultat s’inscrit au classement dès la fin de la partie.') . '</p></article>';
    }

    private function tournament(string $id): ?Page
    {
        $t = $this->data->tournament($id);
        if ($t === null) {
            return null;
        }
        $e = PageLayout::e(...);
        $tx = $this->lang->tx(...);
        $name = (string) $t['name'];
        $path = (string) $this->lang->path('tournoi/' . $id);
        $status = (string) $t['status'];

        $facts = '<dl class="facts">'
            . '<dt>' . $tx('Format') . '</dt><dd>' . $e($this->format((string) $t['format']) ?? (string) $t['format']) . '</dd>'
            . '<dt>' . $tx('Cadence') . '</dt><dd>' . $e($this->clock($t['tc'])) . '</dd>'
            . '<dt>' . $tx('État') . '</dt><dd>' . $e($this->status($status) ?? $status) . '</dd>'
            . '<dt>' . $tx('Joueurs') . '</dt><dd>' . (int) \count($t['players']) . '</dd>';
        if ($t['startedAt'] !== null) {
            $facts .= '<dt>' . $tx('Début') . '</dt><dd><time datetime="' . gmdate('c', intdiv((int) $t['startedAt'], 1000)) . '">'
                . $e($this->lang->day(intdiv((int) $t['startedAt'], 1000))) . '</time></dd>';
        }
        $facts .= '</dl>';

        $standings = '';
        if ($status !== 'inscriptions' && $t['standings'] !== []) {
            $standings = '<h2>' . $tx('Classement') . '</h2><ol class="standing">';
            foreach ($t['standings'] as $row) {
                $standings .= '<li><span>' . $e($this->playerName($row['player'])) . '</span><span class="pts">'
                    . $e($this->lang->txn($row['points'], '{n} pt', '{n} pts')) . '</span></li>';
            }
            $standings .= '</ol>';
        }
        $description = trim((string) $t['description']);
        $about = $description === '' ? '' : '<p>' . $e($description) . '</p>';
        $cta = $status === 'inscriptions' && $t['registrationOpen']
            ? $tx('Je m’inscris au tournoi') : $tx('Voir le tournoi dans l’application');
        $app = '<p><a class="btn" href="' . $e($this->lang->app('#/tournoi/' . $id)) . '">' . $cta . '</a>'
            . '<span class="hint">' . $tx('Un compte gratuit est nécessaire pour s’inscrire ; on joue ensuite sans rien installer.') . '</span></p>';

        $share = ShareLinks::row($this->site->to($path), $tx('Rejoins le tournoi « {0} » sur Le Cercle', $name), $tx('Partager ce tournoi'), $this->lang);
        $summary = $this->format((string) $t['format']) ?? $tx('Tournoi');
        $when = $t['startedAt'] === null ? '' : ' ' . $tx('Débuté le {0}.', $this->lang->day(intdiv((int) $t['startedAt'], 1000)));

        return new Page(
            $path,
            $tx('{0} — tournoi d’échecs', $name),
            $tx('Tournoi d’échecs en ligne « {0} » : {1}, {2}, {3}.', $name, $summary, $this->clock($t['tc']), $this->players(\count($t['players']))) . $when
                . ' ' . $tx('Inscris-toi et joue gratuitement sur Le Cercle.'),
            "<section class=\"card\"><p class=\"crumbs\"><a href=\"{$this->lang->path('tournoi')}\">{$tx('Tournois')}</a></p>"
            . "<h1>{$e($name)}</h1>\n$about\n$facts\n$app\n$share\n$standings\n</section>",
            [...$this->eventLd($t, $path), $this->breadcrumb('tournoi', $tx('Tournois'), $name, $path)],
            image: $this->image('tournoi/' . $id),
            lang: $this->lang,
            alternates: self::alternates('tournoi/' . $id),
        );
    }

    private function lessonKind(string $kind): string
    {
        return match ($kind) {
            'cours' => $this->lang->tx('Cours'),
            'partie' => $this->lang->tx('Partie de maître'),
            'piege' => $this->lang->tx('Piège d’ouverture'),
            default => $this->lang->tx('Leçon'),
        };
    }

    private function lessonList(): Page
    {
        $tx = $this->lang->tx(...);
        $groups = [
            'cours' => [$tx('Cours'), $tx('Un motif ou une règle par leçon : mater, gagner une pièce, mener un pion à dame.')],
            'partie' => [$tx('Parties de maîtres'), $tx('Des parties célèbres rejouées coup par coup, avec les moments décisifs à trouver toi-même.')],
            'piege' => [$tx('Pièges d’ouverture'), $tx('Des erreurs des premiers coups : comment elles se punissent, et comment ne pas les commettre.')],
        ];
        $lists = '';
        foreach ($groups as $kind => [$name, $about]) {
            $rows = '';
            foreach ($this->data->lessons() as $lesson) {
                if ($lesson['kind'] === $kind) {
                    $rows .= '<li><a href="' . PageLayout::e((string) $this->lang->path('lecon/' . $lesson['slug'])) . '">' . PageLayout::e($lesson['title']) . '</a>'
                        . '<span class="meta">' . PageLayout::e($lesson['summary']) . '</span></li>';
                }
            }
            $lists .= $rows === '' ? '' : "<h2>$name</h2><p>$about</p><ul class=\"rows\">$rows</ul>";
        }

        return new Page(
            (string) $this->lang->path('lecon'),
            $tx('Académie d’échecs : leçons, parties de maîtres et pièges'),
            $tx('L’Académie du Cercle : des leçons d’échecs pas à pas, des parties de maîtres commentées et des pièges d’ouverture à connaître.'),
            '<section class="card"><h1>' . $tx('L’Académie d’échecs') . '</h1><p>'
            . $tx('Chaque leçon se lit ici en entier, échiquiers compris, sans compte. Avec un compte gratuit, tu la joues : tu trouves les coups toi-même sur l’échiquier, des indices t’aident et ta progression est gardée.')
            . "</p>$lists</section>",
            image: $this->siteImage(),
            lang: $this->lang,
            alternates: self::alternates('lecon'),
        );
    }

    /** Leçons qui montrent un mat courant, proposées sous le problème du jour. */
    private const MATE_LESSONS = ['mat-du-couloir', 'le-mat-a-l-etouffee', 'le-mat-de-l-escalier'];

    /** Article qui prolonge le problème du jour, sous son nom français. */
    private const MATE_ARTICLE = 'mat-en-2-coups-exercices';

    /** Le problème du jour, à chercher dans l'application. Sa solution ne paraît que le lendemain, avec le problème suivant. */
    private function puzzle(): Page
    {
        ['today' => $today, 'yesterday' => $yesterday] = $this->data->puzzle();
        $e = PageLayout::e(...);
        $tx = $this->lang->tx(...);
        $day = fn(string $date): string => '<time datetime="' . $e($date) . '">' . $e($this->lang->day((int) strtotime($date . ' UTC'))) . '</time>';
        $title = $tx('Problème d’échecs du jour : mat en {0} coups', $today['mateIn']);
        $rule = $today['side'] === 'w'
            ? $tx('Les Blancs jouent et matent en {0} coups, quelle que soit la défense des Noirs.', $today['mateIn'])
            : $tx('Les Noirs jouent et matent en {0} coups, quelle que soit la défense des Blancs.', $today['mateIn']);

        $mates = '';
        foreach ($this->data->lessons() as $lesson) {
            if (\in_array($lesson['id'], self::MATE_LESSONS, true)) {
                $mates .= '<li><a href="' . $e((string) $this->lang->path('lecon/' . $lesson['slug'])) . '">' . $e($lesson['title']) . '</a><span class="meta">' . $e($lesson['summary']) . '</span></li>';
            }
        }

        $more = '';
        foreach ($this->data->articles() as $article) {
            if (($article['alternates'][Language::French->value] ?? $article['slug']) === self::MATE_ARTICLE) {
                $more = '<h2>' . $tx('Dix autres mats en 2 coups') . '</h2><p>' . $tx('Pour t’entraîner sans attendre demain : dix positions de la plus facile à la plus difficile, avec leurs solutions commentées.') . '</p><ul class="rows">' . $this->articleRow($article) . '</ul>';
            }
        }

        return new Page(
            (string) $this->lang->path('probleme'),
            $title,
            $tx('Un nouveau problème d’échecs chaque jour, le même pour tous : trouve le mat en {0} coups sans compte. Avec la solution de la veille et une méthode.', $today['mateIn']),
            '<article class="lesson"><div class="lesson-head"><p class="kicker">' . strtr($tx('Problème du {0}'), ['{0}' => $day($today['day'])]) . '</p><h1>' . $this->text($title) . '</h1></div>'
            . '<div class="lesson-board">' . BoardDiagram::svg($today['fen'], null, $today['side'] === 'b', $this->lang) . '</div>'
            . '<div class="lesson-text"><p class="lesson-step">' . $rule . '</p>'
            . '<p class="lead">' . $tx('Un seul premier coup force le mat. Joue-le sur l’échiquier : l’adversaire répond, et tu conclus.') . '</p>'
            . '<p class="actions"><a class="btn" href="' . $e($this->lang->app('#/probleme')) . '">' . $tx('Chercher le mat') . '</a></p>'
            . '<p class="hint">' . $tx('Sans compte. Le problème change à minuit (UTC) ; la solution de celui-ci paraîtra alors sur cette page.') . '</p></div></article>'
            . '<div class="prose below">' . ($yesterday === null ? '' : $this->solvedPuzzle($yesterday, $day($yesterday['day'])))
            . '<h2>' . $tx('Comment chercher un mat en 2 coups') . '</h2><ol>'
            . '<li>' . $tx('Commence par les échecs : ils laissent peu de réponses à l’adversaire, donc peu de suites à calculer.') . '</li>'
            . '<li>' . $tx('Repère les cases où le roi peut fuir, et cherche quelle pièce peut les contrôler ou les boucher.') . '</li>'
            . '<li>' . $tx('Pour chaque coup, imagine la réponse la plus gênante, pas celle qui t’arrange : le mat doit venir contre toutes.') . '</li>'
            . '<li>' . $tx('Si aucun échec ne suffit, cherche un coup tranquille : il ne donne pas échec, mais il menace un mat que l’adversaire ne peut plus éviter.') . '</li>'
            . '<li>' . $tx('Avant de jouer, vérifie qu’une prise, une pièce interposée ou une case oubliée ne sauve pas le roi.') . '</li></ol>' . $more
            . ($mates === '' ? '' : '<h2>' . $tx('Des mats à reconnaître') . '</h2><p>' . $tx('Connaître le dessin final aide à trouver le premier coup. Ces leçons en montrent un chacune.') . '</p><ul class="rows">' . $mates . '</ul>')
            . '</div>',
            image: $this->siteImage(),
            lang: $this->lang,
            alternates: self::alternates('probleme'),
        );
    }

    /** @param array{day: string, fen: string, side: string, mateIn: int, line: list<string>, replies: int, last: string, final: string} $p */
    private function solvedPuzzle(array $p, string $day): string
    {
        $tx = $this->lang->tx(...);
        $black = $p['side'] === 'b';
        $replies = $this->lang->txn($p['replies'], 'Après le premier coup, l’adversaire n’a qu’une réponse, et elle mène au mat au coup suivant.', 'Après le premier coup, l’adversaire a {n} réponses possibles, et toutes mènent au mat au coup suivant.');
        $figure = fn(string $fen, ?string $last, string $caption): string => '<figure class="diagram">' . BoardDiagram::svg($fen, $last, $black, $this->lang) . '<figcaption>' . PageLayout::e($caption) . '</figcaption></figure>';

        return '<h2>' . $tx('La solution du problème d’hier') . '</h2><p>'
            . strtr($black ? $tx('Le {0}, les Noirs matent en {1} coups. La solution :') : $tx('Le {0}, les Blancs matent en {1} coups. La solution :'), ['{0}' => $day, '{1}' => (string) $p['mateIn']])
            . '</p><p class="moves">' . $this->line($p['line'], $black, 1) . '</p>' . (\count($p['line']) < 3 ? '' : '<p>' . $replies . '</p>')
            . '<div class="pair">' . $figure($p['fen'], null, $tx('La position de départ.'))
            . $figure($p['final'], $p['last'], $tx('Le mat, après {0}.', $this->lang->san((string) end($p['line'])))) . '</div>';
    }

    /** La leçon entière se lit ici, sans compte ; la jouer, avec ses indices et sa progression, se fait dans l'application. */
    private function lesson(string $slug): ?Page
    {
        $lesson = $this->data->lesson($slug);
        if ($lesson === null) {
            return null;
        }
        $e = PageLayout::e(...);
        $tx = $this->lang->tx(...);
        $path = (string) $this->lang->path('lecon/' . $slug);
        $list = $this->lang->path('lecon');
        $kind = $this->lessonKind($lesson['kind']);
        $steps = $lesson['steps'];
        $questions = \count(array_filter($steps, static fn(array $step): bool => $step['answer'] !== []));
        $toFind = $questions < 1 ? '' : $this->lang->txn($questions, ', dont {n} coup à trouver toi-même', ', dont {n} coups à trouver toi-même');

        // Une étape qui ne joue aucun coup garde l'échiquier de la précédente : son texte se range à côté du même dessin.
        $board = fn(string $fen, ?string $last): string => '<div class="lesson-board">' . BoardDiagram::svg($fen, $last, $lesson['orientation'] === 'black', $this->lang) . '</div>';
        $end = $lesson['end'] === null ? '' : $board($lesson['end']['fen'], $lesson['end']['last']);
        $boards = $texts = [];
        foreach ($steps as $i => $step) {
            if ($i === 0 || $step['fen'] !== $steps[$i - 1]['fen']) {
                $boards[] = $board($step['fen'], $step['last']);
                $texts[] = '';
            }
            $texts[\count($texts) - 1] .= $this->lessonStep($i + 1, $step, isset($steps[$i + 1]) ? '' : $end);
        }
        $play = '<p class="actions"><a class="btn" href="' . $e($this->lang->app('#/lecon/' . $lesson['id'] . '/compte')) . '">' . $tx('Jouer cette leçon') . '</a>';
        $body = '<article class="lesson-page"><div class="lesson"><div class="lesson-head"><p class="kicker"><a href="' . $list . '">' . $tx('Académie') . '</a> · '
            . $tx('{0} {1} sur {2}', $kind, $lesson['place'], $lesson['total']) . '</p><h1>' . $e($lesson['title']) . '</h1>'
            . '<p class="lead">' . $this->text($lesson['summary']) . '</p><p class="meta">' . $this->lang->txn(\count($steps), '{n} étape', '{n} étapes') . $toFind . '</p></div>'
            . $boards[0] . '<div class="lesson-text">' . $texts[0] . $play . '<a class="quiet" href="' . $list . '">' . $tx('Toutes les leçons') . '</a></p></div></div>';
        foreach (\array_slice($boards, 1, null, true) as $i => $drawn) {
            $body .= '<div class="lesson-part">' . $drawn . '<div class="lesson-text">' . $texts[$i] . '</div></div>';
        }
        $body .= '<aside class="cta"><h2>' . $tx('À toi de jouer') . '</h2><p>'
            . $tx('Joue cette leçon dans l’Académie : tu trouves les coups toi-même sur l’échiquier, des indices t’aident et un compte gratuit garde ta progression.') . '</p>' . $play . '</p></aside>'
            . $this->lessonNeighbours($lesson['previous'], $lesson['next']) . $this->articlesAbout($lesson['id'], $path) . '</article>';

        return new Page(
            $path,
            $tx('{0} — leçon d’échecs', $lesson['title']),
            $lesson['summary'],
            $body,
            [['@context' => 'https://schema.org', '@type' => 'LearningResource', 'name' => $lesson['title'],
                'description' => $lesson['summary'], 'inLanguage' => $this->lang->value, 'url' => $this->site->to($path),
                'learningResourceType' => $kind, 'isAccessibleForFree' => true],
                $this->breadcrumb('lecon', $tx('Académie'), $lesson['title'], $path)],
            'article',
            image: $this->siteImage(),
            lang: $this->lang,
            alternates: self::named('lecon', $lesson['alternates'] ?? []),
        );
    }

    /**
     * Une étape : ses coups, son texte et, pour une question, la réponse repliée, avec l'échiquier final si rien ne la suit.
     *
     * @param array{text: string, start: string, played: list<string>, fen: string, answer: list<string>, others: list<string>, ...} $step
     */
    private function lessonStep(int $number, array $step, string $end): string
    {
        $tx = $this->lang->tx(...);
        $others = implode(', ', array_map($this->lang->san(...), $step['others']));

        return '<section class="step"><h2>' . $tx('Étape {0}', $number) . '</h2>' . $this->moves($step['start'], $step['played'])
            . ($step['answer'] === [] ? '<p>' : '<p class="lesson-step">') . $this->text($step['text']) . '</p>'
            . ($step['answer'] === [] ? '' : '<details><summary>' . $tx('Voir la réponse') . '</summary>' . $this->moves($step['fen'], $step['answer'])
                . ($others === '' ? '' : '<p class="hint">' . PageLayout::e($tx('Convient aussi : {0}.', $others)) . '</p>') . $end . '</details>')
            . '</section>';
    }

    /**
     * @param array{slug: string, title: string}|null $previous
     * @param array{slug: string, title: string}|null $next
     */
    private function lessonNeighbours(?array $previous, ?array $next): string
    {
        $link = fn(?array $l, string $rel, string $label): string => $l === null ? '' : '<a rel="' . $rel . '" href="'
            . PageLayout::e((string) $this->lang->path('lecon/' . $l['slug'])) . '"><span class="meta">' . $label . '</span>' . PageLayout::e($l['title']) . '</a>';
        $links = $link($previous, 'prev', $this->lang->tx('Leçon précédente')) . $link($next, 'next', $this->lang->tx('Leçon suivante'));

        return $links === '' ? '' : '<nav class="lesson-nav" aria-label="' . $this->lang->tx('Autres leçons') . '">' . $links . '</nav>';
    }

    /** Les articles du blog qui mènent à cette leçon, par un lien de leur texte ou par leur leçon liée. */
    private function articlesAbout(string $lesson, string $path): string
    {
        $rows = '';
        foreach ($this->data->articles() as $a) {
            if ($a['lesson'] === $lesson || str_contains($this->data->article($a['slug'])['body'] ?? '', "href=\"$path\"")) {
                $rows .= $this->articleRow($a);
            }
        }

        return $rows === '' ? '' : '<section class="lesson-blog"><h2>' . $this->lang->tx('À lire sur le blog') . "</h2><ul class=\"rows\">$rows</ul></section>";
    }

    /**
     * Des coups numérotés, dans la notation de la langue : « 1. Tb5+ Rf6 », ou « 1… d5 2. exd5 » quand les Noirs commencent.
     *
     * @param list<string> $sans notation algébrique anglaise
     */
    private function line(array $sans, bool $black, int $number): string
    {
        $moves = [];
        foreach ($sans as $i => $san) {
            $white = ($i % 2 === 0) !== $black;
            $moves[] = ($white ? "$number. " : ($i === 0 ? "{$number}… " : '')) . $this->lang->san($san);
            $number += $white ? 0 : 1;
        }

        return PageLayout::e(implode(' ', $moves));
    }

    /**
     * Les coups d'une étape, joués depuis cette position, qui donne le trait et le numéro du premier ; rien s'il n'y en a pas.
     *
     * @param list<string> $sans notation algébrique anglaise
     */
    private function moves(string $fen, array $sans): string
    {
        $fields = explode(' ', $fen);

        return $sans === [] ? '' : '<p class="moves">' . $this->line($sans, ($fields[1] ?? 'w') === 'b', max(1, (int) ($fields[5] ?? 1))) . '</p>';
    }

    /** Texte sans balise (leçon, titre d'article), prêt pour la page : en français, une ligne ne commence pas par « : ». */
    private function text(string $text): string
    {
        return $this->lang === Language::French ? self::typography(PageLayout::e($text)) : PageLayout::e($text);
    }

    private function blogList(): Page
    {
        $rows = '';
        foreach ($this->data->articles() as $a) {
            $rows .= $this->articleRow($a);
        }
        $tx = $this->lang->tx(...);

        return new Page(
            (string) $this->lang->path('blog'),
            $tx('Blog d’échecs : règles, ouvertures, finales et progression'),
            $tx('Le blog du Cercle : règles des échecs, ouvertures pour débutants, mat du berger, finales de base et conseils pour progresser.'),
            '<section class="card"><h1>' . $tx('Le blog du Cercle') . '</h1>'
            . '<p>' . $tx('Des guides clairs pour débuter aux échecs, comprendre les ouvertures et progresser, avec des liens vers les leçons et les parties.') . '</p>'
            . ($rows === '' ? '' : "<ul class=\"rows\">$rows</ul>") . '</section>',
            image: $this->siteImage(),
            lang: $this->lang,
            alternates: self::alternates('blog'),
        );
    }

    /** @param array{slug: string, title: string, description: string, ...} $a */
    private function articleRow(array $a): string
    {
        return '<li><a href="' . $this->lang->path('blog/' . $a['slug']) . '">' . $this->text($a['title']) . '</a>'
            . '<span class="meta">' . $this->text($a['description']) . '</span></li>';
    }

    private function article(string $slug): ?Page
    {
        $a = $this->data->article($slug);
        if ($a === null) {
            return null;
        }
        $e = PageLayout::e(...);
        $tx = $this->lang->tx(...);
        $path = (string) $this->lang->path('blog/' . $slug);
        $day = fn(string $date): string => '<time datetime="' . $e($date) . '">' . $e($this->lang->day((int) strtotime($date . ' UTC'))) . '</time>';
        $midnight = static fn(string $date): string => (new \DateTimeImmutable($date, new \DateTimeZone('Europe/Paris')))->format('c');
        $modified = $a['modified'] ?? null;
        $dates = strtr($tx('Publié le {0}'), ['{0}' => $day($a['published'])])
            . ($modified === null ? '' : ' · ' . strtr($tx('Mis à jour le {0}'), ['{0}' => $day($modified)]));
        $image = $this->image('blog/' . $slug);
        $cta = '<aside class="cta"><h2>' . $tx('À toi de jouer') . '</h2><p>'
            . $tx('Mets ces idées en pratique contre l’ordinateur, au niveau Débutant : la partie commence tout de suite, sans compte ni inscription.') . '</p>'
            . '<p class="actions"><a class="btn" href="' . $e($this->lang->app('#/jouer/ordinateur/debutant')) . '">' . $tx('Jouer au niveau Débutant') . '</a>'
            . '<a class="quiet" href="' . $this->lang->path('lecon') . '">' . $tx('Voir les leçons') . '</a></p></aside>';
        $body = $this->lang === Language::French ? self::typography($a['body']) : $a['body'];

        return new Page(
            $path,
            $a['title'],
            $a['description'],
            '<div class="post"><article class="prose"><p class="crumbs"><a href="' . $this->lang->path('blog') . '">' . $tx('Blog') . '</a></p><h1>' . $this->text($a['title']) . '</h1>'
            . '<p class="meta">' . $dates . '</p>' . BoardDiagram::inArticle($body, $this->lang) . $cta
            . ShareLinks::row($this->site->to($path), $a['title'] . ' — Le Cercle', $tx('Partager cet article'), $this->lang) . '</article>'
            . $this->linkedLesson($a['lesson']) . '</div>',
            [['@context' => 'https://schema.org', '@type' => 'BlogPosting', 'headline' => $a['title'], 'description' => $a['description'],
                'datePublished' => $midnight($a['published']), 'dateModified' => $midnight($modified ?? $a['published']), 'inLanguage' => $this->lang->value, 'mainEntityOfPage' => $this->site->to($path),
                'image' => [$this->site->to($image ?? '/img/le-cercle-partage.jpg')],
                'author' => ['@type' => 'Organization', 'name' => 'Le Cercle', 'url' => $this->site->to('/')],
                'publisher' => ['@type' => 'Organization', 'name' => 'Le Cercle', 'url' => $this->site->to('/')]],
                $this->breadcrumb('blog', $tx('Blog'), $a['title'], $path)],
            'article',
            image: $image,
            lang: $this->lang,
            alternates: self::named('blog', $a['alternates'] ?? []),
        );
    }

    /** @param key-of<self::LEGAL_UPDATED> $page */
    private function legal(string $page): ?Page
    {
        $body = $this->data->legal($page);
        if ($body === null) {
            return null;
        }
        $tx = $this->lang->tx(...);
        [$title, $description] = $page === 'conditions'
            ? [$tx('Conditions d’utilisation'), $tx('Les règles du Cercle, club d’échecs en ligne gratuit : compte, fair-play, messages, modération, contact et hébergeur.')]
            : [$tx('Politique de confidentialité'), $tx('Quelles données Le Cercle garde, à quoi elles servent, pendant combien de temps, et comment les consulter ou les faire effacer.')];
        $updated = self::LEGAL_UPDATED[$page];
        $date = '<time datetime="' . $updated . '">' . $this->lang->day((int) strtotime($updated . ' UTC')) . '</time>';

        return new Page(
            (string) $this->lang->path($page),
            $title,
            $description,
            "<article class=\"prose\"><h1>$title</h1><p class=\"meta\">" . strtr($tx('Dernière mise à jour : {0}'), ['{0}' => $date]) . '</p>'
            . ($this->lang === Language::French ? self::typography($body) : $body) . '</article>',
            image: $this->siteImage(),
            lang: $this->lang,
            alternates: self::alternates($page),
        );
    }

    /** Espaces insécables de la ponctuation française : jamais un « : » seul en début de ligne. */
    private static function typography(string $html): string
    {
        return str_replace([' :', ' ;', ' ?', ' !', ' »', '« '], ["\u{A0}:", "\u{A0};", "\u{A0}?", "\u{A0}!", "\u{A0}»", "«\u{A0}"], $html);
    }

    /** La leçon qui reprend le sujet d'un article ; rien si elle n'est plus publiée, ou pas traduite. */
    private function linkedLesson(?string $id): string
    {
        foreach ($id === null ? [] : $this->data->lessons() as $lesson) {
            if ($lesson['id'] === $id) {
                return '<aside class="linked" aria-labelledby="linkedTitle"><p class="kicker">' . $this->lang->tx('Leçon liée') . '</p><h2 id="linkedTitle">'
                    . PageLayout::e($lesson['title']) . '</h2><p>' . PageLayout::e($lesson['summary']) . '</p>'
                    . '<p><a class="btn alt" href="' . PageLayout::e((string) $this->lang->path('lecon/' . $lesson['slug'])) . '">' . $this->lang->tx('Ouvrir la leçon') . '</a></p></aside>';
            }
        }

        return '';
    }

    private function result(?string $result): string
    {
        return match ($result) {
            '1-0' => $this->lang->tx('Victoire des Blancs'),
            '0-1' => $this->lang->tx('Victoire des Noirs'),
            '1/2-1/2' => $this->lang->tx('Partie nulle'),
            default => $this->lang->tx('Partie terminée'),
        };
    }

    /**
     * @param array<string, mixed> $g
     * @return array{kicker: string, title: string, subtitle: string}
     */
    private function gameCard(array $g): array
    {
        return [
            'kicker' => $this->gameKicker($g),
            'title' => $this->versus($g),
            'subtitle' => $g['status'] === 'finished' ? $this->result($g['result']) : $this->clock($g['tc']),
        ];
    }

    /** @param array<string, mixed> $g */
    private function gameKicker(array $g): string
    {
        return match ($g['status']) {
            'open' => $this->lang->tx('Défi d’échecs en ligne'),
            'playing' => $this->lang->tx('Partie en direct'),
            default => $this->lang->tx('Partie terminée'),
        };
    }

    /**
     * Un compte supprimé garde ses parties, sous un nom que les services donnent en français.
     *
     * @param array{id: string, pseudo: string} $player
     */
    private function playerName(array $player): string
    {
        return $player['pseudo'] === MemberRef::DELETED_PSEUDO ? $this->lang->tx('(compte supprimé)') : $player['pseudo'];
    }

    /** @param array<string, mixed> $g */
    private function versus(array $g): string
    {
        $white = $g['white'] === null ? null : $this->playerName($g['white']);
        $black = $g['black'] === null ? null : $this->playerName($g['black']);
        if ($g['status'] === 'open') {
            return $this->lang->tx('{0} cherche un adversaire', $white ?? $black ?? $this->lang->tx('Un joueur'));
        }

        return $this->lang->tx('{0} contre {1}', $white ?? '?', $black ?? '?');
    }

    private function game(string $id): ?Page
    {
        $g = $this->data->game($id);
        if ($g === null) {
            return null;
        }
        $e = PageLayout::e(...);
        $tx = $this->lang->tx(...);
        $path = (string) $this->lang->path('partie/' . $id);
        $title = $this->versus($g);
        $clock = $this->clock($g['tc']);
        $open = $g['status'] === 'open';
        $result = $g['status'] === 'finished' ? $this->result($g['result']) : null;

        $description = match ($g['status']) {
            'open' => $tx('{0} sur Le Cercle ({1}). Relève le défi en un clic, sans rien installer.', $title, $clock),
            'playing' => $tx('Partie en direct sur Le Cercle : {0} ({1}). Suis-la coup par coup.', $title, $clock),
            default => $tx('{0} ({1}) : {2}. Revois la partie coup par coup sur Le Cercle.', $title, $clock, (string) $result),
        };
        $cta = match ($g['status']) {
            'open' => $tx('Relever le défi'),
            'playing' => $tx('Suivre la partie en direct'),
            default => $tx('Revoir la partie'),
        };
        $hint = $open ? $tx('Pas de compte ? Joue en invité : un clic suffit.') : $tx('Aucune inscription n’est nécessaire pour regarder.');

        $moves = '';
        foreach ($g['moves'] as $i => $san) {
            $moves .= ($i % 2 === 0 ? ($i / 2 + 1) . '. ' : '') . $this->lang->san($san) . ' ';
        }
        $text = $open ? $tx('Je te défie aux échecs sur Le Cercle !') : $tx('{0} — partie d’échecs sur Le Cercle', $title);
        $label = $open ? $tx('Inviter un ami') : $tx('Partager la partie');

        $facts = '<dl class="facts"><dt>' . $tx('Cadence') . '</dt><dd>' . $e($clock) . '</dd>'
            . '<dt>' . $tx('État') . '</dt><dd>' . $e($result ?? ($open ? $tx('En attente d’un adversaire') : $tx('En cours'))) . '</dd></dl>';

        return new Page(
            $path,
            $tx('{0} — partie d’échecs', $title),
            $description,
            '<section class="card"><p class="crumbs"><a href="' . $this->lang->path('') . '">Le Cercle</a></p><h1>' . $e($title) . '</h1>' . $facts
            . '<p><a class="btn" href="' . $e($this->lang->app('#/partie/' . $id)) . '">' . $cta . '</a><span class="hint">' . $hint . '</span></p>'
            . ShareLinks::row($this->site->to($path), $text, $label, $this->lang)
            . (trim($moves) === '' ? '' : '<h2>' . $tx('Coups joués') . '</h2><p class="moves">' . $e(trim($moves)) . '</p>') . '</section>',
            // Une partie passe : jamais dans les résultats de recherche, mais l'aperçu de partage reste lisible.
            indexable: false,
            image: $this->image('partie/' . $id),
            lang: $this->lang,
            alternates: self::alternates('partie/' . $id),
        );
    }

    private function help(): Page
    {
        $faq = $this->data->faq();
        $items = '';
        $entities = [];
        foreach ($faq as $qa) {
            $items .= '<h3>' . PageLayout::e($qa['q']) . '</h3><p>' . PageLayout::e($qa['a']) . '</p>';
            $entities[] = ['@type' => 'Question', 'name' => $qa['q'], 'acceptedAnswer' => ['@type' => 'Answer', 'text' => $qa['a']]];
        }

        $tx = $this->lang->tx(...);

        return new Page(
            (string) $this->lang->path('aide'),
            $tx('Aide et questions fréquentes'),
            $tx('Comment jouer sur Le Cercle : compte ou invité, parties en ligne, pendule, tournois, règles. Les réponses aux questions fréquentes.'),
            '<section class="card"><h1>' . $tx('Aide et questions fréquentes') . '</h1>'
            . '<p>' . $tx('Le Cercle se joue dans le navigateur, sans rien installer, et sans inscription pour jouer. Voici les réponses aux questions les plus posées.') . '</p>'
            . $items . '<p><a class="btn" href="' . PageLayout::e($this->lang->app('#/aide')) . '">' . $tx('Ouvrir l’aide complète') . '</a></p></section>',
            $entities === [] ? [] : [['@context' => 'https://schema.org', '@type' => 'FAQPage', 'mainEntity' => $entities]],
            image: $this->siteImage(),
            lang: $this->lang,
            alternates: self::alternates('aide'),
        );
    }

    /**
     * @param array<string, mixed> $t
     * @return list<array<string, mixed>>
     */
    private function eventLd(array $t, string $path): array
    {
        // schema.org exige une date de début : un tournoi pas encore lancé n'en a pas, il n'est donc pas décrit comme événement.
        if ($t['startedAt'] === null) {
            return [];
        }
        $event = [
            '@context' => 'https://schema.org',
            '@type' => 'Event',
            'name' => (string) $t['name'],
            'startDate' => gmdate('c', intdiv((int) $t['startedAt'], 1000)),
            'eventStatus' => 'https://schema.org/EventScheduled',
            'eventAttendanceMode' => 'https://schema.org/OnlineEventAttendanceMode',
            'location' => ['@type' => 'VirtualLocation', 'url' => $this->site->to($path)],
            'url' => $this->site->to($path),
            'inLanguage' => $this->lang->value,
            'isAccessibleForFree' => true,
            'image' => [$this->site->to('/img/le-cercle-partage.jpg')],
            'organizer' => ['@type' => 'Organization', 'name' => 'Le Cercle', 'url' => $this->site->to('/')],
        ];
        if (trim((string) $t['description']) !== '') {
            $event['description'] = trim((string) $t['description']);
        }
        if ($t['finishedAt'] !== null) {
            $event['endDate'] = gmdate('c', intdiv((int) $t['finishedAt'], 1000));
        }

        return [$event];
    }

    /** @param array<string, mixed> $t */
    private function summaryLine(array $t): string
    {
        $parts = [
            $this->format((string) $t['format']) ?? (string) $t['format'],
            $this->clock($t['tc']),
            $this->status((string) $t['status']) ?? (string) $t['status'],
            $this->players((int) $t['playerCount']),
        ];

        return implode(' · ', $parts);
    }

    /** @param array{base: int, inc: int}|null $tc */
    private function clock(?array $tc): string
    {
        if ($tc === null) {
            return $this->lang->tx('Sans pendule');
        }

        return intdiv($tc['base'], 60) . ' min' . ($tc['inc'] > 0 ? ' + ' . $tc['inc'] . ' s' : '');
    }

    private function format(string $format): ?string
    {
        return match ($format) {
            'round-robin' => $this->lang->tx('Toutes rondes'),
            'elimination' => $this->lang->tx('Élimination directe'),
            'suisse' => $this->lang->tx('Système suisse'),
            default => null,
        };
    }

    private function status(string $status): ?string
    {
        return match ($status) {
            'inscriptions' => $this->lang->tx('Inscriptions ouvertes'),
            'en-cours' => $this->lang->tx('En cours'),
            'termine' => $this->lang->tx('Terminé'),
            default => null,
        };
    }

    private function players(int $n): string
    {
        return $this->lang->txn($n, '{n} joueur', '{n} joueurs');
    }
}
