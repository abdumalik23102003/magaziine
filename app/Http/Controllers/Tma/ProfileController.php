<?php

namespace App\Http\Controllers\Tma;

use App\Http\Controllers\Controller;
use App\Services\Accounts\AvatarService;
use App\Services\Accounts\TelegramAuthService;
use App\Services\Accounts\TelegramLinkService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

/**
 * Mini App profili va sozlamalari. Ism, telefon va manzil saytdagi profile.update orqali saqlanadi
 * (bitta qoida), mavzu va shrift esa brauzerda (public/js/prefs.js).
 */
class ProfileController extends Controller
{
    public function show(Request $request): View
    {
        return view('tma.profile', ['user' => $request->user()]);
    }

    public function updateAvatar(Request $request, AvatarService $avatars): RedirectResponse
    {
        $request->validate(['avatar' => AvatarService::uploadRules()]);

        $avatars->store($request->user(), $request->file('avatar'));

        return redirect()->route('tma.profile')->with('status', __('Profile photo updated.'));
    }

    public function destroyAvatar(Request $request, AvatarService $avatars): RedirectResponse
    {
        $avatars->remove($request->user());

        return redirect()->route('tma.profile')->with('status', __('Profile photo removed.'));
    }

    public function updateTelegram(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'telegram_notifications' => ['nullable', 'boolean'],
            'locale' => ['required', Rule::in((array) config('telegram.locales'))],
        ]);

        $request->user()->forceFill([
            'telegram_notifications' => $request->boolean('telegram_notifications'),
            'locale' => $data['locale'],
        ])->save();

        return redirect()->route('tma.profile')->with('status', __('Telegram settings saved.'));
    }

    /** Telegramda ochilgan vaqtinchalik hisobni mavjud sayt hisobiga qo'shadi (email va parol bilan). */
    public function link(Request $request, TelegramLinkService $links, TelegramAuthService $telegram): RedirectResponse
    {
        $current = $request->user();

        abort_unless($current->isTelegramPlaceholder(), 403);

        $credentials = $request->validate([
            'email' => ['required', 'email', 'max:255'],
            'password' => ['required', 'string', 'max:255'],
        ]);

        $guard = Auth::guard('web');

        if (! $guard->validate($credentials)) {
            return redirect()->route('tma.profile')
                ->withInput($request->only('email'))
                ->withErrors(['link' => __('These details do not match an account.')]);
        }

        $account = $guard->getLastAttempted();

        // Boshqa Telegramga ulangan hisob jimgina o'tkazib yuborilmaydi.
        if ($account->telegram_id !== null) {
            return redirect()->route('tma.profile')
                ->withErrors(['link' => __('This account is connected to another Telegram. Disconnect it there first.')]);
        }

        $account = $links->link($account, (int) $current->telegram_id, $current->telegram_username);
        $telegram->login($request, $account);

        return redirect()->route('tma.profile')->with('status', __('Accounts connected. Your cart, favorites and orders are now together.'));
    }

    public function disconnect(Request $request, TelegramLinkService $links): RedirectResponse
    {
        $links->disconnect($request->user());

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('tma.disconnected');
    }
}
