<?php

namespace App\Console\Commands;

use App\Services\Couriers\CourierLocationService;
use Illuminate\Console\Command;

class PurgeCourierLocations extends Command
{
    protected $signature = 'courier:purge-locations';

    protected $description = "Smenadan tashqaridagi va eskirgan kuryer joylarini o'chiradi (maxfiylik)";

    public function handle(CourierLocationService $locations): int
    {
        $this->info('Tozalandi: '.$locations->purgeStale());

        return self::SUCCESS;
    }
}
