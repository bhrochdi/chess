<?php

declare(strict_types=1);

namespace LeCercle\Academy;

use LeCercle\Chess\Position;
use LeCercle\Shared\ValidationException;

/**
 * Passage entre le formulaire de l'éditeur et la leçon. Le formulaire note les
 * coups en notation algébrique anglaise (ou UCI) : `{ kind, title, summary,
 * fen, orientation, steps: [{ type, text, play, accept, hint, reply }] }`,
 * `type` valant `explication` ou `question`. La leçon les garde en UCI.
 */
final class LessonForm
{
    public function __construct(private readonly MoveText $moves) {}

    public static function standard(): self
    {
        return new self(MoveText::standard());
    }

    /**
     * @param array<mixed> $input
     *
     * @throws ValidationException coup illégal (« Étape N : … ») ou leçon mal formée
     */
    public function toLesson(array $input, string $id): Lesson
    {
        try {
            $position = Position::fromFen(self::str($input, 'fen'));
        } catch (\InvalidArgumentException) {
            throw new ValidationException('Position de départ (FEN) invalide.');
        }
        $rawSteps = \is_array($input['steps'] ?? null) ? array_values($input['steps']) : [];
        $steps = [];
        foreach ($rawSteps as $i => $raw) {
            $raw = \is_array($raw) ? $raw : [];
            try {
                [$play, $position] = $this->moves->parse($position, self::str($raw, 'play'));
                $step = ['text' => self::str($raw, 'text'), 'play' => $play];
                if (self::str($raw, 'type') === 'question') {
                    $accept = $this->moves->parseAlternatives($position, self::str($raw, 'accept'));
                    $then = [];
                    if ($accept !== []) {
                        [, $position] = $this->moves->parse($position, $accept[0]);
                        [$then, $position] = $this->moves->parse($position, self::str($raw, 'reply'));
                    }
                    $step['find'] = ['accept' => $accept, 'hint' => self::str($raw, 'hint'), 'then' => $then];
                }
            } catch (ValidationException $e) {
                throw new ValidationException('Étape ' . ($i + 1) . ' : ' . $e->getMessage(), 0, $e);
            }
            $steps[] = $step;
        }

        return Lesson::fromArray([
            'id' => $id,
            'kind' => self::str($input, 'kind'),
            'title' => trim(self::str($input, 'title')),
            'summary' => trim(self::str($input, 'summary')),
            'fen' => self::str($input, 'fen'),
            'orientation' => self::str($input, 'orientation') ?: 'white',
            'steps' => $steps,
        ]);
    }

    /** @return array<string, mixed> la leçon au format du formulaire, avec son identifiant, son état et sa place */
    public function toArray(LessonRecord $record): array
    {
        $l = $record->lesson;
        $position = Position::fromFen($l->fen);
        $steps = [];
        foreach ($l->steps as $step) {
            $row = ['type' => 'explication', 'text' => $step->text, 'play' => $this->moves->san($position, $step->play), 'accept' => '', 'hint' => '', 'reply' => ''];
            [, $position] = $this->moves->parse($position, implode(' ', $step->play));
            if ($step->find !== null) {
                $at = $position;
                $row['type'] = 'question';
                $row['accept'] = implode(' ', array_map(fn(string $uci): string => $this->moves->san($at, [$uci]), $step->find->accept));
                $row['hint'] = $step->find->hint;
                [, $position] = $this->moves->parse($position, $step->find->accept[0]);
                $row['reply'] = $this->moves->san($position, $step->find->then);
                [, $position] = $this->moves->parse($position, implode(' ', $step->find->then));
            }
            $steps[] = $row;
        }

        return [
            'id' => $l->id,
            'kind' => $l->kind->value,
            'title' => $l->title,
            'summary' => $l->summary,
            'fen' => $l->fen,
            'orientation' => $l->orientation,
            'status' => $record->status->value,
            'position' => $record->position,
            'steps' => $steps,
        ];
    }

    /** @param array<mixed> $data */
    private static function str(array $data, string $key): string
    {
        $value = $data[$key] ?? '';

        return \is_string($value) ? $value : '';
    }
}
