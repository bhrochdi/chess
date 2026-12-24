<?php

declare(strict_types=1);

namespace LeCercle\Academy;

use LeCercle\Chess\Position;
use LeCercle\Shared\Access;
use LeCercle\Shared\AdminJournal;
use LeCercle\Shared\Clock;
use LeCercle\Shared\ConflictException;
use LeCercle\Shared\JournalLine;
use LeCercle\Shared\NotFoundException;
use LeCercle\Shared\TransactionRunner;
use LeCercle\Shared\ValidationException;

/**
 * Éditeur des leçons, réservé aux administrateurs. Chaque enregistrement
 * rejoue la leçon : un coup illégal ou un coup noté à l'anglaise dans un texte
 * est refusé, brouillon compris. Une leçon naît en brouillon ; seul un
 * brouillon se supprime.
 */
final class LessonEditor
{
    private const NOT_FOUND = 'Leçon introuvable.';

    public function __construct(
        private readonly LessonRepository $lessons,
        private readonly LessonForm $form,
        private readonly LessonCheck $check,
        private readonly LessonFrames $frames,
        private readonly Access $access,
        private readonly AdminJournal $journal,
        private readonly Clock $clock,
        private readonly TransactionRunner $transactions,
    ) {}

    /**
     * Esquisse d'une leçon incomplète, pour l'aperçu seulement : textes vides
     * remplis, question sans coup accepté lue comme une explication. Les coups,
     * eux, restent contrôlés.
     *
     * @param array<mixed> $input
     *
     * @return array<mixed>
     */
    private static function sketch(array $input): array
    {
        $filled = static fn(mixed $v): string => \is_string($v) && trim($v) !== '' ? $v : '…';
        $input['title'] = $filled($input['title'] ?? null);
        $input['summary'] = $filled($input['summary'] ?? null);
        $steps = \is_array($input['steps'] ?? null) ? $input['steps'] : [];
        foreach ($steps as $i => $step) {
            if (!\is_array($step)) {
                continue;
            }
            $step['text'] = $filled($step['text'] ?? null);
            $step['hint'] = $filled($step['hint'] ?? null);
            if (trim(\is_string($step['accept'] ?? null) ? $step['accept'] : '') === '') {
                $step['type'] = 'explication';
            }
            $steps[$i] = $step;
        }
        $input['steps'] = $steps;

        return $input;
    }

    /** @return list<array{id: string, kind: string, title: string, status: string, position: int, steps: int}> */
    public function list(): array
    {
        $this->access->admin();

        return array_map(static fn(LessonRecord $r): array => [
            'id' => $r->lesson->id,
            'kind' => $r->lesson->kind->value,
            'title' => $r->lesson->title,
            'status' => $r->status->value,
            'position' => $r->position,
            'steps' => $r->lesson->count(),
        ], $this->lessons->list());
    }

    /** @return array<string, mixed> */
    public function get(string $id): array
    {
        $this->access->admin();

        return $this->form->toArray($this->record($id));
    }

    /**
     * Positions de chaque étape d'une leçon en cours d'écriture, sans l'enregistrer.
     *
     * @param array<mixed> $input
     *
     * @return array{steps: list<array{fen: string, lastMove: ?string, moves: list<string>, legal: array<string, string>, replyFen?: string, replyLegal?: array<string, string>}>, errors: list<string>, warnings: list<string>}
     */
    public function preview(array $input): array
    {
        $this->access->admin();
        $errors = null;
        try {
            $lesson = $this->form->toLesson($input, 'apercu');
        } catch (ValidationException $e) {
            $errors = [$e->getMessage()];
            // Leçon en cours d'écriture : les positions restent utiles à l'échiquier de l'éditeur.
            try {
                $lesson = $this->form->toLesson(self::sketch($input), 'apercu');
            } catch (ValidationException) {
                return ['steps' => [], 'errors' => $errors, 'warnings' => []];
            }
        }
        $steps = [];
        foreach ($this->frames->of($lesson) as $i => $f) {
            $shown = Position::fromFen($f->shownFen);
            $step = ['fen' => $f->shownFen, 'lastMove' => $f->lastUci, 'moves' => $f->playedSan, 'legal' => $this->frames->legalSan($shown)];
            $find = $lesson->steps[$i]->find;
            // of() a déjà vérifié le premier coup accepté : la position d'après existe.
            $reply = $find !== null ? $this->frames->after($shown, $find->accept[0]) : null;
            if ($reply !== null) {
                $step['replyFen'] = $reply->toFen();
                $step['replyLegal'] = $this->frames->legalSan($reply);
            }
            $steps[] = $step;
        }

        if ($errors !== null) {
            return ['steps' => $steps, 'errors' => $errors, 'warnings' => []];
        }

        return ['steps' => $steps, 'errors' => $this->check->errors($lesson), 'warnings' => $this->check->warnings($lesson)];
    }

