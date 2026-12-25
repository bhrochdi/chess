<?php

declare(strict_types=1);

namespace LeCercle\Infra\Puzzle;

use LeCercle\Puzzle\Puzzle;
use LeCercle\Puzzle\SolutionMemo;

/**
 * La dernière solution calculée, dans un fichier temporaire : un seul fichier, récrit quand le problème change. Le
 * dossier temporaire peut être vidé, ou refusé : la solution est alors recalculée.
 */
final readonly class FileSolutionMemo implements SolutionMemo
{
    public function __construct(private string $file) {}

    public function recall(Puzzle $puzzle): ?array
    {
        $data = is_file($this->file) ? json_decode((string) @file_get_contents($this->file), true) : null;
        if (!\is_array($data) || ($data['fen'] ?? null) !== $puzzle->fen || ($data['mateIn'] ?? null) !== $puzzle->mateIn) {
            return null;
        }
        ['line' => $line, 'replies' => $replies, 'last' => $last, 'final' => $final] = $data + ['line' => null, 'replies' => null, 'last' => null, 'final' => null];
        if (!\is_array($line) || $line === [] || array_filter($line, \is_string(...)) !== $line || !\is_int($replies) || !\is_string($last) || !\is_string($final)) {
            return null;
        }

        return ['line' => array_values($line), 'replies' => $replies, 'last' => $last, 'final' => $final];
    }

    public function keep(Puzzle $puzzle, array $solution): void
    {
        // Écrit à côté, puis renommé : une page servie au même instant ne lit jamais un fichier à moitié écrit.
        $temp = @tempnam(\dirname($this->file), 'lc-');
        if ($temp === false) {
            return;
        }
        $json = json_encode(['fen' => $puzzle->fen, 'mateIn' => $puzzle->mateIn] + $solution, JSON_THROW_ON_ERROR);
        if (@file_put_contents($temp, $json) === false || !@rename($temp, $this->file)) {
            @unlink($temp);
        }
    }
}
