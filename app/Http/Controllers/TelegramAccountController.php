<?php

namespace App\Http\Controllers;

use App\Enums\UserRole;
use App\Services\Accounts\TelegramAuthService;
use App\Services\Accounts\TelegramLinkService;
use App\Services\Telegram\BotApi;
use App\Services\Telegram\TelegramUrls;
use App\Support\PasswordlessGuard;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class TelegramAccountController extends Controller
{
    /** Sozlamalar: botga ulanish havolasini beradi. */
    public function connect(Request $request, TelegramLinkService $links, TelegramUrls $urls, BotApi $api): RedirectResponse
    {
        if (! $request->user()->hasRole(UserRole::Customer)) {
            return back()->withErrors(['telegram' => __('flash.telegram.staff')]);
        }

        $username = $api->configured() ? $urls->botUsername() : null;

        if ($username === null) {
            return back()->withErrors(['telegram' => __('flash.telegram.not_configured')]);
        }

        $token = $links->issue($request->user(), TelegramLinkService::LINK);

        return redirect()->to(route('settings').'#telegram')
            ->with('telegram_link', "https://t.me/{$username}?start=link_{$token}")
            ->with('telegram_command', "/start link_{$token}");
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'telegram_notifications' => ['nullable', 'boolean'],
            'locale' => ['required', Rule::in((array) config('telegram.locales'))],
        ]);

        $request->user()->forceFill([
            'telegram_notifications' => $request->boolean('telegram_notifications'),
            'locale' => $data['locale'],
        ])->save();

        return redirect()->to(route('settings').'#telegram')->with('status', __('flash.telegram.saved'));
    }

    public function disconnect(Request $request, TelegramLinkService $links): RedirectResponse
    {
        $links->disconnect($request->user());

        return redirect()->to(route('settings').'#telegram')->with('status', __('flash.telegram.disconnected'));
    }

    /** GET tokenni ishlatmaydi: Telegram havolani oldindan ochib ko'rishi mumkin. */
    public function showLogin(string $token, TelegramLinkService $links): View
    {
        return view('telegram.login', [
            'token' => $token,
            'account' => $links->peek($token, TelegramLinkService::LOGIN),
        ]);
    }

    public function login(Request $request, string $token, TelegramLinkService $links, TelegramAuthService $telegram): RedirectResponse
    {
        $user = $links->consume($token, TelegramLinkService::LOGIN);

        if (! $user) {
            return redirect()->route('telegram.login', $token);
        }

        PasswordlessGuard::ensureAllowed($user);
        $telegram->login($request, $user);

        return redirect()->route('profile')->with('status', __('flash.telegram.signed_in'));
    }
}
