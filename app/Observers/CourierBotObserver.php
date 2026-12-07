<?php

namespace App\Observers;

use App\Models\Courier;
use App\Models\User;
use App\Services\Telegram\BotChatSync;
use App\Support\AfterResponse;
use App\Support\BotMode;
use Illuminate\Contracts\Events\ShouldHandleEventsAfterCommit;
use Illuminate\Support\Facades\Log;
use Throwable;

/** Kuryer qayerdan qo'shilsa, bloklansa yoki olib tashlansa ham (panel, QA, taklif, bot) botdagi menyu mos o'zgaradi. */
class CourierBotObserver implements ShouldHandleEventsAfterCommit
{
    public function __construct(private BotChatSync $sync) {}

    public function created(Courier $courier): void
    {
        $this->refresh($courier, BotMode::COURIER);
    }

    public function restored(Courier $courier): void
    {
        $this->refresh($courier, BotMode::COURIER);
    }

    public function updated(Courier $courier): void
    {
        if ($courier->wasChanged('status')) {
            $this->refresh($courier, $courier->isActive() ? BotMode::COURIER : null);
        }
    }

    public function deleted(Courier $courier): void
    {
        $this->refresh($courier, null);
    }

    private function refresh(Courier $courier, ?string $mode): void
    {
        try {
            // Observer va audit ishga tushmasligi uchun to'g'ridan-to'g'ri so'rov.
            User::query()->whereKey($courier->user_id)->update(['bot_mode' => $mode]);

            $user = User::query()->find($courier->user_id);

            if ($user !== null) {
                AfterResponse::run(fn () => $this->sync->apply($user), 'Courier bot sync');
            }
        } catch (Throwable $e) {
            Log::warning('Courier bot sync failed: '.$e::class);
        }
    }
}
