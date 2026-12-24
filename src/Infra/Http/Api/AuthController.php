<?php

declare(strict_types=1);

namespace LeCercle\Infra\Http\Api;

use LeCercle\Infra\Http\ActionRouter;
use LeCercle\Infra\Http\JsonRequest;
use LeCercle\Infra\Http\JsonResponse;
use LeCercle\User\AuthService;
use LeCercle\User\GoogleLogin;
use LeCercle\User\PasswordResetService;
use LeCercle\User\PresenceService;
use LeCercle\User\UserAdminService;

/** Actions de api/auth.php ; ssoLogin et recordResult n'existent plus (« Action inconnue. »). */
final class AuthController
{
    public function __construct(
        private readonly AuthService $auth,
        private readonly UserAdminService $admin,
        private readonly PresenceService $presence,
        private readonly PasswordResetService $passwords,
        private readonly GoogleLogin $google,
        /** Faux sans identifiants Google : la page ne propose pas le bouton. */
        private readonly bool $googleEnabled,
        private readonly string $clientAddress,
    ) {}

    public function routes(): ActionRouter
    {
        return new ActionRouter([
            'register' => fn(JsonRequest $r): JsonResponse => JsonResponse::ok([
                'user' => $this->auth->register($r->string('pseudo'), $r->string('email'), $r->string('password'), $this->clientAddress, self::lang($r)),
            ]),
            'login' => fn(JsonRequest $r): JsonResponse => JsonResponse::ok([
                'user' => $this->auth->login($r->string('identifiant'), $r->string('password'), $this->clientAddress),
            ]),
            'confirmEmail' => fn(JsonRequest $r): JsonResponse => JsonResponse::ok($this->auth->confirmEmail($r->string('token'))),
            'resendConfirmation' => fn(JsonRequest $r): JsonResponse => JsonResponse::ok($this->auth->resendConfirmation(self::lang($r))),
            'requestPasswordReset' => function (JsonRequest $r): JsonResponse {
                $this->passwords->request($r->string('identifiant'), $this->clientAddress, self::lang($r));

                return JsonResponse::ok();
            },
            'resetPassword' => fn(JsonRequest $r): JsonResponse => JsonResponse::ok([
                'user' => $this->passwords->reset($r->string('token'), $r->string('password')),
            ]),
            'logout' => function (): JsonResponse {
                $this->auth->logout();

                return JsonResponse::ok();
            },
            'me' => fn(): JsonResponse => JsonResponse::ok(['user' => $this->auth->me(), 'google' => $this->googleEnabled]),
            'googlePending' => fn(JsonRequest $r): JsonResponse => JsonResponse::ok(['pending' => $this->google->pending($r->string('token'))]),
            'googleSignUp' => fn(JsonRequest $r): JsonResponse => JsonResponse::ok([
                'user' => $this->google->signUp($r->string('token'), $r->string('pseudo'), $this->clientAddress),
            ]),
            'googleLink' => fn(JsonRequest $r): JsonResponse => JsonResponse::ok([
                'user' => $this->google->linkWithPassword($r->string('token'), $r->string('password'), $this->clientAddress),
            ]),
            'guest' => fn(JsonRequest $r): JsonResponse => JsonResponse::ok([
                'user' => $this->auth->guest($r->optionalString('pseudo'), $this->clientAddress),
            ]),
            'claimAdmin' => fn(): JsonResponse => JsonResponse::ok(['user' => $this->auth->claimAdmin()]),
            'list' => fn(): JsonResponse => JsonResponse::ok(['users' => $this->admin->list()]),
            'adminUpdate' => function (JsonRequest $r): JsonResponse {
                $this->admin->update($r->string('targetId'), $r->string('op'), $r->optionalString('role'));

                return JsonResponse::ok();
            },
            'adminEditProfile' => function (JsonRequest $r): JsonResponse {
                $this->admin->editProfile(
                    $r->string('targetId'),
                    $r->optionalString('pseudo'),
                    $r->optionalString('email'),
                    $r->optionalString('bio'),
                    $r->optionalString('avatarUrl'),
                );

                return JsonResponse::ok();
            },
            'purgeGuests' => fn(): JsonResponse => JsonResponse::ok(['deleted' => $this->admin->purgeGuests()]),
            'profile' => fn(JsonRequest $r): JsonResponse => JsonResponse::ok(['user' => $this->auth->profile($r->string('id'))]),
            'updateProfile' => fn(JsonRequest $r): JsonResponse => JsonResponse::ok([
                'user' => $this->auth->updateProfile($r->optionalString('bio'), $r->optionalString('avatarUrl')),
            ]),
            'ratingHistory' => fn(JsonRequest $r): JsonResponse => JsonResponse::ok(['history' => $this->auth->ratingHistory($r->string('id'))]),
            'leaderboard' => fn(): JsonResponse => JsonResponse::ok(['users' => $this->auth->leaderboard()]),
            'heartbeat' => function (): JsonResponse {
                $this->presence->heartbeat();

                return JsonResponse::ok();
            },
            'online' => fn(): JsonResponse => JsonResponse::ok(['players' => $this->presence->online()]),
        ]);
    }

    /** Langue de la page, pour les actions qui envoient un e-mail. */
    private static function lang(JsonRequest $r): string
    {
        return $r->optionalString('lang') ?? '';
    }
}
