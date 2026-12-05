<?php

declare(strict_types=1);

namespace LeCercle\Academy;

use LeCercle\Chess\Position;

/**
 * Vue d'une étape pour le navigateur, au format lu par l'échiquier des parties
 * (fen, lastMove, inCheck, legalMoves). Tant qu'une question n'est pas résolue,
 * rien n'y révèle la réponse : ni coup attendu, ni indice, ni réponse adverse.
 */
final class AcademyViews
{
    public function __construct(private readonly LessonFrames $frames) {}

    /** @return array<string, mixed> */
    public function step(Lesson $lesson, StepFrame $frame, int $index, Progress $progress): array
    {
        $question = $lesson->steps[$index]->find !== null;
        $current = $index === $progress->stepReached;
        $solved = $question && $progress->stepReached > $index;
        $open = $question && !$solved;
        $fen = $solved ? $frame->solvedFen : $frame->shownFen;
        $last = $solved ? $frame->solvedLastUci : $frame->lastUci;
        $moves = $solved ? [...$frame->playedSan, (string) $frame->answerSan, ...$frame->thenSan] : $frame->playedSan;
        $position = Position::fromFen($fen);

        return [
            'lessonId' => $lesson->id,
            'title' => $lesson->title,
            'index' => $index,
            'count' => $lesson->count(),
            'kind' => $question ? 'question' : 'explication',
            'text' => $lesson->steps[$index]->text,
            'fen' => $fen,
            'orientation' => $lesson->orientation,
            'lastMove' => $last === null ? null : ['from' => substr($last, 0, 2), 'to' => substr($last, 2, 2)],
            'inCheck' => $this->frames->inCheck($position),
            'legalMoves' => $open ? $this->frames->legalUcis($position) : [],
            'moves' => $moves,
            'solved' => $solved,
            'wrongAnswers' => $current ? $progress->wrongAnswers : 0,
            'solutionAvailable' => $open && $current && $progress->wrongAnswers >= AcademyService::TRIES_BEFORE_SOLUTION,
            'canAdvance' => !$question && $current,
            'finished' => $progress->finished(),
        ];
    }
}
