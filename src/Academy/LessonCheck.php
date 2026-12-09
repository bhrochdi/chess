<?php

declare(strict_types=1);

namespace LeCercle\Academy;

use LeCercle\Chess\AttackDetector;
use LeCercle\Chess\MoveGenerator;
use LeCercle\Chess\Position;

/**
 * Relecture d'une leçon avant enregistrement. Erreur : un coup écrit en
 * notation anglaise dans un texte (le site note R, D, T, F, C). Avertissement :
 * une question qui mate en un coup mais n'accepte pas tous les mats.
 */
final class LessonCheck
{
    private const ENGLISH = '/(?<!\p{L})[KQBN]x?[a-h]?[1-8]?x?[a-h][1-8]|=[QBN]/u';

    public function __construct(
        private readonly MoveGenerator $moves,
        private readonly LessonFrames $frames,
        private readonly MoveText $text,
    ) {}

    public static function standard(): self
    {
        return new self(new MoveGenerator(new AttackDetector()), LessonFrames::standard(), MoveText::standard());
    }

    /** @return list<string> */
    public function errors(Lesson $lesson): array
    {
        $texts = ['Titre' => $lesson->title, 'Résumé' => $lesson->summary];
        foreach ($lesson->steps as $i => $step) {
            $texts['Étape ' . ($i + 1)] = $step->text;
            if ($step->find !== null) {
                $texts['Étape ' . ($i + 1) . ', indice'] = $step->find->hint;
            }
        }
        $errors = [];
        foreach ($texts as $where => $text) {
            if (preg_match(self::ENGLISH, $text, $m) === 1) {
                $errors[] = "$where : coup en notation anglaise (« {$m[0]} ») ; écris-le à la française (R, D, T, F, C).";
            }
        }

        return $errors;
    }

    /** @return list<string> */
    public function warnings(Lesson $lesson): array
    {
        $warnings = [];
        foreach ($this->frames->of($lesson) as $i => $frame) {
            $find = $lesson->steps[$i]->find;
            if ($find === null) {
                continue;
            }
            $position = Position::fromFen($frame->shownFen);
            $mates = [];
            foreach ($this->moves->legalMoves($position) as $move) {
                $after = $position->apply($move);
                if ($this->moves->legalMoves($after) === [] && $this->moves->isInCheck($after)) {
                    $mates[] = $move->toUci();
                }
            }
            if (!\in_array($find->accept[0], $mates, true)) {
                continue;
            }
            $missing = array_diff($mates, $find->accept);
            if ($missing !== []) {
                $san = array_map(fn(string $uci): string => $this->text->san($position, [$uci]), $missing);
                $warnings[] = 'Étape ' . ($i + 1) . ' : autre mat possible, ' . implode(', ', $san) . ' ; ajoute-le aux coups acceptés.';
            }
        }

        return $warnings;
    }
}
