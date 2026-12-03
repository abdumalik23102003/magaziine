<?php

namespace App\Http\Controllers\Courier;

use App\Http\Controllers\Controller;
use App\Services\Telegram\BotChatSync;
use App\Support\BotMode;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Kuryer ilovasidan mijoz rejimiga o'tish (bot menyusi va menyu tugmasi ham mos o'zgaradi). */
class ModeController extends Controller
{
    public function update(Request $request, BotChatSync $sync): RedirectResponse
    {
        $user = $request->user();

        BotMode::set($user, BotMode::CUSTOMER);
        $sync->apply($user->refresh());

        return redirect()->route('tma.home')->with('status', __('bot.courier.mode_customer'));
    }
}
