<?php

declare(strict_types=1);

namespace LeCercle\Tests\Integration\Infra\Link;

use LeCercle\Chess\Result;
use LeCercle\Infra\Infrastructure;
use LeCercle\Infra\Link\GameTournamentServices;
use LeCercle\Infra\User\PdoUserRepository;
use LeCercle\Shared\Role;
use LeCercle\Tests\Integration\DatabaseTestCase;
use LeCercle\Tests\Integration\TestDatabase;
use LeCercle\User\Elo;
use LeCercle\User\User;

/**
 * Bout en bout : une partie en ligne créée pour un appariement (sans contrôle d'accès, comme un tournoi le
 * ferait) met à jour le classement Elo des deux comptes une fois terminée — sans passer par une session HTTP,
 * que GameTournamentServices::gameFinished() n'exige pas.
 */
final class GameTournamentServicesRatingTest extends DatabaseTestCase
{
    public function testOnlineGameEndUpdatesBothRatings(): void
    {
        $users = new PdoUserRepository(self::pdo());
        $now = new \DateTimeImmutable('2026-06-01 12:00:00', new \DateTimeZone('UTC'));
        $alice = User::registered('u000000000001', 'alice', 'alice@x.fr', 'h', Role::User, $now);
        $bob = User::registered('u000000000002', 'bob', 'bob@x.fr', 'h', Role::User, $now);
        $users->add($alice);
        $users->add($bob);

        $services = new GameTournamentServices(new Infrastructure(static fn() => TestDatabase::config()));
        $gameId = $services->create($alice->id, $bob->id, null);

        $services->gameFinished($gameId, Result::WhiteWins);

        [$expectedWhite, $expectedBlack] = Elo::update(Elo::DEFAULT_RATING, Elo::DEFAULT_RATING, Result::WhiteWins);
        self::assertSame($expectedWhite, $users->find($alice->id)?->rating);
        self::assertSame($expectedBlack, $users->find($bob->id)?->rating);
    }

    public function testAGameAgainstAGuestDoesNotChangeTheRegisteredPlayersRating(): void
    {
        $users = new PdoUserRepository(self::pdo());
        $now = new \DateTimeImmutable('2026-06-01 12:00:00', new \DateTimeZone('UTC'));
        $alice = User::registered('u000000000001', 'alice', 'alice@x.fr', 'h', Role::User, $now);
        $users->add($alice);
        $users->add(User::guest('u000000000002', 'Invite_abcdef12', $now));

        $services = new GameTournamentServices(new Infrastructure(static fn() => TestDatabase::config()));
        $gameId = $services->create($alice->id, 'u000000000002', null);

        $services->gameFinished($gameId, Result::WhiteWins);

        self::assertSame(Elo::DEFAULT_RATING, $users->find($alice->id)?->rating);
    }
}
