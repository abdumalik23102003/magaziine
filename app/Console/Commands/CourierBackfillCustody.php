<?php

namespace App\Console\Commands;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Services\Couriers\CourierCustody;
use Illuminate\Console\Command;

/**
 * TM.2 migratsiya yo'li: eski (FAZA M dan oldingi) yopilmagan buyurtmalar uchun zimma ochadi.
 * Yopilgan (completed) buyurtmalarga tegmaydi: ularda eski collect yozuvi bor. Qayta yurgizish xavfsiz.
 */
class CourierBackfillCustody extends Command
{
    protected $signature = 'courier:backfill-custody {--dry-run : Faqat nechta buyurtma ekanini ko\'rsatadi}';

    protected $description = 'Yopilmagan buyurtmalar uchun kuryer zimmasini (custody) yozadi';

    public function handle(CourierCustody $custody): int
    {
        $count = 0;

        Order::query()
            ->whereNotNull('courier_id')
            ->where('cash_due', '>', 0)
            ->whereIn('status', array_map(fn (OrderStatus $status): string => $status->value, CourierCustody::OPEN))
            ->whereDoesntHave('courierTransactions', fn ($query) => $query->whereIn('type', ['custody', 'collect']))
            ->chunkById(200, function ($orders) use ($custody, &$count): void {
                foreach ($orders as $order) {
                    $count++;

                    if (! $this->option('dry-run')) {
                        $custody->sync($order);
                    }
                }
            });

        $this->info(($this->option('dry-run') ? 'Topildi: ' : 'Zimma yozildi: ').$count.' ta buyurtma.');

        return self::SUCCESS;
    }
}
