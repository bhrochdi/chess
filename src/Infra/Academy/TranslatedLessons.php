<?php

declare(strict_types=1);

namespace LeCercle\Infra\Academy;

use LeCercle\Academy\Find;
use LeCercle\Academy\Lesson;
use LeCercle\Academy\LessonLibrary;
use LeCercle\Academy\Step;

/**
 * Les leçons de la base dans une autre langue, d'après words/<code>.php. Le texte français est la clé de sa traduction,
 * comme partout sur le site (docs/architecture/langues.md) : un texte absent du fichier reste en français. Les coups et
 * les positions ne changent jamais.
 *
 * @phpstan-type Words array<string, array{slug: string, texts: array<string, string>}>
 */
final readonly class TranslatedLessons implements LessonLibrary
{
    /** Le code vient de la requête : seules ces langues ont un fichier. */
    private const LANGUAGES = ['en'];

    /** @param Words $words par identifiant de leçon */
    public function __construct(private LessonLibrary $lessons, private array $words) {}

    /** @return Words|null null pour le français et pour une langue sans traduction */
    public static function words(string $lang): ?array
    {
        return \in_array($lang, self::LANGUAGES, true) ? require __DIR__ . "/words/$lang.php" : null;
    }

    public function in(string $lang): LessonLibrary
    {
        return $this->lessons->in($lang);
    }

    public function all(): array
    {
        return array_map($this->translate(...), $this->lessons->all());
    }

    public function modified(): array
    {
        return $this->lessons->modified();
    }

    public function find(string $id, bool $withDrafts = false): ?Lesson
    {
        $lesson = $this->lessons->find($id, $withDrafts);

        return $lesson === null ? null : $this->translate($lesson);
    }

    private function translate(Lesson $lesson): Lesson
    {
        $words = $this->words[$lesson->id] ?? null;
        if ($words === null) {
            return $lesson;
        }
        $tx = static fn(string $text): string => $words['texts'][$text] ?? $text;

        return new Lesson(
            $lesson->id,
            $lesson->kind,
            $tx($lesson->title),
            $tx($lesson->summary),
            $lesson->fen,
            $lesson->orientation,
            array_map(static fn(Step $step): Step => new Step(
                $tx($step->text),
                $step->play,
                $step->find === null ? null : new Find($step->find->accept, $tx($step->find->hint), $step->find->then),
            ), $lesson->steps),
            $words['slug'],
        );
    }
}
