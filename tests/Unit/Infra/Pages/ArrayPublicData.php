<?php

declare(strict_types=1);

namespace LeCercle\Tests\Unit\Infra\Pages;

use LeCercle\Infra\Pages\PublicData;

/** Données publiques fixées par le test. */
final class ArrayPublicData implements PublicData
{
    /**
     * @param list<array<string, mixed>> $tournaments
     * @param array<string, array<string, mixed>> $details
     * @param list<array{id: string, slug?: string, kind: string, title: string, summary: string, modified?: string|null, steps?: non-empty-list<array{text: string, start: string, played: list<string>, fen: string, last: string|null, answer: list<string>, others: list<string>}>, end?: array{fen: string, last: string}, previous?: array{slug: string, title: string}, next?: array{slug: string, title: string}, alternates?: array<string, string>}> $lessons
     * @param list<array{q: string, a: string}> $faq
     * @param list<array{slug: string, title: string, description: string, published: string, modified?: string|null, lesson: string|null, alternates?: array<string, string>, body: string}> $articles
     * @param array<string, array<string, mixed>> $games
     * @param array<string, string> $legal
     * @param array{today: array{day: string, fen: string, side: string, mateIn: int}, yesterday: array{day: string, fen: string, side: string, mateIn: int, line: list<string>, replies: int, last: string, final: string}|null}|null $puzzle
     */
    public function __construct(
        private readonly array $tournaments = [],
        private readonly array $details = [],
        private readonly array $lessons = [],
        private readonly array $faq = [],
        private readonly array $articles = [],
        private readonly array $games = [],
        private readonly array $legal = [],
        private readonly ?array $puzzle = null,
    ) {}

    public function tournaments(): array
    {
        return $this->tournaments;
    }

    public function tournament(string $id): ?array
    {
        return $this->details[$id] ?? null;
    }

    public function lessons(): array
    {
        return array_map(static fn(array $l): array => $l + ['slug' => $l['id']], $this->lessons);
    }

    /**
     * Une étape sur la position du mat du couloir, à compléter par le test.
     *
     * @param array{text?: string, start?: string, played?: list<string>, fen?: string, last?: string|null, answer?: list<string>, others?: list<string>} $override
     * @return array{text: string, start: string, played: list<string>, fen: string, last: string|null, answer: list<string>, others: list<string>}
     */
    public static function step(array $override = []): array
    {
        $fen = $override['fen'] ?? 'r5k1/5ppp/8/8/8/8/P4PPP/1R4K1 w - - 0 1';

        return $override + ['text' => 'Les deux rois sont abrités.', 'start' => $fen, 'played' => [], 'fen' => $fen, 'last' => null, 'answer' => [], 'others' => []];
    }

    public function lesson(string $slug): ?array
    {
        foreach ($this->lessons() as $lesson) {
            if ($lesson['slug'] === $slug) {
                return $lesson + [
                    'steps' => [self::step()], 'end' => null, 'place' => 1, 'total' => 10, 'orientation' => 'white', 'previous' => null, 'next' => null,
                ];
            }
        }

        return null;
    }

    public function puzzle(): array
    {
        return $this->puzzle ?? ['today' => ['day' => $this->puzzleDay(), 'fen' => '7k/8/8/7p/8/8/1R6/R6K w - - 0 1', 'side' => 'w', 'mateIn' => 2], 'yesterday' => null];
    }

    public function puzzleDay(): string
    {
        return '2026-12-25';
    }

    public function faq(): array
    {
        return $this->faq;
    }

    public function legal(string $page): ?string
    {
        return $this->legal[$page] ?? null;
    }

    public function game(string $id): ?array
    {
        return $this->games[$id] ?? null;
    }

    public function articles(): array
    {
        return array_map(static fn(array $a): array => [
            'slug' => $a['slug'], 'title' => $a['title'], 'description' => $a['description'], 'published' => $a['published'], 'modified' => $a['modified'] ?? null, 'lesson' => $a['lesson'],
        ] + (isset($a['alternates']) ? ['alternates' => $a['alternates']] : []), $this->articles);
    }

    public function article(string $slug): ?array
    {
        foreach ($this->articles as $a) {
            if ($a['slug'] === $slug) {
                return $a;
            }
        }

        return null;
    }

    /**
     * @param array<string, mixed> $override
     * @return array<string, mixed>
     */
    public static function game1(array $override = []): array
    {
        return $override + [
            'id' => 'g1', 'mode' => 'online', 'status' => 'playing', 'tc' => ['base' => 300, 'inc' => 3],
            'white' => ['id' => 'u1', 'pseudo' => 'Alice'], 'black' => ['id' => 'u2', 'pseudo' => 'Bob'],
            'moves' => ['e4', 'e5', 'Cf3'], 'result' => null,
        ];
    }

    /**
     * @param array<string, mixed> $override
     * @return array<string, mixed>
     */
    public static function tournament1(array $override = []): array
    {
        return $override + [
            'id' => 't1', 'name' => 'Open d’hiver', 'description' => 'Un tournoi pour tous.', 'format' => 'suisse',
            'tc' => ['base' => 300, 'inc' => 3], 'status' => 'en-cours', 'registrationOpen' => false,
            'players' => [['id' => 'u1', 'pseudo' => 'Alice'], ['id' => 'u2', 'pseudo' => 'Bob']],
            'standings' => [
                ['player' => ['id' => 'u1', 'pseudo' => 'Alice'], 'points' => 1.5, 'played' => 2, 'wins' => 1],
                ['player' => ['id' => 'u2', 'pseudo' => 'Bob'], 'points' => 0.5, 'played' => 2, 'wins' => 0],
            ],
            'startedAt' => 1_765_000_000_000, 'finishedAt' => null,
        ];
    }
}
