<?php

declare(strict_types=1);

namespace LeCercle\Game;

use LeCercle\Chess\Ai\AiLevel;
use LeCercle\Chess\Ai\RandomSource;
use LeCercle\Chess\Color;
use LeCercle\Chess\Position;
use LeCercle\Chess\Result;
use LeCercle\Shared\Access;
use LeCercle\Shared\AdminJournal;
use LeCercle\Shared\Clock;
use LeCercle\Shared\ConflictException;
use LeCercle\Shared\ForbiddenException;
use LeCercle\Shared\JournalLine;
use LeCercle\Shared\Member;
use LeCercle\Shared\Members;
use LeCercle\Shared\Millis;
use LeCercle\Shared\NotFoundException;
use LeCercle\Shared\Throttle;
use LeCercle\Shared\TimeControl;
use LeCercle\Shared\TooManyRequestsException;
use LeCercle\Shared\TransactionRunner;
use LeCercle\Shared\ValidationException;

/**
 * Cas d'usage des parties : chaque écriture passe par Access::member() puis une transaction qui verrouille la partie ;
 * la réponse est construite après les écritures, à un instant relu sur l'horloge.
 */
final class GameService
{
    public const LOBBY_FINISHED_WINDOW = 'PT2H';
    public const LOBBY_LIMIT = 30;
    public const MINE_LIMIT = 10;
    public const ADMIN_LIST_LIMIT = 200;
    public const HISTORY_LIMIT = 20;
    public const HISTORY_MAX_OFFSET = 10_000;
    public const PLAYER_HISTORY_LIMIT = 10;

    /** Créations par compte en dix minutes : défis en ligne d'une part, parties locales ou contre l'ordinateur de l'autre. */
    public const MAX_CHALLENGES = 5;
    public const MAX_LOCAL_GAMES = 30;
    public const CREATE_WINDOW_MS = 600_000;
    public const TOO_MANY_CHALLENGES = 'Tu as créé trop de défis. Patiente quelques minutes.';
    public const TOO_MANY_GAMES = 'Tu crées des parties trop vite. Patiente quelques minutes.';

    private readonly PgnWriter $pgn;

    public function __construct(
        private readonly GameRepository $games,
        private readonly Access $access,
        private readonly Members $members,
        private readonly AdminJournal $journal,
        private readonly Clock $clock,
        private readonly TransactionRunner $transactions,
        private readonly ChessRules $rules,
        private readonly ComputerPlayers $computer,
        private readonly RandomSource $random,
        private readonly GameViews $views,
        private readonly GameEndListener $ended,
        private readonly ResultArchive $archive,
        private readonly Throttle $throttle,
    ) {
        $this->pgn = new PgnWriter();
    }

