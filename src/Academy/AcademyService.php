<?php

declare(strict_types=1);

namespace LeCercle\Academy;

use LeCercle\Chess\Position;
use LeCercle\Shared\Access;
use LeCercle\Shared\Clock;
use LeCercle\Shared\ForbiddenException;
use LeCercle\Shared\Member;
use LeCercle\Shared\NotFoundException;
use LeCercle\Shared\ValidationException;

/**
 * Académie : leçons pas à pas pour les comptes inscrits. Le membre avance
 * d'étape en étape ; une question se franchit en jouant un coup attendu, ou en
 * demandant la solution après trois essais. On peut revenir sur toute étape
 * déjà débloquée, jamais sauter au-delà.
 */
final class AcademyService
{
    public const TRIES_BEFORE_SOLUTION = 3;

    private const GUEST = 'Crée un compte pour suivre l\'Académie.';
    private const NOT_FOUND = 'Leçon introuvable.';
    private const UNAVAILABLE = 'Étape non disponible.';
    private const ANSWER_FIRST = 'Trouve d\'abord le coup.';
    private const TOO_EARLY = 'La solution s\'affiche après trois essais.';

    public function __construct(
        private readonly LessonLibrary $lessons,
        private readonly ProgressRepository $progress,
        private readonly LessonFrames $frames,
        private readonly AcademyViews $views,
        private readonly Access $access,
        private readonly Clock $clock,
    ) {}

    /** Le même service, qui donne les textes des leçons dans la langue de ce code ; les messages restent en français. */
    public function in(string $lang): self
    {
        return new self($this->lessons->in($lang), $this->progress, $this->frames, $this->views, $this->access, $this->clock);
    }

    /**
     * Les leçons publiées, avec la position qui les présente : celle de la
     * première question (avant d'y répondre), ou de la dernière étape sans question.
     * Ouvert à tous : sans compte inscrit, aucune leçon n'est commencée.
     *
     * @return list<array{id: string, slug: string|null, kind: string, title: string, summary: string, steps: int, status: string, stepReached: int, fen: string, orientation: string}>
     */
    public function catalogue(): array
    {
        $viewer = $this->access->viewer();
        $rows = $viewer === null || $viewer->guest ? [] : $this->byLesson($viewer);
        $list = [];
        foreach ($this->lessons->all() as $lesson) {
            $p = $rows[$lesson->id] ?? null;
            $card = $lesson->count() - 1;
            foreach ($lesson->steps as $i => $step) {
                if ($step->find !== null) {
                    $card = $i;
                    break;
                }
            }
            $list[] = [
                'id' => $lesson->id,
                'slug' => $lesson->slug,
                'kind' => $lesson->kind->value,
                'title' => $lesson->title,
                'summary' => $lesson->summary,
                'steps' => $lesson->count(),
                'status' => $p === null ? 'nouveau' : ($p->finished() ? 'termine' : 'en-cours'),
                'stepReached' => $p === null ? 0 : min($p->stepReached, $lesson->count()),
                'fen' => $this->frames->shownFen($lesson, $card),
                'orientation' => $lesson->orientation,
            ];
        }

        return $list;
    }

    /** @return array{finished: int, total: int} */
    public function summary(): array
    {
        $rows = $this->byLesson($this->member());
        $finished = 0;
        foreach ($this->lessons->all() as $lesson) {
            $finished += ($rows[$lesson->id] ?? null)?->finished() === true ? 1 : 0;
        }

        return ['finished' => $finished, 'total' => \count($this->lessons->all())];
    }

    /**
     * Ouvre la leçon à l'étape la plus avancée ; crée la progression au premier passage.
     *
     * @return array<string, mixed>
     */
    public function open(string $lessonId): array
    {
        [$lesson, $p] = $this->load($lessonId);
        $this->progress->save($p);

        return $this->view($lesson, min($p->stepReached, $lesson->count() - 1), $p);
    }

    /**
     * Relit une étape déjà débloquée.
     *
     * @return array<string, mixed>
     */
    public function step(string $lessonId, int $index): array
    {
        [$lesson, $p] = $this->load($lessonId);
        if ($index < 0 || $index >= $lesson->count() || $index > $p->stepReached) {
            throw new ValidationException(self::UNAVAILABLE);
        }

        return $this->view($lesson, $index, $p);
    }

