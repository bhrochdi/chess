<?php

declare(strict_types=1);

namespace LeCercle\Academy;

use LeCercle\Chess\AttackDetector;
use LeCercle\Chess\Move;
use LeCercle\Chess\MoveGenerator;
use LeCercle\Chess\Position;
use LeCercle\Chess\SanFormatter;
use LeCercle\Shared\ValidationException;

/** Rejoue une leçon coup par coup : refuse tout coup illégal et donne les positions de chaque étape. */
final class LessonFrames
{
    public function __construct(
        private readonly MoveGenerator $moves,
        private readonly SanFormatter $san,
    ) {}

    public static function standard(): self
    {
        $moves = new MoveGenerator(new AttackDetector());

        return new self($moves, new SanFormatter($moves));
    }

    /** @return list<StepFrame> */
    public function of(Lesson $lesson): array
    {
        $position = Position::fromFen($lesson->fen);
        $lastUci = null;
        $frames = [];
        foreach ($lesson->steps as $i => $step) {
            $fail = static fn(string $uci): ValidationException => new ValidationException(
                "Leçon « {$lesson->id} » : étape " . ($i + 1) . ", coup illégal « $uci ».",
            );
            $playedSan = [];
            foreach ($step->play as $uci) {
                [$position, $san] = $this->play($position, $uci) ?? throw $fail($uci);
                $playedSan[] = $san;
                $lastUci = $uci;
            }
            $shownFen = $position->toFen();
            $shownLast = $lastUci;
            $answerSan = null;
            $thenSan = [];
            if ($step->find !== null) {
                foreach ($step->find->accept as $uci) {
                    if (!$this->isLegal($position, $uci)) {
                        throw $fail($uci);
                    }
                }
                $first = $step->find->accept[0];
                [$position, $answerSan] = $this->play($position, $first) ?? throw $fail($first);
                $lastUci = $first;
                foreach ($step->find->then as $uci) {
                    [$position, $san] = $this->play($position, $uci) ?? throw $fail($uci);
                    $thenSan[] = $san;
                    $lastUci = $uci;
                }
            }
            $frames[] = new StepFrame($shownFen, $shownLast, $playedSan, $answerSan, $thenSan, $position->toFen(), $lastUci);
        }

        return $frames;
    }

    /** @return list<string> */
    public function legalUcis(Position $p): array
    {
        return array_map(static fn(Move $m): string => $m->toUci(), $this->moves->legalMoves($p));
    }

    /** @return array<string, string> coups légaux de la position, UCI vers SAN */
    public function legalSan(Position $p): array
    {
        $legal = [];
        foreach ($this->moves->legalMoves($p) as $move) {
            $legal[$move->toUci()] = $this->san->format($p, $move);
        }

        return $legal;
    }

    /** Position d'après un coup ; null si le coup est illégal. */
    public function after(Position $p, string $uci): ?Position
    {
        return $this->play($p, $uci)[0] ?? null;
    }

    public function inCheck(Position $p): bool
    {
        return $this->moves->isInCheck($p);
    }

    /** Comparaison exacte : une promotion doit porter sa lettre. */
    public function isLegal(Position $p, string $uci): bool
    {
        return \in_array($uci, $this->legalUcis($p), true);
    }

    /** @return array{Position, string}|null position d'après et notation SAN ; null si le coup est illégal */
    private function play(Position $p, string $uci): ?array
    {
        foreach ($this->moves->legalMoves($p) as $move) {
            if ($move->toUci() === $uci) {
                return [$p->apply($move), $this->san->format($p, $move)];
            }
        }

        return null;
    }
}
