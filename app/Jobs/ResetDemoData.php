<?php

namespace App\Jobs;

use App\Support\Demo\DemoReset;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** QA markazidagi tugma uchun: demo ma'lumotni noldan qayta yaratadi (DemoGuard ichida tekshiriladi). */
class ResetDemoData implements ShouldQueue
{
    use Queueable;

    public int $timeout = 300;

    public int $tries = 1;

    public function handle(DemoReset $reset): void
    {
        $reset->run();
    }
}
