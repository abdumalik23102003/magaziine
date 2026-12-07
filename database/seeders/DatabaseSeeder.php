<?php

namespace Database\Seeders;

use App\Support\Demo\DemoGuard;
use Illuminate\Database\Seeder;

/** `db:seed`: productionda faqat BaseSeeder. Demo to'plam faqat ruxsat etilgan muhitda va DEMO_ON_DB_SEED=true bo'lsa (yoki `php artisan demo:fresh`). */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(BaseSeeder::class);

        if (config('demo.on_db_seed') && DemoGuard::isAllowed()) {
            $this->call(Demo\DemoSeeder::class);
        }
    }
}
