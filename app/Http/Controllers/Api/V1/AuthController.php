<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Resources\Api\UserResource;
use App\Models\User;
use App\Services\Accounts\EmailSignInService;
use App\Services\Accounts\LoginCodeService;
use App\Services\Accounts\TelegramAuthService;
use App\Services\Api\ApiTokenService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/** Token olish: Telegram initData, email kodi yoki parol (xodim). Hammasi { token, user } qaytaradi. */
class AuthController extends ApiController
{
    public function __construct(private ApiTokenService $tokens) {}

    public function telegram(Request $request, TelegramAuthService $telegram): JsonResponse
    {
        $data = $request->validate(['init_data' => ['required', 'string', 'max:4096']]);

        $user = $telegram->userFor($telegram->verify($data['init_data']));

        return $this->issued($user, $request);
    }

    public function requestCode(Request $request, LoginCodeService $codes): JsonResponse
    {
        $data = $request->validate(['email' => ['required', 'email:rfc', 'max:255']]);

        $codes->issue($data['email'], $request->ip());

        return $this->respond(['sent' => true], 202);
    }

    public function verifyCode(Request $request, LoginCodeService $codes, EmailSignInService $emails): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email:rfc', 'max:255'],
            'code' => ['required', 'string', 'max:12'],
        ]);

        if (! $codes->verify($data['email'], $data['code'])) {
            throw ValidationException::withMessages(['code' => __('The code is wrong or has expired.')]);
        }

        return $this->issued($emails->userFor($data['email']), $request);
    }

    public function login(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email:rfc', 'max:255'],
            'password' => ['required', 'string', 'max:255'],
        ]);

        $user = User::query()->where('email', LoginCodeService::normalize($data['email']))->first();

        // Hisob topilmasa ham parol tekshiruvi o'tkaziladi (vaqt bo'yicha farqlanmasin).
        $valid = Hash::check($data['password'], $user?->password ?? Hash::make('x'));

        if ($user === null || ! $valid || ! $user->has_password || ! $user->is_active) {
            throw ValidationException::withMessages(['email' => __('These credentials do not match our records.')]);
        }

        return $this->issued($user, $request);
    }

    public function logout(Request $request): JsonResponse
    {
        $this->tokens->revoke($request->attributes->get('api_token'));

        return $this->respond(['revoked' => true]);
    }

    private function issued(User $user, Request $request): JsonResponse
    {
        $issued = $this->tokens->issue($user, (string) $request->input('device', 'api'));
        $request->attributes->set('api_token', $issued['model']);

        return $this->respond([
            'token' => $issued['token'],
            'token_type' => 'Bearer',
            'expires_at' => $issued['model']->expires_at?->toIso8601String(),
            'user' => (new UserResource($user))->resolve($request),
        ], 201);
    }
}
