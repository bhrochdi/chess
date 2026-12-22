<?php

declare(strict_types=1);

namespace LeCercle\Puzzle;

use LeCercle\Chess\Color;
use LeCercle\Chess\Move;
use LeCercle\Chess\MoveGenerator;
use LeCercle\Chess\Position;
use LeCercle\Chess\SanFormatter;
use LeCercle\Shared\Access;
use LeCercle\Shared\Clock;
use LeCercle\Shared\ConflictException;
use LeCercle\Shared\Member;
use LeCercle\Shared\ValidationException;

/**
 * Problème du jour : un seul pour tout le monde, qui change à minuit (UTC). Le serveur juge : le navigateur envoie les
 * coups du joueur depuis la position de départ, le serveur les rejoue, répond à chacun par la défense la plus
 * tenace (la même à chaque fois, donc sans état entre deux requêtes) et ne dit « résolu » que s'il y a mat.
 * Tout le monde peut chercher ; seuls les comptes inscrits gardent leur série de jours résolus.
 */
final class PuzzleService
{
    public const STREAK_DAYS_READ = 400;

    private const OUTDATED = 'Le problème a changé : recharge la page.';
    private const ILLEGAL = 'Coup illégal.';
    private const TOO_MANY = 'Trop de coups pour ce problème.';

    public function __construct(
        private readonly PuzzleCatalogue $catalogue,
        private readonly SolveRepository $solves,
        private readonly MateSolver $solver,
        private readonly MoveGenerator $moves,
        private readonly SanFormatter $san,
        private readonly Access $access,
        private readonly Clock $clock,
    ) {}

    /**
     * Le problème du jour, et la série du visiteur s'il a un compte inscrit.
     *
     * @return array<string, mixed>
     */
    public function today(): array
    {
        $day = $this->day();
        $puzzle = $this->puzzleOf($day);
        $position = Position::fromFen($puzzle->fen);
        $member = $this->registered();
        $days = $member === null ? [] : $this->solves->days($member->id, self::STREAK_DAYS_READ);

        return [
            'day' => $day,
            'fen' => $puzzle->fen,
            'side' => $position->sideToMove() === Color::White ? 'w' : 'b',
            'mateIn' => $puzzle->mateIn,
            'board' => $this->board($day, $position, null, []),
            'registered' => $member !== null,
            'solved' => $member !== null && \in_array($day, $days, true),
            'streak' => $member === null ? null : $this->streakOf($days, $day),
        ];
    }

    /**
     * Rejoue les coups du joueur (UCI, un par tour, depuis la position de départ).
     *
     * `wrong` : le dernier coup ne mène pas au mat forcé ; `continue` : bon coup, `reply` est la réponse de l'adversaire ;
     * `solved` : mat. `shown` liste les positions à dessiner (coups légaux, échec, dernier coup), dans l'ordre.
     *
     * @param list<string> $uci
     *
     * @return array<string, mixed>
     *
     * @throws ConflictException   le jour envoyé n'est plus le jour courant
     * @throws ValidationException coup illégal ou en trop
     */
    public function attempt(string $day, array $uci): array
    {
        $puzzle = $this->puzzleFor($day);
        if ($uci === [] || \count($uci) > $puzzle->mateIn) {
            throw new ValidationException($uci === [] ? self::ILLEGAL : self::TOO_MANY);
        }
        $position = Position::fromFen($puzzle->fen);
        $played = [];
        $reply = null;
        $move = null;
        foreach ($uci as $i => $text) {
            if ($reply !== null) {
                $position = $position->apply($reply);
                $played[] = $reply->toUci();
                $reply = null;
            }
            $move = $this->legal($position, $text);
            $remaining = $puzzle->mateIn - $i;
            if (!$this->solver->forcesMate($position, $move, $remaining)) {
                return ['status' => 'wrong'];
            }
            $position = $position->apply($move);
            $played[] = $move->toUci();
            if ($this->solver->isMate($position)) {
                if ($i !== \count($uci) - 1) {
                    throw new ValidationException(self::TOO_MANY);
                }

                return ['status' => 'solved', 'shown' => [$this->board($day, $position, $move, $played)]] + $this->recordSolve($day);
            }
            $reply = $this->solver->stubbornestDefence($position, $remaining - 1);
        }

        if ($reply === null) {
            return ['status' => 'wrong'];
        }
        $afterMove = $this->board($day, $position, $move, $played);
        $position = $position->apply($reply);
        $played[] = $reply->toUci();

        // `shown` : les deux positions à montrer l'une après l'autre, le coup du joueur puis la réponse.
        return ['status' => 'continue', 'reply' => $reply->toUci(), 'shown' => [$afterMove, $this->board($day, $position, $reply, $played)]];
    }

