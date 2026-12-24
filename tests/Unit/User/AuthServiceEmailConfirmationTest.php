<?php

declare(strict_types=1);

namespace LeCercle\Tests\Unit\User;

use LeCercle\Shared\ConflictException;
use LeCercle\Shared\ForbiddenException;
use LeCercle\Shared\TooManyRequestsException;
use LeCercle\Shared\ValidationException;
use LeCercle\Tests\Support\PlainPasswordHasher;
use LeCercle\User\AuthService;
use PHPUnit\Framework\Attributes\DataProvider;

/** Confirmation de l'adresse e-mail : envoi à l'inscription, lien à usage unique, renvoi limité. */
final class AuthServiceEmailConfirmationTest extends AuthServiceTestCase
{
    /** @return array<string, mixed> */
    private function register(string $pseudo = 'alice', string $email = 'alice@x.fr'): array
    {
        return $this->auth->register($pseudo, $email, 'secret1');
    }

    public function testRegisterSendsAConfirmationLinkAndLeavesTheAddressPending(): void
    {
        $user = $this->register();

        self::assertTrue($user['emailPending']);
        self::assertCount(1, $this->mailer->sent);
        self::assertSame('alice@x.fr', $this->mailer->sent[0]['to']);
        self::assertSame('alice', $this->mailer->sent[0]['pseudo']);
        self::assertMatchesRegularExpression('/\A[0-9a-f]{48}\z/', $this->mailer->lastToken());
    }

    public function testTheMailFollowsTheLanguageOfThePageThatAsksForIt(): void
    {
        $this->auth->register('alice', 'alice@x.fr', 'secret1', '', 'en');
        $this->auth->resendConfirmation('fr');

        self::assertSame(['en', 'fr'], array_column($this->mailer->sent, 'lang'));
    }

    public function testRegisterSucceedsEvenWhenTheMailCannotBeSent(): void
    {
        $this->mailer->deliver = false;

        $user = $this->register();

        self::assertSame('alice', $user['pseudo']);
        self::assertTrue($user['emailPending']);
        self::assertSame($user['id'], $this->session->id());
    }

    public function testAPendingAccountCanLogIn(): void
    {
        $this->register();
        $this->auth->logout();

        $user = $this->auth->login('alice', 'secret1');

        self::assertTrue($user['emailPending']);
        self::assertSame($user['id'], $this->session->id());
    }

    public function testTheLinkConfirmsTheAddressWithoutASession(): void
    {
        $id = $this->register()['id'];
        $this->auth->logout();

        self::assertSame(['confirmed' => true], $this->auth->confirmEmail($this->mailer->lastToken()));

        $user = $this->users->find($id);
        self::assertNotNull($user);
        self::assertFalse($user->needsEmailConfirmation());
        self::assertEquals($this->clock->now(), $user->emailConfirmedAt);
        self::assertNull($this->session->id(), 'le lien ne connecte personne');
        self::assertFalse($this->auth->login('alice', 'secret1')['emailPending']);
    }

    public function testALinkWorksOnlyOnce(): void
    {
        $this->register();
        $token = $this->mailer->lastToken();
        $this->auth->confirmEmail($token);

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage(AuthService::INVALID_CONFIRMATION);
        $this->auth->confirmEmail($token);
    }

    public function testAnExpiredLinkIsRefusedAndTheAddressStaysPending(): void
    {
        $id = $this->register()['id'];
        $token = $this->mailer->lastToken();
        $this->clock->advanceMs(2 * 86_400_000 + 1000);

        try {
            $this->auth->confirmEmail($token);
            self::fail('Un lien échu ne doit pas confirmer.');
        } catch (ValidationException $e) {
            self::assertSame(AuthService::INVALID_CONFIRMATION, $e->getMessage());
        }
        self::assertTrue($this->users->find($id)?->needsEmailConfirmation());
    }

    /** @return iterable<string, array{string}> */
    public static function badTokens(): iterable
    {
        yield 'vide' => [''];
        yield 'trop court' => ['abc123'];
        yield 'pas hexadécimal' => [str_repeat('z', 48)];
        yield 'inconnu mais bien formé' => [str_repeat('0', 48)];
        yield 'injection' => ["' OR '1'='1"];
    }

    #[DataProvider('badTokens')]
    public function testAnUnknownOrMalformedTokenIsRefused(string $token): void
    {
        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage(AuthService::INVALID_CONFIRMATION);
        $this->auth->confirmEmail($token);
    }

    public function testResendIssuesANewLinkAndTheOldOneStopsWorking(): void
    {
        $this->register();
        $first = $this->mailer->lastToken();

        self::assertSame(['sent' => true], $this->auth->resendConfirmation());

        self::assertCount(2, $this->mailer->sent);
        self::assertNotSame($first, $this->mailer->lastToken());
        $this->expectException(ValidationException::class);
        $this->auth->confirmEmail($first);
    }

    public function testResendReportsAMailThatCouldNotBeSent(): void
    {
        $this->register();
        $this->mailer->deliver = false;

        self::assertSame(['sent' => false], $this->auth->resendConfirmation());
    }

    public function testResendIsLimitedPerAccountAndPerHour(): void
    {
        $this->register();
        for ($i = 0; $i < AuthService::MAX_CONFIRMATION_MAILS; ++$i) {
            $this->auth->resendConfirmation();
        }

        $this->expectException(TooManyRequestsException::class);
        $this->expectExceptionMessage(AuthService::TOO_MANY_CONFIRMATIONS);
        $this->auth->resendConfirmation();
    }

    public function testResendOfAConfirmedAddressIsAConflict(): void
    {
        $this->register();
        $this->auth->confirmEmail($this->mailer->lastToken());

        $this->expectException(ConflictException::class);
        $this->expectExceptionMessage(AuthService::ALREADY_CONFIRMED);
        $this->auth->resendConfirmation();
    }

    public function testResendRequiresALogin(): void
    {
        $this->expectException(ForbiddenException::class);
        $this->auth->resendConfirmation();
    }

    public function testAGuestHasNoAddressToConfirm(): void
    {
        $guest = $this->auth->guest(null);

        self::assertFalse($guest['emailPending']);
        $this->expectException(ConflictException::class);
        $this->auth->resendConfirmation();
    }

    public function testWithConfirmationDisabledTheAccountIsConfirmedAtOnceAndNothingIsSent(): void
    {
        $auth = $this->service(new PlainPasswordHasher(), false);

        $user = $auth->register('alice', 'alice@x.fr', 'secret1');

        self::assertFalse($user['emailPending']);
        self::assertSame([], $this->mailer->sent);
        $this->expectException(ConflictException::class);
        $auth->resendConfirmation();
    }
}
