<?php

declare(strict_types=1);

namespace LeCercle\Infra\Pages;

/**
 * Les articles du blog : `catalogue.json` (slug, titre, description, date de publication, date de modification et leçon liée facultatives) et un fichier `<slug>.html` par article.
 * La clé `en` d'une entrée donne l'article en anglais, avec son propre slug et son fichier dans `en/` ; sans elle, il n'existe qu'en français.
 * La leçon liée est la même dans les deux langues. Le HTML est écrit par l'équipe, dans le dépôt, jamais saisi par un visiteur : il est servi tel quel.
 */
final class BlogLibrary
{
    /** @var list<array{slug: string, title: string, description: string, published: string, modified: string|null, lesson: string|null, alternates: array<string, string>}>|null */
    private ?array $catalogue = null;

    public function __construct(private readonly string $dir, private readonly Language $lang = Language::French) {}

    /** @return list<array{slug: string, title: string, description: string, published: string, modified: string|null, lesson: string|null, alternates: array<string, string>}> du plus récent au plus ancien */
    public function articles(): array
    {
        if ($this->catalogue !== null) {
            return $this->catalogue;
        }
        $json = is_file($this->dir . '/catalogue.json') ? file_get_contents($this->dir . '/catalogue.json') : false;
        $rows = $json === false ? null : json_decode($json, true);
        $list = [];
        foreach (\is_array($rows) ? $rows : [] as $row) {
            if (!\is_array($row)) {
                continue;
            }
            $lesson = \is_string($row['lesson'] ?? null) ? $row['lesson'] : null;
            $versions = array_filter([
                Language::French->value => $this->entry($row, Language::French, $lesson),
                Language::English->value => $this->entry($row[Language::English->value] ?? null, Language::English, $lesson),
            ]);
            if (isset($versions[$this->lang->value])) {
                $list[] = $versions[$this->lang->value] + ['alternates' => array_map(static fn(array $v): string => $v['slug'], $versions)];
            }
        }
        usort($list, static fn(array $a, array $b): int => strcmp($b['published'], $a['published']));

        return $this->catalogue = $list;
    }

    /** @return array{slug: string, title: string, description: string, published: string, modified: string|null, lesson: string|null, alternates: array<string, string>, body: string}|null */
    public function find(string $slug): ?array
    {
        foreach ($this->articles() as $article) {
            if ($article['slug'] === $slug) {
                $body = file_get_contents($this->file($slug, $this->lang));

                return $body === false ? null : $article + ['body' => $body];
            }
        }

        return null;
    }

    /** @return array{slug: string, title: string, description: string, published: string, modified: string|null, lesson: string|null}|null null si l'entrée est incomplète ou sans fichier */
    private function entry(mixed $row, Language $lang, ?string $lesson): ?array
    {
        if (!\is_array($row)) {
            return null;
        }
        $slug = $row['slug'] ?? null;
        $title = $row['title'] ?? null;
        $description = $row['description'] ?? null;
        $published = $row['published'] ?? null;
        $modified = $row['modified'] ?? null;
        if (!\is_string($slug) || preg_match('/\A[a-z0-9-]{1,80}\z/', $slug) !== 1
            || !\is_string($title) || !\is_string($description)
            || !self::isDate($published) || ($modified !== null && (!self::isDate($modified) || $modified < $published))
            || !is_file($this->file($slug, $lang))) {
            return null;
        }

        return ['slug' => $slug, 'title' => $title, 'description' => $description, 'published' => $published, 'modified' => $modified, 'lesson' => $lesson];
    }

    /** @phpstan-assert-if-true string $value */
    private static function isDate(mixed $value): bool
    {
        return \is_string($value) && preg_match('/\A\d{4}-\d{2}-\d{2}\z/', $value) === 1;
    }

    private function file(string $slug, Language $lang): string
    {
        return $this->dir . ($lang === Language::French ? '/' : '/' . $lang->value . '/') . $slug . '.html';
    }
}