    /**
     * @param array<mixed> $input
     *
     * @return array{lesson: array<string, mixed>, warnings: list<string>}
     */
    public function create(array $input): array
    {
        $admin = $this->access->admin();

        return $this->transactions->run(function () use ($admin, $input): array {
            $id = $this->freeId(\is_string($input['title'] ?? null) ? $input['title'] : '');
            $lesson = $this->checked($input, $id);
            $now = $this->clock->now();
            $record = new LessonRecord($lesson, LessonStatus::Draft, $this->lessons->nextPosition($lesson->kind), $admin->id, $now, $now);
            $this->lessons->save($record);
            $this->journal->record($admin->id, JournalLine::of('Création de la leçon « {0} »', $lesson->title));

            return ['lesson' => $this->form->toArray($record), 'warnings' => $this->check->warnings($lesson)];
        });
    }

    /**
     * @param array<mixed> $input
     *
     * @return array{lesson: array<string, mixed>, warnings: list<string>}
     */
    public function update(string $id, array $input): array
    {
        $admin = $this->access->admin();

        return $this->transactions->run(function () use ($admin, $id, $input): array {
            $old = $this->record($id);
            $lesson = $this->checked($input, $id);
            $position = $lesson->kind === $old->lesson->kind ? $old->position : $this->lessons->nextPosition($lesson->kind);
            $record = new LessonRecord($lesson, $old->status, $position, $old->createdBy, $old->createdAt, $this->clock->now());
            $this->lessons->save($record);
            $this->journal->record($admin->id, JournalLine::of('Leçon « {0} » modifiée', $lesson->title));

            return ['lesson' => $this->form->toArray($record), 'warnings' => $this->check->warnings($lesson)];
        });
    }

    /** @return array<string, mixed> */
    public function setStatus(string $id, string $status): array
    {
        $admin = $this->access->admin();
        $new = LessonStatus::tryFrom($status) ?? throw new ValidationException('État inconnu : « draft » ou « published ».');

        return $this->transactions->run(function () use ($admin, $id, $new): array {
            $old = $this->record($id);
            $record = new LessonRecord($old->lesson, $new, $old->position, $old->createdBy, $old->createdAt, $this->clock->now());
            $this->lessons->save($record);
            $title = $old->lesson->title;
            $this->journal->record($admin->id, $new === LessonStatus::Published
                ? JournalLine::of('Leçon « {0} » publiée', $title)
                : JournalLine::of('Leçon « {0} » dépubliée', $title));

            return $this->form->toArray($record);
        });
    }

    /** @return list<array{id: string, kind: string, title: string, status: string, position: int, steps: int}> */
    public function move(string $id, string $direction): array
    {
        $this->access->admin();
        $kind = $this->record($id)->lesson->kind;
        $ids = [];
        foreach ($this->lessons->list() as $r) {
            if ($r->lesson->kind === $kind) {
                $ids[] = $r->lesson->id;
            }
        }
        $from = array_flip($ids)[$id];
        $to = match ($direction) {
            'up' => $from - 1,
            'down' => $from + 1,
            default => throw new ValidationException('Direction « up » ou « down » attendue.'),
        };
        if ($to >= 0 && $to < \count($ids)) {
            [$ids[$from], $ids[$to]] = [$ids[$to], $ids[$from]];
            $this->lessons->reorder($kind, array_values($ids));
        }

        return $this->list();
    }

    public function delete(string $id): void
    {
        $admin = $this->access->admin();
        $this->transactions->run(function () use ($admin, $id): void {
            $record = $this->record($id);
            if ($record->status === LessonStatus::Published) {
                throw new ConflictException('Dépublie la leçon avant de la supprimer.');
            }
            $this->lessons->delete($id);
            $this->journal->record($admin->id, JournalLine::of('Leçon « {0} » supprimée', $record->lesson->title));
        });
    }

    private function record(string $id): LessonRecord
    {
        return $this->lessons->get($id) ?? throw new NotFoundException(self::NOT_FOUND);
    }

    /** @param array<mixed> $input */
    private function checked(array $input, string $id): Lesson
    {
        $lesson = $this->form->toLesson($input, $id);
        $errors = $this->check->errors($lesson);

        return $errors === [] ? $lesson : throw new ValidationException(implode("\n", $errors));
    }

    /** Identifiant tiré du titre, suivi de -2, -3… s'il est déjà pris. */
    private function freeId(string $title): string
    {
        $base = LessonSlug::from($title);
        if ($base === '') {
            throw new ValidationException('Titre sans lettre ni chiffre.');
        }
        $id = $base;
        for ($n = 2; $this->lessons->get($id) !== null; ++$n) {
            $id = rtrim(substr($base, 0, 64 - \strlen("-$n")), '-') . "-$n";
        }

        return $id;
    }
}
