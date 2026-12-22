<?php

declare(strict_types=1);

namespace LeCercle\Infra\Puzzle;

use LeCercle\Puzzle\Puzzle;
use LeCercle\Puzzle\PuzzleCatalogue;

/** Catalogue lu dans `content/puzzles/catalogue.json` (fabriqué par `bin/generate-puzzles.php`). */
final class JsonPuzzleCatalogue implements PuzzleCatalogue
{
    /** @var list<Puzzle>|null */
    private ?array $puzzles = null;

    public function __construct(private readonly string $file) {}

    public function all(): array
    {
        if ($this->puzzles !== null) {
            return $this->puzzles;
        }
        $data = json_decode((string) file_get_contents($this->file), true, 512, JSON_THROW_ON_ERROR);
        $puzzles = [];
        foreach (\is_array($data) && \is_array($data['puzzles'] ?? null) ? $data['puzzles'] : [] as $row) {
            $puzzles[] = new Puzzle((string) $row['id'], (string) $row['fen'], (int) $row['mateIn']);
        }
        if ($puzzles === []) {
            throw new \RuntimeException('Catalogue de problèmes vide : ' . $this->file);
        }

        return $this->puzzles = $puzzles;
    }
}
