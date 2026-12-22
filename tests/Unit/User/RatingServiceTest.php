<?php

declare(strict_types=1);

namespace LeCercle\Tests\Unit\User;

use LeCercle\Chess\Result;
use LeCercle\Shared\Role;
use LeCercle\Tests\Support\FixedClock;
use LeCercle\Tests\Support\ImmediateTransactionRunner;
use LeCercle\Tests\Support\InMemoryUserRepository;
use LeCercle\User\Elo;
use LeCercle\User\RatingService;
use LeCercle\User\User;
use PHPUnit\Framework\TestCase;

final class RatingServiceTest extends TestCase
{
    private const ALICE = 'u000000000001';
    private const BOB = 'u000000000002';

    private InMemoryUserRepository $users;
    private RatingService $ratings;

    protected function setUp(): void
    {
        $now = new \DateTimeImmutable('2026-05-06', new \DateTimeZone('UTC'));
        $this->users = new InMemoryUserRepository();
        $this->users->add(User::registered(self::ALICE, 'alice', 'alice@b.fr', 'h', Role::User, $now));
        $this->users->add(User::registered(self::BOB, 'bob', 'bob@b.fr', 'h', Role::User, $now));
        $this->ratings = new RatingService($this->users, new ImmediateTransactionRunner(), new FixedClock(new \DateTimeImmutable('2026-05-06 10:00:00', new \DateTimeZone('UTC'))));
    }

    public function testAdjustsBothRatingsAfterAnOnlineGame(): void
    {
        $this->ratings->applyGameResult(self::ALICE, self::BOB, Result::WhiteWins, 'g000000000001');

        [$white, $black] = Elo::update(Elo::DEFAULT_RATING, Elo::DEFAULT_RATING, Result::WhiteWins);
        self::assertSame($white, $this->users->find(self::ALICE)?->rating);
        self::assertSame($black, $this->users->find(self::BOB)?->rating);
    }

    public function testRecordsOnePointPerPlayerWithTheirNewRatingAndDelta(): void
    {
        $this->ratings->applyGameResult(self::ALICE, self::BOB, Result::WhiteWins, 'g000000000001');
        $this->ratings->applyGameResult(self::ALICE, self::BOB, Result::Draw, 'g000000000002');

        [$afterFirst] = Elo::update(Elo::DEFAULT_RATING, Elo::DEFAULT_RATING, Result::WhiteWins);
        $alice = $this->users->ratingHistory(self::ALICE, 10);
        self::assertCount(2, $alice);
        self::assertSame('g000000000001', $alice[0]->gameId);
        self::assertSame($afterFirst, $alice[0]->rating);
        self::assertSame($afterFirst - Elo::DEFAULT_RATING, $alice[0]->delta);
        self::assertSame($alice[1]->rating - $alice[0]->rating, $alice[1]->delta, 'chaque variation part du classement précédent');
        self::assertSame($this->users->find(self::ALICE)?->rating, $alice[1]->rating);
        self::assertSame(-$alice[0]->delta, $this->users->ratingHistory(self::BOB, 10)[0]->delta);
        self::assertSame('2026-05-06 10:00:00', $alice[0]->at->format('Y-m-d H:i:s'));
    }

    public function testADrawBetweenEqualRatingsIsStillRecordedWithoutVariation(): void
    {
        $this->ratings->applyGameResult(self::ALICE, self::BOB, Result::Draw, 'g000000000001');

        $points = $this->users->ratingHistory(self::ALICE, 10);
        self::assertCount(1, $points);
        self::assertSame([Elo::DEFAULT_RATING, 0], [$points[0]->rating, $points[0]->delta]);
    }

    public function testNothingIsRecordedWhenTheGameDoesNotCount(): void
    {
        $this->ratings->applyGameResult(null, self::BOB, Result::Draw, 'g000000000001');
        $this->ratings->applyGameResult(self::ALICE, self::ALICE, Result::Draw, 'g000000000002');

        self::assertSame([], $this->users->ratingHistory(self::ALICE, 10));
        self::assertSame([], $this->users->ratingHistory(self::BOB, 10));
    }

    public function testDoesNothingWithoutBothPlayers(): void
    {
        $this->ratings->applyGameResult(null, self::BOB, Result::Draw, 'g000000000001');
        $this->ratings->applyGameResult(self::ALICE, null, Result::Draw, 'g000000000001');

        self::assertSame(Elo::DEFAULT_RATING, $this->users->find(self::ALICE)?->rating);
        self::assertSame(Elo::DEFAULT_RATING, $this->users->find(self::BOB)?->rating);
    }

    public function testDoesNothingForAGameAgainstOneself(): void
    {
        $this->ratings->applyGameResult(self::ALICE, self::ALICE, Result::Draw, 'g000000000001');

        self::assertSame(Elo::DEFAULT_RATING, $this->users->find(self::ALICE)?->rating);
    }

    public function testDoesNothingWhenAPlayerIsAGuest(): void
    {
        $now = new \DateTimeImmutable('2026-05-06', new \DateTimeZone('UTC'));
        $this->users->add(User::guest('u000000000003', 'Invite_abcdef12', $now));

        $this->ratings->applyGameResult(self::ALICE, 'u000000000003', Result::WhiteWins, 'g000000000001');

        self::assertSame(Elo::DEFAULT_RATING, $this->users->find(self::ALICE)?->rating);
    }

    public function testDoesNothingWhenAPlayerNoLongerExists(): void
    {
        $this->ratings->applyGameResult(self::ALICE, 'u0000000000ff', Result::WhiteWins, 'g000000000001');

        self::assertSame(Elo::DEFAULT_RATING, $this->users->find(self::ALICE)?->rating);
    }
}
