<?php

declare(strict_types=1);

namespace LeCercle\Infra\Pages;

use LeCercle\Academy\LessonLibrary;
use LeCercle\Game\GameService;
use LeCercle\Shared\NotFoundException;
use LeCercle\Tournament\TournamentService;

/** Données publiques lues par les services du site, comme le ferait un visiteur sans compte. */
final readonly class LiveData implements PublicData
{
    public function __construct(
        private TournamentService $tournaments,
        private GameService $games,
        private LessonLibrary $lessons,
        private string $helpHtmlFile,
        private BlogLibrary $blog,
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

    public function faq(): array
    {
        $html = is_file($this->helpHtmlFile) ? file_get_contents($this->helpHtmlFile) : false;

        return $html === false ? [] : HelpFaq::fromHtml($html);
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
