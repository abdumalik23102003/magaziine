<?php

namespace App\Observers;

use App\Events\Live\CourierShiftChanged;
use App\Models\Courier;
use App\Support\Live;
use Illuminate\Support\Facades\Log;
use Throwable;

/** Kuryer smenasi yoki pauzasi o'zgarganda jonli hodisa yuboradi (xato asosiy jarayonni to'xtatmaydi). */
class CourierShiftLiveObserver
{
    public function updated(Courier $courier): void
    {
        if (! Live::enabled() || ! $courier->wasChanged(['on_shift', 'on_pause'])) {
            return;
        }

        try {
            event(CourierShiftChanged::snapshot($courier));
        } catch (Throwable $e) {
            Log::warning('Live courier event skipped: '.$e::class);
        }
    }
}
