<?php

declare(strict_types=1);

namespace LeCercle\Game;

use LeCercle\Chess\Ai\GameAnalyzer;
use LeCercle\Chess\Ai\MoveMark;
use LeCercle\Chess\Color;
use LeCercle\Chess\Position;
use LeCercle\Shared\Access;
use LeCercle\Shared\Clock;
use LeCercle\Shared\ConflictException;
use LeCercle\Shared\Millis;
use LeCercle\Shared\NotFoundException;
use LeCercle\Shared\Throttle;
use LeCercle\Shared\TooManyRequestsException;

/**
 * Analyse à la demande d'une partie terminée : l'ordinateur juge chaque coup. Le calcul est lourd, donc réservé
 * aux comptes connectés, limité en débit, refusé au-delà de MAX_PLIES demi-coups, et fait une seule fois par partie :
 * le résultat est gardé, et le relire ne coûte rien.
 */
final class GameAnalysisService
{
    public const MAX_PLIES = 80;
    /** Calculs par compte en dix minutes ; relire une analyse déjà faite n'en compte pas. */
    public const MAX_RUNS = 6;
    public const RUN_WINDOW_MS = 600_000;
    public const TOO_MANY_RUNS = 'Tu as demandé trop d’analyses. Patiente quelques minutes.';
    public const NOT_FINISHED = 'L’analyse est possible une fois la partie terminée.';
    public const TOO_LONG = 'Partie trop longue pour l’analyse (80 demi-coups au plus).';
    public const NO_MOVE = 'Aucun coup à analyser.';

    public function __construct(
        private readonly GameRepository $games,
        private readonly AnalysisRepository $analyses,
        private readonly Access $access,
        private readonly Clock $clock,
        private readonly Throttle $throttle,
        private readonly ChessRules $rules,
        private readonly GameAnalyzer $analyzer,
    ) {}

    /**
     * Analyse déjà faite de la partie, ou null ; la même visibilité que la partie.
     *
     * @return array<string, mixed>|null
     */
    public function find(string $gameId): ?array
    {
        $this->readable($gameId);

        return $this->analyses->find($gameId);
    }

    /**
     * Analyse de la partie : celle qui est gardée, sinon calculée maintenant puis gardée.
     *
     * @return array<string, mixed>
     */
    public function analyze(string $gameId): array
    {
        $actor = $this->access->member();
        $game = $this->readable($gameId);
        if ($game->status() !== GameStatus::Finished) {
            throw new ConflictException(self::NOT_FINISHED);
        }
        if ($game->plyCount() === 0) {
            throw new ConflictException(self::NO_MOVE);
        }
        if ($game->plyCount() > self::MAX_PLIES) {
            throw new ConflictException(self::TOO_LONG);
        }
        $stored = $this->analyses->find($gameId);
        if ($stored !== null) {
            return $stored;
        }
        if (!$this->throttle->allow('analysis:' . $actor->id, self::MAX_RUNS, self::RUN_WINDOW_MS, Millis::of($this->clock->now()))) {
            throw new TooManyRequestsException(self::TOO_MANY_RUNS);
        }

        $analysis = $this->compute($game);
        $this->analyses->save($gameId, $analysis, $this->clock->now());

        return $analysis;
    }

    /** @return array<string, mixed> */
    private function compute(Game $game): array
    {
        $frames = $game->frames($this->rules);
        $chess960 = $game->isChess960();
        $start = Position::fromFen($frames[0]->fen, $chess960);
        $moves = [];
        $position = $start;
        foreach (\array_slice($frames, 1) as $frame) {
            $move = $this->rules->moveFromUci($position, $frame->lastUci ?? throw new \LogicException('Image sans coup.'));
            $moves[] = $move;
            $position = $position->apply($move);
        }

        $verdicts = $this->analyzer->analyze($start, $moves);
        $played = $game->moves();
        $plies = [];
        $losses = [Color::White->value => [], Color::Black->value => []];
        $marks = [
            Color::White->value => ['inaccuracies' => 0, 'mistakes' => 0, 'blunders' => 0],
            Color::Black->value => ['inaccuracies' => 0, 'mistakes' => 0, 'blunders' => 0],
        ];
        foreach ($verdicts as $i => $v) {
            $ply = ['uci' => $v->played->toUci(), 'san' => $played[$i]->san, 'eval' => $v->scoreAfter, 'loss' => $v->loss];
            if ($v->mark !== MoveMark::None) {
                $before = Position::fromFen($frames[$i]->fen, $chess960);
                $ply['mark'] = $v->mark->value;
                $ply['best'] = $v->best === null ? null : ['uci' => $v->best->toUci(), 'san' => $this->rules->san($before, $v->best)];
                $marks[$v->mover->value][match ($v->mark) {
                    MoveMark::Inaccuracy => 'inaccuracies',
                    MoveMark::Mistake => 'mistakes',
                    MoveMark::Blunder => 'blunders',
                    MoveMark::None => throw new \LogicException('Coup sans annotation.'),
                }]++;
            }
            $plies[] = $ply;
            $losses[$v->mover->value][] = $v->loss;
        }

        return [
            'depth' => $this->analyzer->depth(),
            'startEval' => $verdicts[0]->scoreBefore,
            'plies' => $plies,
            'summary' => [
                'w' => ['acpl' => self::average($losses[Color::White->value])] + $marks[Color::White->value],
                'b' => ['acpl' => self::average($losses[Color::Black->value])] + $marks[Color::Black->value],
            ],
        ];
    }

    /** @param list<int> $losses */
    private static function average(array $losses): ?int
    {
        return $losses === [] ? null : (int) round(array_sum($losses) / \count($losses));
    }

    private function readable(string $gameId): Game
    {
        $game = $this->games->get($gameId);
        // Même règle que les parties : seule une partie en ligne se lit sans en être le propriétaire.
        if ($game->mode() !== GameMode::Online && $game->ownerId() !== $this->access->viewer()?->id) {
            throw new NotFoundException('Partie introuvable.');
        }

        return $game;
    }
}
