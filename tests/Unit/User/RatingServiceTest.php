<?php

declare(strict_types=1);

namespace LeCercle\Tests\Unit\User;

use LeCercle\Chess\Result;
use LeCercle\Shared\Role;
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
        $this->ratings = new RatingService($this->users, new ImmediateTransactionRunner());
    }

    public function testAdjustsBothRatingsAfterAnOnlineGame(): void
    {
        $this->ratings->applyGameResult(self::ALICE, self::BOB, Result::WhiteWins);

        [$white, $black] = Elo::update(Elo::DEFAULT_RATING, Elo::DEFAULT_RATING, Result::WhiteWins);
        self::assertSame($white, $this->users->find(self::ALICE)?->rating);
        self::assertSame($black, $this->users->find(self::BOB)?->rating);
    }

    public function testDoesNothingWithoutBothPlayers(): void
    {
        $this->ratings->applyGameResult(null, self::BOB, Result::Draw);
        $this->ratings->applyGameResult(self::ALICE, null, Result::Draw);

        self::assertSame(Elo::DEFAULT_RATING, $this->users->find(self::ALICE)?->rating);
        self::assertSame(Elo::DEFAULT_RATING, $this->users->find(self::BOB)?->rating);
    }

    public function testDoesNothingForAGameAgainstOneself(): void
    {
        $this->ratings->applyGameResult(self::ALICE, self::ALICE, Result::Draw);

        self::assertSame(Elo::DEFAULT_RATING, $this->users->find(self::ALICE)?->rating);
    }

    public function testDoesNothingWhenAPlayerIsAGuest(): void
    {
        $now = new \DateTimeImmutable('2026-05-06', new \DateTimeZone('UTC'));
        $this->users->add(User::guest('u000000000003', 'Invite_abcdef12', $now));

        $this->ratings->applyGameResult(self::ALICE, 'u000000000003', Result::WhiteWins);

        self::assertSame(Elo::DEFAULT_RATING, $this->users->find(self::ALICE)?->rating);
    }

    public function testDoesNothingWhenAPlayerNoLongerExists(): void
    {
        $this->ratings->applyGameResult(self::ALICE, 'u0000000000ff', Result::WhiteWins);

        self::assertSame(Elo::DEFAULT_RATING, $this->users->find(self::ALICE)?->rating);
    }
}
