<?php

declare(strict_types=1);

namespace LeCercle\Infra\Pages;

/**
 * Les pages publiques, lisibles sans compte ni JavaScript : liste et fiche des tournois, leçons de l'Académie
 * (la première étape seulement : la suite reste réservée aux comptes), blog, aide et questions fréquentes.
 * Chaque page ouvre l'application à la même ressource, par son adresse en « #/ ».
 */
final readonly class PublicSite
{
    private const FORMATS = [
        'round-robin' => 'Toutes rondes',
        'elimination' => 'Élimination directe',
        'suisse' => 'Système suisse',
    ];
    private const KINDS = ['cours' => 'Cours', 'partie' => 'Partie de maître', 'piege' => 'Piège d’ouverture'];
    private const STATUSES = ['inscriptions' => 'Inscriptions ouvertes', 'en-cours' => 'En cours', 'termine' => 'Terminé'];

    public function __construct(private PublicData $data, private SiteUrl $site, private bool $cards = false) {}

    /** @param string $route chemin sans « / » initial ni final (« tournoi/t1 ») ; null si aucune page ne correspond */
    public function page(string $route): ?Page
    {
        $parts = $route === '' ? [] : explode('/', $route);
        $id = $parts[1] ?? null;
        if ($id !== null && preg_match('/\A[A-Za-z0-9_-]{1,64}\z/', $id) !== 1) {
            return null;
        }

        return match (true) {
            $parts === ['tournoi'] => $this->tournamentList(),
            \count($parts) === 2 && $parts[0] === 'tournoi' => $this->tournament((string) $id),
            $parts === ['lecon'] => $this->lessonList(),
            \count($parts) === 2 && $parts[0] === 'lecon' => $this->lesson((string) $id),
            $parts === ['blog'] => $this->blogList(),
            count($parts) === 2 && $parts[0] === 'blog' => $this->article((string) $id),
            \count($parts) === 2 && $parts[0] === 'partie' => $this->game((string) $id),
            $parts === ['aide'] => $this->help(),
            default => null,
        };
    }

    /**
     * Textes de l'image de partage d'une page (« partie/abc », « tournoi/t1 », « blog/slug ») : le serveur les tire
     * de ses données, la requête n'apporte que l'identifiant.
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
            'partie' => ($g = $this->data->game($parts[1])) === null ? null : $this->gameCard($g),
            'tournoi' => ($t = $this->data->tournament($parts[1])) === null ? null : [
                'kicker' => 'Tournoi · ' . (self::FORMATS[$t['format']] ?? 'Échecs'),
                'title' => (string) $t['name'],
                'subtitle' => (self::STATUSES[$t['status']] ?? '') . ' · ' . self::players(\count($t['players'])),
            ],
            'blog' => ($a = $this->data->article($parts[1])) === null ? null : [
                'kicker' => 'Le blog du Cercle',
                'title' => $a['title'],
                'subtitle' => 'Échecs : guides et conseils',
            ],
            default => null,
        };
    }

    private function image(string $route): ?string
    {
        return $this->cards ? '/og/' . $route . '.jpg' : null;
    }

    public function notFound(): Page
    {
        return new Page(
            '/introuvable',
            'Page introuvable',
            'Cette page n’existe pas ou n’existe plus.',
            '<section class="card"><h1>Page introuvable</h1><p>Cette page n’existe pas ou n’existe plus.</p>'
            . '<p><a class="btn" href="/">Retour à l’accueil</a></p></section>',
            indexable: false,
            status: 404,
        );
    }

    private function tournamentList(): Page
    {
        $rows = '';
        foreach ($this->data->tournaments() as $t) {
            $rows .= '<li><a href="/tournoi/' . PageLayout::e((string) $t['id']) . '">' . PageLayout::e((string) $t['name']) . '</a>'
                . '<span class="meta">' . PageLayout::e($this->summaryLine($t)) . '</span></li>';
        }
        $list = $rows === '' ? '<p>Aucun tournoi pour le moment. Reviens bientôt : le club en organise régulièrement.</p>' : "<ul class=\"rows\">$rows</ul>";

        return new Page(
            '/tournoi',
            'Tournois d’échecs en ligne',
            'Les tournois d’échecs du Cercle : toutes rondes, élimination directe ou système suisse. Inscris-toi et joue en ligne, gratuitement.',
            "<section class=\"card\"><h1>Tournois d’échecs en ligne</h1>\n<p>Le Cercle organise des tournois ouverts à tous les comptes inscrits : "
            . "toutes rondes, élimination directe ou système suisse.</p>\n$list\n</section>",
        );
    }

    private function tournament(string $id): ?Page
    {
        $t = $this->data->tournament($id);
        if ($t === null) {
            return null;
        }
        $e = PageLayout::e(...);
        $name = (string) $t['name'];
        $path = '/tournoi/' . $id;
        $status = (string) $t['status'];

        $facts = '<dl class="facts">'
            . '<dt>Format</dt><dd>' . $e(self::FORMATS[$t['format']] ?? (string) $t['format']) . '</dd>'
            . '<dt>Cadence</dt><dd>' . $e($this->clock($t['tc'])) . '</dd>'
            . '<dt>État</dt><dd>' . $e(self::STATUSES[$status] ?? $status) . '</dd>'
            . '<dt>Joueurs</dt><dd>' . (int) \count($t['players']) . '</dd>';
        if ($t['startedAt'] !== null) {
            $facts .= '<dt>Début</dt><dd><time datetime="' . gmdate('c', intdiv((int) $t['startedAt'], 1000)) . '">'
                . $e($this->day((int) $t['startedAt'])) . '</time></dd>';
        }
        $facts .= '</dl>';

        $standings = '';
        if ($status !== 'inscriptions' && $t['standings'] !== []) {
            $standings = '<h2>Classement</h2><ol class="standing">';
            foreach ($t['standings'] as $row) {
                $standings .= '<li><span>' . $e((string) $row['player']['pseudo']) . '</span><span class="pts">'
                    . $e(self::points($row['points'])) . ' pt</span></li>';
            }
            $standings .= '</ol>';
        }
        $description = trim((string) $t['description']);
        $about = $description === '' ? '' : '<p>' . $e($description) . '</p>';
        $cta = $status === 'inscriptions' && $t['registrationOpen']
            ? 'Je m’inscris au tournoi' : 'Voir le tournoi dans l’application';
        $app = '<p><a class="btn" href="/#/tournoi/' . $e($id) . '">' . $cta . '</a>'
            . '<span class="hint">Un compte gratuit est nécessaire pour s’inscrire ; on joue ensuite sans rien installer.</span></p>';

        $share = ShareLinks::row($this->site->to($path), 'Rejoins le tournoi « ' . $name . ' » sur Le Cercle', 'Partager ce tournoi');
        $summary = self::FORMATS[$t['format']] ?? 'Tournoi';
        $when = $t['startedAt'] === null ? '' : ' Débuté le ' . $this->day((int) $t['startedAt']) . '.';

        return new Page(
            $path,
            $name . ' — tournoi d’échecs',
            "Tournoi d’échecs en ligne « $name » : $summary, " . $this->clock($t['tc']) . ', ' . self::players(\count($t['players'])) . '.' . $when
                . ' Inscris-toi et joue gratuitement sur Le Cercle.',
            "<section class=\"card\"><p class=\"crumbs\"><a href=\"/tournoi\">Tournois</a></p><h1>{$e($name)}</h1>\n$about\n$facts\n$app\n$share\n$standings\n</section>",
            $this->eventLd($t, $path),
            image: $this->image('tournoi/' . $id),
        );
    }

    private function lessonList(): Page
    {
        $rows = '';
        foreach ($this->data->lessons() as $lesson) {
            $rows .= '<li><a href="/lecon/' . PageLayout::e($lesson['id']) . '">' . PageLayout::e($lesson['title']) . '</a>'
                . '<span class="meta">' . PageLayout::e(self::KINDS[$lesson['kind']] ?? $lesson['kind'])
                . ' · ' . PageLayout::e($lesson['summary']) . '</span></li>';
        }

        return new Page(
            '/lecon',
            'Académie d’échecs : leçons, parties de maîtres et pièges',
            'L’Académie du Cercle : des leçons d’échecs pas à pas, des parties de maîtres commentées et des pièges d’ouverture à connaître.',
            '<section class="card"><h1>L’Académie d’échecs</h1>'
            . '<p>Des leçons pas à pas, des parties de maîtres commentées et des pièges d’ouverture. La première étape de chaque leçon se lit sans compte ; '
            . 'la suite se joue sur l’échiquier avec un compte gratuit, qui garde ta progression.</p>'
            . ($rows === '' ? '' : "<ul class=\"rows\">$rows</ul>") . '</section>',
        );
    }

    /** La première étape se lit ici, sans compte ; la suite se joue dans l'application. */
    private function lesson(string $id): ?Page
    {
        $lesson = $this->data->lesson($id);
        if ($lesson === null) {
            return null;
        }
        $e = PageLayout::e(...);
        $kind = self::KINDS[$lesson['kind']] ?? 'Leçon';
        $steps = $lesson['steps'];
        $left = $steps - 1;
        $bar = '<li class="now"></li>' . str_repeat('<li></li>', $left);
        $more = $left < 1 ? '' : '<p class="lesson-more">Il reste ' . $left . ($left > 1 ? ' étapes' : ' étape')
            . ($lesson['questions'] < 1 ? '' : ', dont ' . $lesson['questions'] . ' coup' . ($lesson['questions'] > 1 ? 's' : '') . ' à trouver toi-même')
            . '. Elles se jouent sur l’échiquier, avec un compte gratuit qui garde ta progression.</p>';

        return new Page(
            '/lecon/' . $id,
            $lesson['title'] . ' — leçon d’échecs',
            $lesson['summary'],
            '<article class="lesson"><div class="lesson-head"><p class="kicker"><a href="/lecon">Académie</a> · ' . $e($kind)
            . ' ' . $lesson['place'] . ' sur ' . $lesson['total'] . '</p><h1>' . $e($lesson['title']) . '</h1>'
            . '<ol class="lesson-bar" aria-hidden="true">' . $bar . '</ol><p class="meta">Étape 1 sur ' . $steps . ', ouverte à tous</p></div>'
            . '<div class="lesson-board">' . BoardDiagram::svg($lesson['fen'], $lesson['last'], $lesson['orientation'] === 'black') . '</div>'
            . '<div class="lesson-text"><p class="lesson-step">' . $e($lesson['text']) . '</p><p class="lead">' . $e($lesson['summary']) . '</p>' . $more
            . '<p class="actions"><a class="btn" href="/#/lecon/' . $e($id) . '/compte">Continuer la leçon</a>'
            . '<a class="quiet" href="/lecon">Toutes les leçons</a></p></div></article>',
            [['@context' => 'https://schema.org', '@type' => 'LearningResource', 'name' => $lesson['title'],
                'description' => $lesson['summary'], 'inLanguage' => 'fr', 'url' => $this->site->to('/lecon/' . $id),
                'learningResourceType' => $kind, 'isAccessibleForFree' => true]],
            'article',
        );
    }

    private function blogList(): Page
    {
        $rows = '';
        foreach ($this->data->articles() as $a) {
            $rows .= '<li><a href="/blog/' . PageLayout::e($a['slug']) . '">' . PageLayout::e($a['title']) . '</a>'
                . '<span class="meta">' . PageLayout::e($a['description']) . '</span></li>';
        }

        return new Page(
            '/blog',
            'Blog d’échecs : règles, ouvertures, finales et progression',
            'Le blog du Cercle : règles des échecs, ouvertures pour débutants, mat du berger, finales de base et conseils pour progresser.',
            '<section class="card"><h1>Le blog du Cercle</h1>'
            . '<p>Des guides clairs pour débuter aux échecs, comprendre les ouvertures et progresser, avec des liens vers les leçons et les parties.</p>'
            . ($rows === '' ? '' : "<ul class=\"rows\">$rows</ul>") . '</section>',
        );
    }

    private function article(string $slug): ?Page
    {
        $a = $this->data->article($slug);
        if ($a === null) {
            return null;
        }
        $e = PageLayout::e(...);
        $path = '/blog/' . $slug;
        $date = '<time datetime="' . $e($a['published']) . '">' . $e(date("d/m/Y", (int) strtotime($a["published"]))) . '</time>';
        $cta = '<aside class="cta"><h2>À toi de jouer</h2><p>Mets ces idées en pratique contre l’ordinateur, au niveau Débutant : '
            . 'la partie commence tout de suite, sans compte ni inscription.</p>'
            . '<p class="actions"><a class="btn" href="/#/jouer/ordinateur/debutant">Jouer au niveau Débutant</a>'
            . '<a class="quiet" href="/lecon">Voir les leçons</a></p></aside>';

        return new Page(
            $path,
            $a['title'],
            $a['description'],
            '<div class="post"><article class="prose"><p class="crumbs"><a href="/blog">Blog</a></p><h1>' . $e($a['title']) . '</h1>'
            . '<p class="meta">Publié le ' . $date . '</p>' . BoardDiagram::inArticle(self::typography($a['body'])) . $cta
            . ShareLinks::row($this->site->to($path), $a['title'] . ' — Le Cercle', 'Partager cet article') . '</article>'
            . $this->linkedLesson($a['lesson']) . '</div>',
            [['@context' => 'https://schema.org', '@type' => 'BlogPosting', 'headline' => $a['title'], 'description' => $a['description'],
                'datePublished' => (new \DateTimeImmutable($a['published'], new \DateTimeZone('Europe/Paris')))->format('c'), 'inLanguage' => 'fr', 'mainEntityOfPage' => $this->site->to($path),
                'image' => [$this->site->to('/img/le-cercle-partage.jpg')],
                'author' => ['@type' => 'Organization', 'name' => 'Le Cercle', 'url' => $this->site->to('/')],
                'publisher' => ['@type' => 'Organization', 'name' => 'Le Cercle', 'url' => $this->site->to('/')]]],
            'article',
            image: $this->image('blog/' . $slug),
        );
    }

    /** Espaces insécables de la ponctuation française : jamais un « : » seul en début de ligne. */
    private static function typography(string $html): string
    {
        return str_replace([' :', ' ;', ' ?', ' !', ' »', '« '], ["\u{A0}:", "\u{A0};", "\u{A0}?", "\u{A0}!", "\u{A0}»", "«\u{A0}"], $html);
    }

    /** La leçon qui reprend le sujet d'un article ; rien si elle n'est plus publiée. */
    private function linkedLesson(?string $id): string
    {
        foreach ($id === null ? [] : $this->data->lessons() as $lesson) {
            if ($lesson['id'] === $id) {
                return '<aside class="linked" aria-labelledby="linkedTitle"><p class="kicker">Leçon liée</p><h2 id="linkedTitle">'
                    . PageLayout::e($lesson['title']) . '</h2><p>' . PageLayout::e($lesson['summary']) . '</p>'
                    . '<p><a class="btn alt" href="/lecon/' . PageLayout::e($id) . '">Ouvrir la leçon</a></p></aside>';
            }
        }

        return '';
    }

    private const RESULTS = ['1-0' => 'Victoire des Blancs', '0-1' => 'Victoire des Noirs', '1/2-1/2' => 'Partie nulle'];

    /**
     * @param array<string, mixed> $g
     * @return array{kicker: string, title: string, subtitle: string}
     */
    private function gameCard(array $g): array
    {
        return [
            'kicker' => $this->gameKicker($g),
            'title' => $this->versus($g),
            'subtitle' => $g['status'] === 'finished' ? (self::RESULTS[$g['result']] ?? 'Partie terminée') : $this->clock($g['tc']),
        ];
    }

    /** @param array<string, mixed> $g */
    private function gameKicker(array $g): string
    {
        return match ($g['status']) {
            'open' => 'Défi d’échecs en ligne',
            'playing' => 'Partie en direct',
            default => 'Partie terminée',
        };
    }

    /** @param array<string, mixed> $g */
    private function versus(array $g): string
    {
        $white = $g['white']['pseudo'] ?? null;
        $black = $g['black']['pseudo'] ?? null;
        if ($g['status'] === 'open') {
            return ($white ?? $black ?? 'Un joueur') . ' cherche un adversaire';
        }

        return ($white ?? '?') . ' contre ' . ($black ?? '?');
    }

    private function game(string $id): ?Page
    {
        $g = $this->data->game($id);
        if ($g === null) {
            return null;
        }
        $e = PageLayout::e(...);
        $path = '/partie/' . $id;
        $title = $this->versus($g);
        $clock = $this->clock($g['tc']);
        $open = $g['status'] === 'open';
        $result = $g['status'] === 'finished' ? (self::RESULTS[$g['result']] ?? 'Partie terminée') : null;

        $description = match ($g['status']) {
            'open' => "$title sur Le Cercle ($clock). Relève le défi en un clic, sans rien installer.",
            'playing' => "Partie en direct sur Le Cercle : $title ($clock). Suis-la coup par coup.",
            default => "$title ($clock) : $result. Revois la partie coup par coup sur Le Cercle.",
        };
        $cta = match ($g['status']) {
            'open' => 'Relever le défi',
            'playing' => 'Suivre la partie en direct',
            default => 'Revoir la partie',
        };
        $hint = $open ? 'Pas de compte ? Joue en invité : un clic suffit.' : 'Aucune inscription n’est nécessaire pour regarder.';

        $moves = '';
        foreach ($g['moves'] as $i => $san) {
            $moves .= ($i % 2 === 0 ? ($i / 2 + 1) . '. ' : '') . $san . ' ';
        }
        $text = $open ? 'Je te défie aux échecs sur Le Cercle !' : $title . ' — partie d’échecs sur Le Cercle';
        $label = $open ? 'Inviter un ami' : 'Partager la partie';

        $facts = '<dl class="facts"><dt>Cadence</dt><dd>' . $e($clock) . '</dd>'
            . '<dt>État</dt><dd>' . $e($result ?? ($open ? 'En attente d’un adversaire' : 'En cours')) . '</dd></dl>';

        return new Page(
            $path,
            $title . ' — partie d’échecs',
            $description,
            '<section class="card"><p class="crumbs"><a href="/">Le Cercle</a></p><h1>' . $e($title) . '</h1>' . $facts
            . '<p><a class="btn" href="/#/partie/' . $e($id) . '">' . $cta . '</a><span class="hint">' . $hint . '</span></p>'
            . ShareLinks::row($this->site->to($path), $text, $label)
            . (trim($moves) === '' ? '' : '<h2>Coups joués</h2><p class="moves">' . $e(trim($moves)) . '</p>') . '</section>',
            // Une partie passe : jamais dans les résultats de recherche, mais l'aperçu de partage reste lisible.
            indexable: false,
            image: $this->image('partie/' . $id),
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

        return new Page(
            '/aide',
            'Aide et questions fréquentes',
            'Comment jouer sur Le Cercle : compte ou invité, parties en ligne, pendule, tournois, règles. Les réponses aux questions fréquentes.',
            '<section class="card"><h1>Aide et questions fréquentes</h1>'
            . '<p>Le Cercle se joue dans le navigateur, sans rien installer, et sans inscription pour jouer. Voici les réponses aux questions les plus posées.</p>'
            . $items . '<p><a class="btn" href="/#/aide">Ouvrir l’aide complète</a></p></section>',
            $entities === [] ? [] : [['@context' => 'https://schema.org', '@type' => 'FAQPage', 'mainEntity' => $entities]],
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
            'inLanguage' => 'fr',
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
        $parts = [self::FORMATS[$t['format']] ?? (string) $t['format'], $this->clock($t['tc']), self::STATUSES[$t['status']] ?? (string) $t['status']];
        $parts[] = self::players((int) $t['playerCount']);

        return implode(' · ', $parts);
    }

    /** @param array{base: int, inc: int}|null $tc */
    private function clock(?array $tc): string
    {
        if ($tc === null) {
            return 'Sans pendule';
        }

        return intdiv($tc['base'], 60) . ' min' . ($tc['inc'] > 0 ? ' + ' . $tc['inc'] . ' s' : '');
    }

    private function day(int $millis): string
    {
        return gmdate('d/m/Y', intdiv($millis, 1000));
    }

    private static function players(int $n): string
    {
        return $n . ' joueur' . ($n > 1 ? 's' : '');
    }

    private static function points(float|int $points): string
    {
        return rtrim(rtrim(number_format((float) $points, 1, ',', ''), '0'), ',');
    }
}
