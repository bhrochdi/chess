<?php

declare(strict_types=1);

namespace LeCercle\Academy;

/**
 * Progression d'un membre dans une leçon. stepReached va de 0 au nombre
 * d'étapes : c'est la plus haute étape débloquée, et il vaut ce nombre une
 * fois la leçon terminée. finishedAt, une fois posé, ne bouge plus.
 */
final readonly class Progress
{
    public function __construct(
        public string $userId,
        public string $lessonId,
        public int $stepReached,
        public int $wrongAnswers,
        public int $solutionsShown,
        public \DateTimeImmutable $startedAt,
        public \DateTimeImmutable $updatedAt,
        public ?\DateTimeImmutable $finishedAt,
    ) {}

    public static function start(string $userId, string $lessonId, \DateTimeImmutable $now): self
    {
        return new self($userId, $lessonId, 0, 0, 0, $now, $now, null);
    }

    /** Débloque l'étape suivante ; atteindre $count termine la leçon. */
    public function unlockNext(int $count, \DateTimeImmutable $now): self
    {
        $step = min($this->stepReached + 1, $count);

        return new self(
            $this->userId,
            $this->lessonId,
            $step,
            0,
            $this->solutionsShown,
            $this->startedAt,
            $now,
            $this->finishedAt ?? ($step === $count ? $now : null),
        );
    }

    public function wrong(\DateTimeImmutable $now): self
    {
        return new self($this->userId, $this->lessonId, $this->stepReached, $this->wrongAnswers + 1, $this->solutionsShown, $this->startedAt, $now, $this->finishedAt);
    }

    /** Solution montrée : comptée, puis l'étape suivante est débloquée. */
    public function revealed(int $count, \DateTimeImmutable $now): self
    {
        return (new self($this->userId, $this->lessonId, $this->stepReached, $this->wrongAnswers, $this->solutionsShown + 1, $this->startedAt, $now, $this->finishedAt))
            ->unlockNext($count, $now);
    }

    /** Reprend la leçon au début ; une leçon terminée le reste. */
    public function restart(\DateTimeImmutable $now): self
    {
        return new self($this->userId, $this->lessonId, 0, 0, $this->solutionsShown, $this->startedAt, $now, $this->finishedAt);
    }

    /**
     * Progression ajustée à une leçon raccourcie par l'administration : un
     * membre en cours reprend à la dernière étape, une leçon finie le reste.
     */
    public function fitTo(int $count): self
    {
        $step = min($this->stepReached, $this->finished() ? $count : $count - 1);

        return $step === $this->stepReached
            ? $this
            : new self($this->userId, $this->lessonId, $step, 0, $this->solutionsShown, $this->startedAt, $this->updatedAt, $this->finishedAt);
    }

    public function finished(): bool
    {
        return $this->finishedAt !== null;
    }
}
