<?php

declare(strict_types=1);

namespace LeCercle\Infra\Pages;

/**
 * Les pages publiques, lisibles sans compte ni JavaScript : liste et fiche des tournois, leçons de l'Académie
 * (titre et résumé seulement : le cours reste réservé aux comptes), aide et questions fréquentes.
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

    public function __construct(private PublicData $data, private SiteUrl $site) {}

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
            $parts === ['aide'] => $this->help(),
            default => null,
        };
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

        $summary = self::FORMATS[$t['format']] ?? 'Tournoi';
        $when = $t['startedAt'] === null ? '' : ' Débuté le ' . $this->day((int) $t['startedAt']) . '.';

        return new Page(
            $path,
            $name . ' — tournoi d’échecs',
            "Tournoi d’échecs en ligne « $name » : $summary, " . $this->clock($t['tc']) . ', ' . self::players(\count($t['players'])) . '.' . $when
                . ' Inscris-toi et joue gratuitement sur Le Cercle.',
            "<section class=\"card\"><p class=\"crumbs\"><a href=\"/tournoi\">Tournois</a></p><h1>{$e($name)}</h1>\n$about\n$facts\n$app\n$standings\n</section>",
            $this->eventLd($t, $path),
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
            . '<p>Des leçons pas à pas, des parties de maîtres commentées et des pièges d’ouverture. Les leçons se suivent sur un échiquier, '
            . 'avec ta progression gardée, dans un compte gratuit.</p>'
            . ($rows === '' ? '' : "<ul class=\"rows\">$rows</ul>") . '</section>',
        );
    }

    private function lesson(string $id): ?Page
    {
        foreach ($this->data->lessons() as $lesson) {
            if ($lesson['id'] !== $id) {
                continue;
            }
            $e = PageLayout::e(...);

            return new Page(
                '/lecon/' . $id,
                $lesson['title'] . ' — leçon d’échecs',
                $lesson['summary'],
                '<section class="card"><p class="crumbs"><a href="/lecon">Académie</a></p><h1>' . $e($lesson['title']) . '</h1>'
                . '<p class="kind">' . $e(self::KINDS[$lesson['kind']] ?? $lesson['kind']) . '</p><p>' . $e($lesson['summary']) . '</p>'
                . '<p><a class="btn" href="/#/lecon/' . $e($id) . '">Suivre la leçon sur l’échiquier</a>'
                . '<span class="hint">Les leçons sont réservées aux comptes inscrits, gratuits.</span></p></section>',
                [['@context' => 'https://schema.org', '@type' => 'LearningResource', 'name' => $lesson['title'],
                    'description' => $lesson['summary'], 'inLanguage' => 'fr', 'url' => $this->site->to('/lecon/' . $id),
                    'learningResourceType' => self::KINDS[$lesson['kind']] ?? 'Leçon', 'isAccessibleForFree' => true]],
                'article',
            );
        }

        return null;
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
        $cta = '<aside class="cta"><p><strong>À toi de jouer.</strong> Mets ces idées en pratique : une partie contre l’ordinateur ne demande ni compte ni inscription.</p>'
            . '<p><a class="btn" href="/#/jouer/ordinateur">Jouer maintenant</a> <a class="btn alt" href="/lecon">Voir les leçons de l’Académie</a></p></aside>';

        return new Page(
            $path,
            $a['title'],
            $a['description'],
            '<article class="card prose"><p class="crumbs"><a href="/blog">Blog</a></p><h1>' . $e($a['title']) . '</h1>'
            . '<p class="meta">Publié le ' . $date . '</p>' . $a['body'] . $cta . '</article>',
            [['@context' => 'https://schema.org', '@type' => 'BlogPosting', 'headline' => $a['title'], 'description' => $a['description'],
                'datePublished' => $a['published'], 'inLanguage' => 'fr', 'mainEntityOfPage' => $this->site->to($path),
                'image' => [$this->site->to('/img/le-cercle-partage.jpg')],
                'author' => ['@type' => 'Organization', 'name' => 'Le Cercle'],
                'publisher' => ['@type' => 'Organization', 'name' => 'Le Cercle', 'url' => $this->site->to('/')]]],
            'article',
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