    /**
     * Passe l'étape d'explication en cours ; à la dernière, termine la leçon.
     *
     * @return array<string, mixed>
     */
    public function advance(string $lessonId, int $index): array
    {
        [$lesson, $p] = $this->load($lessonId);
        $this->requireCurrent($lesson, $p, $index);
        if ($lesson->steps[$index]->find !== null) {
            throw new ValidationException(self::ANSWER_FIRST);
        }
        $p = $p->unlockNext($lesson->count(), $this->clock->now());
        $this->progress->save($p);

        return $this->view($lesson, min($index + 1, $lesson->count() - 1), $p);
    }

    /** @return array{correct: bool, step: array<string, mixed>} */
    public function answer(string $lessonId, int $index, string $uci): array
    {
        [$lesson, $p] = $this->load($lessonId);
        $find = $this->requireQuestion($lesson, $p, $index);
        $frames = $this->frames->of($lesson);
        $shown = Position::fromFen($frames[$index]->shownFen);
        if (!$this->frames->isLegal($shown, $uci)) {
            throw new ValidationException('Coup illégal.');
        }
        $correct = \in_array($uci, $find->accept, true);
        $now = $this->clock->now();
        $p = $correct ? $p->unlockNext($lesson->count(), $now) : $p->wrong($now);
        $this->progress->save($p);

        return ['correct' => $correct, 'step' => $this->views->step($lesson, $frames[$index], $index, $p)];
    }

    /** @return array{hint: string} */
    public function hint(string $lessonId, int $index): array
    {
        [$lesson, $p] = $this->load($lessonId);

        return ['hint' => $this->requireQuestion($lesson, $p, $index)->hint];
    }

    /** @return array<string, mixed> */
    public function solution(string $lessonId, int $index): array
    {
        [$lesson, $p] = $this->load($lessonId);
        $this->requireQuestion($lesson, $p, $index);
        if ($p->wrongAnswers < self::TRIES_BEFORE_SOLUTION) {
            throw new ValidationException(self::TOO_EARLY);
        }
        $p = $p->revealed($lesson->count(), $this->clock->now());
        $this->progress->save($p);

        return $this->view($lesson, $index, $p);
    }

    /**
     * Reprend la leçon au début ; une leçon terminée reste comptée comme telle.
     *
     * @return array<string, mixed>
     */
    public function restart(string $lessonId): array
    {
        [$lesson, $p] = $this->load($lessonId);
        $p = $p->restart($this->clock->now());
        $this->progress->save($p);

        return $this->view($lesson, 0, $p);
    }

    private function member(): Member
    {
        $member = $this->access->member();

        return $member->guest ? throw new ForbiddenException(self::GUEST) : $member;
    }

    /** @return array{Lesson, Progress} la progression est neuve (non enregistrée) au premier passage */
    private function load(string $lessonId): array
    {
        $member = $this->member();
        $lesson = $this->lessons->find($lessonId, $member->isAdmin()) ?? throw new NotFoundException(self::NOT_FOUND);
        $p = $this->progress->find($member->id, $lesson->id) ?? Progress::start($member->id, $lesson->id, $this->clock->now());

        return [$lesson, $p->fitTo($lesson->count())];
    }

    /** @return array<string, Progress> */
    private function byLesson(Member $member): array
    {
        $rows = [];
        foreach ($this->progress->forUser($member->id) as $p) {
            $rows[$p->lessonId] = $p;
        }

        return $rows;
    }

    private function requireCurrent(Lesson $lesson, Progress $p, int $index): void
    {
        if ($index !== $p->stepReached || $index >= $lesson->count()) {
            throw new ValidationException(self::UNAVAILABLE);
        }
    }

    private function requireQuestion(Lesson $lesson, Progress $p, int $index): Find
    {
        $this->requireCurrent($lesson, $p, $index);

        return $lesson->steps[$index]->find ?? throw new ValidationException(self::UNAVAILABLE);
    }

    /** @return array<string, mixed> */
    private function view(Lesson $lesson, int $index, Progress $p): array
    {
        return $this->views->step($lesson, $this->frames->of($lesson)[$index], $index, $p);
    }
}
