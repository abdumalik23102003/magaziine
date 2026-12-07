<?php

namespace Database\Seeders\Demo;

use App\Support\Demo\DemoGuard;
use Database\Seeders\BaseSeeder;
use Illuminate\Database\Seeder;

/** To'liq demo to'plam. Tartib muhim: katalog -> punktlar -> odamlar -> maqola -> izoh -> buyurtma. */
class DemoSeeder extends Seeder
{
    public function run(): void
    {
        DemoGuard::assertAllowed();

        $seed = (int) config('demo.seed');

        foreach ([
            BaseSeeder::class,
            DemoCatalogSeeder::class,
            DemoApartmentSeeder::class,
            DemoPeopleSeeder::class,
            DemoPostSeeder::class,
            DemoReviewSeeder::class,
            DemoOrderSeeder::class,
        ] as $i => $seeder) {
            // Har seeder o'z seed'idan boshlaydi: Faker kabi boshqa tasodifiy manbalar natijani surib yubormaydi.
            mt_srand($seed + $i);
            $this->call($seeder);
        }
    }
}
