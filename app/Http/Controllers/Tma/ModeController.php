<?php

namespace App\Http\Controllers\Tma;

use App\Http\Controllers\Controller;
use App\Services\Telegram\BotChatSync;
use App\Support\BotMode;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Mijoz ilovasidan kuryer rejimiga qaytish (faqat faol kuryerga). */
class ModeController extends Controller
{
    public function update(Request $request, BotChatSync $sync): RedirectResponse
    {
        $user = $request->user();

        abort_unless($user->isCourier(), 403);

        BotMode::set($user, BotMode::COURIER);
        $sync->apply($user->refresh());

        return redirect()->route('courier.home')->with('status', __('bot.courier.mode_courier'));
    }
}
