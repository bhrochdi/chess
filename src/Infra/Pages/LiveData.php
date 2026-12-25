<?php

declare(strict_types=1);

namespace LeCercle\Infra\Pages;

use LeCercle\Academy\Lesson;
use LeCercle\Academy\LessonFrames;
use LeCercle\Academy\LessonLibrary;
use LeCercle\Game\GameService;
use LeCercle\Puzzle\PuzzleService;
use LeCercle\Puzzle\SolutionMemo;
use LeCercle\Shared\NotFoundException;
use LeCercle\Tournament\TournamentService;

/**
 * Données publiques lues par les services du site, comme le ferait un visiteur sans compte. `helpWordsFile` : catalogue
 * de l'application (public/js/i18n/<code>.js) qui traduit les questions de l'aide ; null en français. `lang` : langue
 * dans laquelle les leçons sont lues. `legalDir` : textes de la confidentialité et des conditions, un dossier par langue.
 */
final readonly class LiveData implements PublicData
{
    public function __construct(
        private TournamentService $tournaments,
        private GameService $games,
        private LessonLibrary $lessons,
        private PuzzleService $puzzles,
        private SolutionMemo $solutions,
        private string $helpHtmlFile,
        private BlogLibrary $blog,
        private ?string $helpWordsFile = null,
        private Language $lang = Language::French,
        private string $legalDir = '',
    ) {}

    public function tournaments(): array
    {
        return $this->tournaments->list();
    }

    public function tournament(string $id): ?array
    {
        try {
            return $this->tournaments->get($id);
        } catch (NotFoundException) {
            return null;
        }
    }

    public function lessons(): array
    {
        $modified = $this->lessons->modified();

        return array_map(static fn(Lesson $lesson): array => [
            'id' => $lesson->id,
            'slug' => $lesson->slug ?? $lesson->id,
            'kind' => $lesson->kind->value,
            'title' => $lesson->title,
            'summary' => $lesson->summary,
            'modified' => ($modified[$lesson->id] ?? null)?->format('Y-m-d'),
        ], $this->translated());
    }

    public function lesson(string $slug): ?array
    {
        $lessons = $this->translated();
        $lesson = null;
        foreach ($lessons as $one) {
            if (($one->slug ?? $one->id) === $slug) {
                $lesson = $one;
            }
        }
        if ($lesson === null) {
            return null;
        }
        $first = $lesson->steps[0];
        $same = array_column(array_filter($lessons, static fn(Lesson $l): bool => $l->kind === $lesson->kind), 'id');
        $alternates = [Language::French->value => $lesson->id];
        foreach (Language::cases() as $lang) {
            $name = $this->lessons->in($lang->value)->find($lesson->id)?->slug;
            if ($name !== null) {
                $alternates[$lang->value] = $name;
            }
        }

        return [
            'id' => $lesson->id,
            'slug' => $slug,
            'alternates' => $alternates,
            'kind' => $lesson->kind->value,
            'title' => $lesson->title,
            'summary' => $lesson->summary,
            'steps' => $lesson->count(),
            'questions' => \count(array_filter($lesson->steps, static fn($step): bool => $step->find !== null)),
            'place' => (int) array_search($lesson->id, $same, true) + 1,
            'total' => \count($same),
            'text' => $first->text,
            'fen' => LessonFrames::standard()->shownFen($lesson, 0),
            'last' => $first->play === [] ? null : $first->play[\count($first->play) - 1],
            'orientation' => $lesson->orientation,
        ];
    }

    /** @return list<Lesson> les leçons publiées dans cette langue : celles qui n'y sont pas traduites n'y ont pas de page */
    private function translated(): array
    {
        $lessons = $this->lessons->in($this->lang->value)->all();

        return $this->lang === Language::French ? $lessons : array_values(array_filter($lessons, static fn(Lesson $l): bool => $l->slug !== null));
    }

    public function puzzle(): array
    {
        return $this->puzzles->published($this->solutions);
    }

    public function puzzleDay(): string
    {
        return $this->puzzles->day();
    }

    public function faq(): array
    {
        $html = is_file($this->helpHtmlFile) ? file_get_contents($this->helpHtmlFile) : false;

        $words = $this->helpWordsFile === null ? '' : (string) file_get_contents($this->helpWordsFile);

        return $html === false ? [] : HelpFaq::fromHtml($html, HelpFaq::words($words));
    }

    public function articles(): array
    {
        return $this->blog->articles();
    }

    public function article(string $slug): ?array
    {
        return $this->blog->find($slug);
    }

    /** Le HTML est écrit par l'équipe, dans le dépôt, comme celui du blog : il est servi tel quel. */
    public function legal(string $page): ?string
    {
        $file = $this->legalDir . '/' . $this->lang->value . '/' . $page . '.html';
        $html = is_file($file) ? file_get_contents($file) : false;

        return $html === false ? null : $html;
    }

    public function game(string $id): ?array
    {
        try {
            $game = $this->games->get($id);
        } catch (NotFoundException) {
            return null;
        }

        return $game['mode'] === 'online' ? $game : null;
    }
}
