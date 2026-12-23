<?php

declare(strict_types=1);

namespace LeCercle\Academy;

use LeCercle\Chess\AttackDetector;
use LeCercle\Chess\Move;
use LeCercle\Chess\MoveGenerator;
use LeCercle\Chess\Position;
use LeCercle\Chess\SanFormatter;
use LeCercle\Chess\Square;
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
            $fail = static fn(string $uci): ValidationException => self::illegal($lesson, $i, $uci);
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

    /**
     * Position montrée à une étape, comme of() mais sans écrire les coups ni contrôler
     * les réponses acceptées : le catalogue la demande pour toutes les leçons à la fois.
     */
    public function shownFen(Lesson $lesson, int $index): string
    {
        $position = Position::fromFen($lesson->fen);
        foreach ($lesson->steps as $i => $step) {
            $position = $this->follow($lesson, $i, $position, $step->play);
            if ($i === $index) {
                break;
            }
            if ($step->find !== null) {
                $position = $this->follow($lesson, $i, $position, [$step->find->accept[0], ...$step->find->then]);
            }
        }

        return $position->toFen();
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

    /** @param list<string> $ucis coups joués à la suite ; seule la pièce qui bouge est examinée */
    private function follow(Lesson $lesson, int $step, Position $position, array $ucis): Position
    {
        foreach ($ucis as $uci) {
            $next = null;
            foreach ($this->moves->legalMovesFrom($position, Square::fromAlgebraic(substr($uci, 0, 2))) as $move) {
                if ($move->toUci() === $uci) {
                    $next = $position->apply($move);
                    break;
                }
            }
            $position = $next ?? throw self::illegal($lesson, $step, $uci);
        }

        return $position;
    }

    private static function illegal(Lesson $lesson, int $step, string $uci): ValidationException
    {
        return new ValidationException("Leçon « {$lesson->id} » : étape " . ($step + 1) . ", coup illégal « $uci ».");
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
