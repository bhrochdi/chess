<?php

declare(strict_types=1);

namespace LeCercle\Infra\Pages;

use LeCercle\Academy\LessonFrames;
use LeCercle\Academy\LessonLibrary;
use LeCercle\Game\GameService;
use LeCercle\Shared\NotFoundException;
use LeCercle\Tournament\TournamentService;

/**
 * Données publiques lues par les services du site, comme le ferait un visiteur sans compte. `helpWordsFile` : catalogue
 * de l'application (public/js/i18n/<code>.js) qui traduit les questions de l'aide ; null en français.
 */
final readonly class LiveData implements PublicData
{
    public function __construct(
        private TournamentService $tournaments,
        private GameService $games,
        private LessonLibrary $lessons,
        private string $helpHtmlFile,
        private BlogLibrary $blog,
        private ?string $helpWordsFile = null,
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
        return array_map(static fn($lesson): array => [
            'id' => $lesson->id,
            'kind' => $lesson->kind->value,
            'title' => $lesson->title,
            'summary' => $lesson->summary,
        ], $this->lessons->all());
    }

    public function lesson(string $id): ?array
    {
        $lesson = $this->lessons->find($id);
        if ($lesson === null) {
            return null;
        }
        $first = $lesson->steps[0];
        $same = array_column(array_filter($this->lessons(), static fn(array $l): bool => $l['kind'] === $lesson->kind->value), 'id');

        return [
            'id' => $lesson->id,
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
