<?php

declare(strict_types=1);

namespace LeCercle\Tests\Unit\User;

use LeCercle\Shared\Access;
use LeCercle\Shared\ForbiddenException;
use LeCercle\Shared\Millis;
use LeCercle\Shared\NotFoundException;
use LeCercle\Shared\Role;
use LeCercle\Shared\ValidationException;
use LeCercle\User\Elo;
use LeCercle\User\User;

/** Profil public, édition de son propre profil et classement Elo. */
final class AuthServiceProfileTest extends AuthServiceTestCase
{
    private const ALICE = 'u000000000001';
    private const BOB = 'u000000000002';

    protected function setUp(): void
    {
        parent::setUp();
        $this->users->add(User::registered(self::ALICE, 'alice', 'alice@x.fr', 'h', Role::User, $this->clock->now()));
        $this->users->add(User::registered(self::BOB, 'bob', 'bob@x.fr', 'h', Role::User, $this->clock->now()));
    }

    public function testProfileIsPublicButHidesTheEmailFromOthers(): void
    {
        $view = $this->auth->profile(self::ALICE);

        self::assertSame('alice', $view['pseudo']);
        self::assertNull($view['email']);
        self::assertSame(Elo::DEFAULT_RATING, $view['rating']);
    }

    public function testProfileOfAnUnknownAccount(): void
    {
        $this->expectException(NotFoundException::class);
        $this->expectExceptionMessage('Utilisateur introuvable.');
        $this->auth->profile('u0000000000ff');
    }

    public function testUpdateProfileRequiresASession(): void
    {
        $this->expectException(ForbiddenException::class);
        $this->expectExceptionMessage(Access::LOGIN_REQUIRED);
        $this->auth->updateProfile('bio', null);
    }

    public function testUpdateProfileSetsBioAndAvatar(): void
    {
        $this->session->logIn(self::ALICE);

        $view = $this->auth->updateProfile(' Joueuse du dimanche ', 'https://example.com/a.png');

        self::assertSame('Joueuse du dimanche', $view['bio']);
        self::assertSame('https://example.com/a.png', $view['avatarUrl']);
        self::assertSame('Joueuse du dimanche', $this->users->find(self::ALICE)?->bio);
    }

    public function testUpdateProfileEmptyStringClears(): void
    {
        $this->session->logIn(self::ALICE);
        $this->auth->updateProfile('bio', 'https://example.com/a.png');

        $view = $this->auth->updateProfile('', '');

        self::assertNull($view['bio']);
        self::assertNull($view['avatarUrl']);
    }

    public function testUpdateProfileRejectsAnInvalidAvatar(): void
    {
        $this->session->logIn(self::ALICE);
        $this->expectException(ValidationException::class);
        $this->auth->updateProfile(null, 'pas-une-url');
    }

    public function testLeaderboardIsSortedByRatingDescending(): void
    {
        $this->users->updateRatings(self::ALICE, 1300, self::BOB, 1100);

        $leaderboard = $this->auth->leaderboard();

        self::assertSame(['alice', 'bob'], array_column($leaderboard, 'pseudo'));
        self::assertSame([1300, 1100], array_column($leaderboard, 'rating'));
    }

    public function testLeaderboardExcludesGuests(): void
    {
        $this->users->add(User::guest('u000000000003', 'Invite_abcdef12', $this->clock->now()));

        $leaderboard = $this->auth->leaderboard();

        self::assertCount(2, $leaderboard);
        self::assertNotContains('Invite_abcdef12', array_column($leaderboard, 'pseudo'));
    }

    public function testRatingHistoryStartsFromTheRatingBeforeTheFirstPoint(): void
    {
        $this->users->updateRatings(self::ALICE, 1216, self::BOB, 1184);
        $this->users->recordRating(self::ALICE, 'g000000000001', 1216, 16, $this->clock->now());
        $this->users->recordRating(self::ALICE, 'g000000000002', 1203, -13, $this->clock->now());

        $history = $this->auth->ratingHistory(self::ALICE);

        self::assertSame(1200, $history['start']);
        self::assertSame(['g000000000001', 'g000000000002'], array_column($history['points'], 'game'));
        self::assertSame([1216, 1203], array_column($history['points'], 'rating'));
        self::assertSame([16, -13], array_column($history['points'], 'delta'));
        self::assertSame(Millis::of($this->clock->now()), $history['points'][0]['at']);
    }

    public function testRatingHistoryWithoutGameStartsFromTheCurrentRating(): void
    {
        $this->users->updateRatings(self::ALICE, 1300, self::BOB, 1100);

        self::assertSame(['start' => 1300, 'points' => []], $this->auth->ratingHistory(self::ALICE));
    }

    public function testRatingHistoryOfAnUnknownAccountIsNotFound(): void
    {
        $this->expectException(NotFoundException::class);
        $this->expectExceptionMessage('Utilisateur introuvable.');

        $this->auth->ratingHistory('u0000000000ff');
    }
}