    /**
     * @param array<mixed>|null $timeControl
     *
     * @return array<string, mixed>
     */
    public function create(string $mode, ?string $level, ?array $timeControl, ?string $color, ?string $variant = null): array
    {
        $actor = $this->access->member();
        $gameMode = GameMode::tryFrom($mode) ?? throw new ValidationException('Mode de partie inconnu.');
        $aiLevel = $gameMode === GameMode::Computer
            ? AiLevel::tryFrom($level ?? '') ?? throw new ValidationException('Niveau inconnu.')
            : null;
        // En ligne comme contre l'ordinateur, la couleur absente se tire au sort… sauf contre l'ordinateur, où
        // l'absence de choix garde les blancs (les clients qui ne connaissent pas ce choix).
        $creatorColor = match ($gameMode) {
            GameMode::Online => $this->creatorColor($color),
            GameMode::Computer => $color === null ? Color::White : $this->creatorColor($color),
            GameMode::Local => null,
        };
        $chess960 = match ($variant) {
            null, 'standard' => false,
            'chess960' => $gameMode !== GameMode::Local ? true : throw new ValidationException('Les échecs960 se jouent contre l’ordinateur ou en ligne.'),
            default => throw new ValidationException('Variante inconnue.'),
        };
        $tc = TimeControl::fromArray($timeControl);
        // Après les contrôles de saisie, avant la transaction : une demande invalide ne compte pas.
        [$key, $max, $message] = $gameMode === GameMode::Online
            ? ['challenge:', self::MAX_CHALLENGES, self::TOO_MANY_CHALLENGES]
            : ['game:', self::MAX_LOCAL_GAMES, self::TOO_MANY_GAMES];
        if (!$this->throttle->allow($key . $actor->id, $max, self::CREATE_WINDOW_MS, Millis::of($this->clock->now()))) {
            throw new TooManyRequestsException($message);
        }

        $game = $this->transactions->run(function () use ($actor, $gameMode, $aiLevel, $creatorColor, $tc, $chess960): Game {
            $id = $this->games->nextId();
            $now = $this->clock->now();
            // Position de départ tirée au sort parmi les 960 (518 = la position classique).
            $startFen = $chess960 ? Position::chess960(min(959, (int) floor($this->random->float() * 960)))->toFen() : null;
            $game = match ($gameMode) {
                GameMode::Local => Game::local($id, $actor->id, $tc, $now),
                GameMode::Computer => Game::againstComputer($id, $actor->id, $aiLevel ?? throw new \LogicException('Niveau absent.'), $tc, $now, $creatorColor, $startFen),
                GameMode::Online => Game::online($id, $actor->id, $creatorColor, $tc, $now, null, null, $startFen),
            };
            // Le propriétaire a les noirs : l'ordinateur ouvre la partie.
            if ($game->computerToMove()) {
                $this->computerReplies($game);
            }
            $this->games->add($game);

            return $game;
        });

        return $this->view($game, $actor);
    }

    /** @return array<string, mixed> */
    public function join(string $id): array
    {
        return $this->write($id, static function (Game $game, Member $actor, \DateTimeImmutable $now): void {
            // Une partie locale ou contre l'ordinateur commence à sa création : il n'y a pas de siège à prendre.
            if ($game->mode() !== GameMode::Online) {
                throw new ConflictException('Cette partie a déjà commencé.');
            }
            $game->join($actor->id, $now);
        });
    }

    /**
     * Propose la revanche d'une partie en ligne terminée : un défi aux couleurs inversées, à la même cadence,
     * que seul l'adversaire peut rejoindre. Une seule revanche à la fois par partie ; si l'auteur retire son
     * défi, une nouvelle peut être proposée.
     *
     * @return array<string, mixed> la partie de revanche, en attente de l'adversaire
     */
    public function rematch(string $id): array
    {
        $actor = $this->access->member();
        if (!$this->throttle->allow('challenge:' . $actor->id, self::MAX_CHALLENGES, self::CREATE_WINDOW_MS, Millis::of($this->clock->now()))) {
            throw new TooManyRequestsException(self::TOO_MANY_CHALLENGES);
        }
        $game = $this->transactions->run(function () use ($id, $actor): Game {
            $source = $this->games->getForUpdate($id);
            if ($source->mode() !== GameMode::Online || $source->status() !== GameStatus::Finished) {
                throw new ConflictException('La revanche se propose à la fin d’une partie en ligne.');
            }
            $colors = $source->colorsOf($actor->id);
            $opponentId = $colors === [Color::White] ? $source->blackId() : ($colors === [Color::Black] ? $source->whiteId() : null);
            if ($opponentId === null) {
                throw new ForbiddenException('Tu ne joues pas cette partie.');
            }
            if ($this->games->findRematch($id) !== null) {
                throw new ConflictException('Une revanche est déjà proposée.');
            }
            $game = Game::online($this->games->nextId(), $actor->id, $colors[0]->opponent(), $source->timeControl(), $this->clock->now(), $id, $opponentId, $source->startFen());
            $this->games->add($game);

            return $game;
        });

        return $this->view($game, $actor);
    }

    /**
     * Retire un défi que personne n'a rejoint : la partie et ses commentaires sont supprimés, rien n'est
     * compté dans les statistiques. Sous verrou : un adversaire qui rejoint au même instant passe avant
     * ou après, jamais les deux.
     */
    public function cancel(string $id): void
    {
        $actor = $this->access->member();
        $this->transactions->run(function () use ($id, $actor): void {
            $game = $this->visible($this->games->getForUpdate($id), $actor);
            $game->assertCancellableBy($actor->id);
            $this->games->delete($game->id());
        });
    }