    /**
     * La solution, en notation algébrique : le coup clé, la défense la plus tenace, le mat. Ne compte pas comme une
     * résolution.
     *
     * @return array{line: list<string>}
     *
     * @throws ConflictException
     */
    public function solution(string $day): array
    {
        $puzzle = $this->puzzleFor($day);
        $position = Position::fromFen($puzzle->fen);
        $line = [];
        for ($remaining = $puzzle->mateIn; $remaining >= 1; --$remaining) {
            $keys = $this->solver->keyMoves($position, $remaining);
            if ($keys === []) {
                break;
            }
            // Plusieurs coups clés possibles : le premier par ordre UCI, pour une solution stable.
            usort($keys, static fn(Move $a, Move $b): int => $a->toUci() <=> $b->toUci());
            $line[] = $this->san->format($position, $keys[0]);
            $position = $position->apply($keys[0]);
            if ($remaining === 1 || $this->solver->isMate($position)) {
                break;
            }
            $reply = $this->solver->stubbornestDefence($position, $remaining - 1);
            if ($reply === null) {
                break;
            }
            $line[] = $this->san->format($position, $reply);
            $position = $position->apply($reply);
        }

        return ['line' => $line];
    }

    /** @return array<string, mixed> */
    private function recordSolve(string $day): array
    {
        $member = $this->registered();
        if ($member === null) {
            return ['registered' => false, 'streak' => null];
        }
        $this->solves->record($member->id, $day, $this->clock->now());

        return ['registered' => true, 'streak' => $this->streakOf($this->solves->days($member->id, self::STREAK_DAYS_READ), $day)];
    }

    /**
     * Position telle que l'échiquier du navigateur la dessine : même forme que l'Académie et les parties.
     *
     * @param list<string> $played coups UCI joués depuis la position de départ
     *
     * @return array<string, mixed>
     */
    private function board(string $day, Position $position, ?Move $last, array $played): array
    {
        return [
            'id' => 'puzzle-' . $day,
            'fen' => $position->toFen(),
            'legalMoves' => array_map(static fn(Move $m): string => $m->toUci(), $this->moves->legalMoves($position)),
            'inCheck' => $this->moves->isInCheck($position),
            'lastMove' => $last === null ? null : ['from' => $last->from->toAlgebraic(), 'to' => $last->to->toAlgebraic()],
            'moves' => $played,
        ];
    }

    /**
     * @param list<string> $days
     *
     * @return array{current: int, best: int}
     */
    private function streakOf(array $days, string $today): array
    {
        $streak = Streak::of($days, $today);

        return ['current' => $streak->current, 'best' => $streak->best];
    }

    /** Le visiteur s'il est un compte inscrit actif ; null pour un visiteur, un invité ou un compte suspendu. */
    private function registered(): ?Member
    {
        $member = $this->access->viewer();

        return $member === null || $member->guest || $member->suspended ? null : $member;
    }

    private function day(): string
    {
        return $this->clock->now()->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d');
    }

    /** @throws ConflictException */
    private function puzzleFor(string $day): Puzzle
    {
        if ($day !== $this->day()) {
            throw new ConflictException(self::OUTDATED);
        }

        return $this->puzzleOf($day);
    }

    private function puzzleOf(string $day): Puzzle
    {
        $all = $this->catalogue->all();
        $number = intdiv((new \DateTimeImmutable($day . ' 00:00:00', new \DateTimeZone('UTC')))->getTimestamp(), 86400);

        return $all[$number % \count($all)];
    }

    /** @throws ValidationException */
    private function legal(Position $position, string $uci): Move
    {
        foreach ($this->moves->legalMoves($position) as $move) {
            if ($move->toUci() === $uci) {
                return $move;
            }
        }

        throw new ValidationException(self::ILLEGAL);
    }
}