    /** @return array<string, mixed> */
    public function get(string $id): array
    {
        $viewer = $this->access->viewer();

        return $this->view($this->readable($id, $viewer), $viewer);
    }

    /**
     * Relecture périodique : $known est la « version » de l'état que le navigateur affiche. Répond null si
     * la partie n'a pas changé ; une lecture légère suffit alors, la partie n'est ni rechargée ni rejouée.
     * Un drapeau tombé depuis force la lecture entière, qui enregistre la fin.
     *
     * @return array<string, mixed>|null
     */
    public function getIfChanged(string $id, string $known): ?array
    {
        $viewer = $this->access->viewer();
        $pulse = $this->games->pulse($id);
        $this->assertVisible($pulse->mode, $pulse->ownerId, $viewer);
        if ($pulse->version() === $known && !$pulse->flagFallen($this->clock->now())) {
            return null;
        }

        return $this->view($this->readable($id, $viewer), $viewer);
    }

    /** @return array<string, mixed> */
    public function move(string $id, string $uci, int $ply): array
    {
        return $this->playerWrite($id, function (Game $game, Member $actor, \DateTimeImmutable $now) use ($uci, $ply): void {
            if ($ply !== $game->plyCount()) {
                throw new ConflictException('La partie a avancé : recharge-la.');
            }
            $game->play($actor->id, $uci, $this->rules, $now);
            if ($game->computerToMove()) {
                $this->computerReplies($game);
            }
        });
    }

    /** @return array<string, mixed> */
    public function resign(string $id): array
    {
        return $this->playerWrite($id, static function (Game $game, Member $actor, \DateTimeImmutable $now): void {
            $game->resign($actor->id, $now);
        });
    }

    /** @return array<string, mixed> */
    public function offerDraw(string $id): array
    {
        return $this->playerWrite($id, static function (Game $game, Member $actor, \DateTimeImmutable $now): void {
            $game->offerDraw($actor->id, $now);
        });
    }

    /** @return array<string, mixed> */
    public function acceptDraw(string $id): array
    {
        return $this->playerWrite($id, static function (Game $game, Member $actor, \DateTimeImmutable $now): void {
            $game->acceptDraw($actor->id, $now);
        });
    }

    /** @return array<string, mixed> */
    public function undo(string $id): array
    {
        return $this->write($id, function (Game $game, Member $actor, \DateTimeImmutable $now): void {
            $game->undo($actor->id, $this->rules, $now);
        });
    }

    /** Partie d'un appariement de tournoi ; appelée par le lien tournoi-parties, sans contrôle d'accès. */
    public function createForPairing(string $whiteId, string $blackId, ?TimeControl $tc): string
    {
        return $this->transactions->run(function () use ($whiteId, $blackId, $tc): string {
            $game = Game::forTournament($this->games->nextId(), $whiteId, $blackId, $tc, $this->clock->now());
            $this->games->add($game);

            return $game->id();
        });
    }

    /** Partie telle que stockée, sans contrôle d'accès ; pour le lien jeu-joueurs (classement Elo). */
    public function snapshot(string $id): GameSnapshot
    {
        return $this->games->get($id)->snapshot();
    }

    /** @return list<array<string, mixed>> */
    public function adminList(): array
    {
        $this->access->admin();

        return $this->views->summaries($this->games->all(self::ADMIN_LIST_LIMIT));
    }

    /** @return array<string, mixed> */
    public function adminClose(string $id, ?string $result): array
    {
        $admin = $this->access->admin();
        $parsed = $result === null ? Result::Draw : (Result::tryFrom($result) ?? throw new ValidationException('Résultat inconnu.'));
        $game = $this->transactions->run(function () use ($id, $admin, $parsed): Game {
            $game = $this->games->getForUpdate($id);
            $game->closeByAdmin($parsed, $this->clock->now());
            $this->games->save($game);
            $this->ended->gameFinished($game->id(), $parsed);
            $this->journal->record($admin->id, JournalLine::of('Clôture administrative de la partie {0}', $game->id()));

            return $game;
        });

        return $this->view($game, $admin);
    }

    public function adminDelete(string $id): void
    {
        $admin = $this->access->admin();
        $this->transactions->run(function () use ($id, $admin): void {
            $game = $this->games->getForUpdate($id);
            $this->games->delete($game->id());
            $this->journal->record($admin->id, JournalLine::of('Suppression de la partie {0}', $game->id()));
        });
    }

    /**
     * Supprime les parties terminées ; renvoie leur nombre. Le résultat de chaque partie en ligne est
     * d'abord archivé : la purge ne change pas les statistiques des joueurs.
     */
    public function purgeFinished(): int
    {
        $admin = $this->access->admin();

        return $this->transactions->run(function () use ($admin): int {
            $finished = $this->games->finished();
            foreach ($finished as $game) {
                if ($game->mode === GameMode::Online && $game->whiteId !== null && $game->blackId !== null && $game->result !== null) {
                    $this->archive->keep($game->whiteId, $game->blackId, $game->result);
                }
                $this->games->delete($game->id);
            }
            $this->journal->record($admin->id, JournalLine::of('Purge de {0} partie(s) terminée(s)', \count($finished)));

            return \count($finished);
        });
    }

    /** @return list<array<string, mixed>> */
    public function lobby(): array
    {
        $since = $this->clock->now()->sub(new \DateInterval(self::LOBBY_FINISHED_WINDOW));

        return $this->views->summaries($this->games->lobby($since, self::LOBBY_LIMIT));
    }

    /** @return list<array<string, mixed>> */
    public function mine(): array
    {
        $actor = $this->access->member();

        return $this->views->summaries($this->games->unfinishedOf($actor->id, self::MINE_LIMIT));
    }

    /**
     * Parties en ligne terminées du compte connecté (tournois compris), les plus récentes d'abord,
     * par pages de HISTORY_LIMIT ; « more » dit s'il en reste après cette page.
     *
     * @return array{games: list<array<string, mixed>>, more: bool}
     */
    public function history(int $offset): array
    {
        $actor = $this->access->member();
        if ($offset < 0 || $offset > self::HISTORY_MAX_OFFSET) {
            throw new ValidationException('Page d’historique invalide.');
        }
        // Une partie de plus que la page : sa présence dit qu'il en reste, sans requête de comptage.
        $games = $this->games->finishedOf($actor->id, self::HISTORY_LIMIT + 1, $offset);

        return [
            'games' => $this->views->summaries(\array_slice($games, 0, self::HISTORY_LIMIT)),
            'more' => \count($games) > self::HISTORY_LIMIT,
        ];
    }

    /**
     * Dernières parties en ligne terminées d'un joueur, pour son profil : lecture publique, comme chacune de ces
     * parties par get() et comme son classement.
     *
     * @return list<array<string, mixed>> PLAYER_HISTORY_LIMIT au plus, les plus récentes d'abord
     *
     * @throws NotFoundException « Utilisateur introuvable. »
     */
    public function playerHistory(string $id): array
    {
        $player = $this->members->find($id) ?? throw new NotFoundException('Utilisateur introuvable.');

        return $this->views->summaries($this->games->finishedOf($player->id, self::PLAYER_HISTORY_LIMIT, 0));
    }

    /**
     * Relecture coup par coup : la position après chaque demi-coup, calculée ici pour que le navigateur
     * n'applique aucune règle. Mêmes droits de lecture que get().
     *
     * @return array{id: string, frames: list<array<string, mixed>>}
     */
    public function replay(string $id): array
    {
        return $this->views->replay($this->readable($id, $this->access->viewer()));
    }

    /** @return array{filename: string, pgn: string} */
    public function pgn(string $id): array
    {
        $game = $this->readable($id, $this->access->viewer());
        [$white, $black] = $this->views->playerNames($game);

        return [
            'filename' => 'le-cercle-' . $game->id() . '.pgn',
            'pgn' => $this->pgn->write(
                $game->mode() === GameMode::Online ? 'Partie en ligne — Le Cercle' : 'Partie locale',
                $game->createdAt()->setTimezone(new \DateTimeZone('UTC')),
                $white,
                $black,
                $game->result()->value ?? '*',
                array_map(static fn(PlayedMove $m): string => $m->san, $game->moves()),
                $game->startFen(),
            ),
        ];
    }

    /**
     * Écriture réservée aux joueurs : un étranger est refusé avant tout ; ensuite une chute du drapeau
     * l'emporte sur la demande, qui n'est alors pas appliquée.
     *
     * @param \Closure(Game, Member, \DateTimeImmutable): void $change
     *
     * @return array<string, mixed>
     */
    private function playerWrite(string $id, \Closure $change): array
    {
        return $this->write($id, static function (Game $game, Member $actor, \DateTimeImmutable $now) use ($change): void {
            if ($game->colorsOf($actor->id) === []) {
                throw new ForbiddenException('Tu ne joues pas cette partie.');
            }
            if (!$game->checkFlag($now)) {
                $change($game, $actor, $now);
            }
        });
    }

    /**
     * @param \Closure(Game, Member, \DateTimeImmutable): void $change
     *
     * @return array<string, mixed>
     */
    private function write(string $id, \Closure $change): array
    {
        $actor = $this->access->member();
        $game = $this->transactions->run(function () use ($id, $actor, $change): Game {
            $game = $this->visible($this->games->getForUpdate($id), $actor);
            $wasFinished = $game->status() === GameStatus::Finished;
            $change($game, $actor, $this->clock->now());
            $this->games->save($game);
            if (!$wasFinished) {
                $this->announceEnd($game);
            }

            return $game;
        });

        return $this->view($game, $actor);
    }

    /** Lecture sans verrou ; si le drapeau est tombé depuis, la fin est enregistrée sous verrou. */
    private function readable(string $id, ?Member $viewer): Game
    {
        $game = $this->visible($this->games->get($id), $viewer);
        if (!$game->checkFlag($this->clock->now())) {
            return $game;
        }

        return $this->transactions->run(function () use ($id): Game {
            $game = $this->games->getForUpdate($id);
            if ($game->checkFlag($this->clock->now())) {
                $this->games->save($game);
                $this->announceEnd($game);
            }

            return $game;
        });
    }

    private function announceEnd(Game $game): void
    {
        $result = $game->result();
        if ($game->status() === GameStatus::Finished && $result !== null) {
            $this->ended->gameFinished($game->id(), $result);
        }
    }

    /** Une partie locale ou contre l'ordinateur n'existe que pour son propriétaire. */
    private function visible(Game $game, ?Member $viewer): Game
    {
        $this->assertVisible($game->mode(), $game->ownerId(), $viewer);

        return $game;
    }

    private function assertVisible(GameMode $mode, string $ownerId, ?Member $viewer): void
    {
        if ($mode !== GameMode::Online && $ownerId !== $viewer?->id) {
            throw new NotFoundException('Partie introuvable.');
        }
    }

    /** Le coup de l'ordinateur est daté après son choix : son temps de réflexion est décompté de sa pendule. */
    private function computerReplies(Game $game): void
    {
        $level = $game->level() ?? throw new \LogicException("Partie {$game->id()} contre l'ordinateur sans niveau.");
        $move = $this->computer->chooserFor($level)->choose($game->position())
            ?? throw new \LogicException("Partie {$game->id()} : l'ordinateur n'a aucun coup légal.");
        $game->playComputer($move, $this->rules, $this->clock->now());
    }

    private function creatorColor(?string $color): Color
    {
        return match ($color) {
            'w' => Color::White,
            'b' => Color::Black,
            'random', null => $this->random->float() < 0.5 ? Color::White : Color::Black,
            default => throw new ValidationException('Couleur inconnue.'),
        };
    }

    /**
     * Vue construite après les écritures, à un instant relu : les temps restants ne sont pas surestimés.
     *
     * @return array<string, mixed>
     */
    private function view(Game $game, ?Member $viewer): array
    {
        $rematch = $game->mode() === GameMode::Online && $game->status() === GameStatus::Finished
            ? $this->games->findRematch($game->id())
            : null;

        return $this->views->game($game, $viewer, $this->clock->now(), $rematch);
    }
}
