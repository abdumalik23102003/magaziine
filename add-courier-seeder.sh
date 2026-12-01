#!/usr/bin/env bash
set -euo pipefail

[ -f artisan ] || { echo "XATO: loyiha ildizida ishga tushiring"; exit 1; }

backup="storage/app/script-backups/$(date +%Y%m%d-%H%M%S)"

for file in database/seeders/CourierSeeder.php tests/Feature/CourierSeederTest.php; do
    if [ -f "$file" ]; then
        mkdir -p "$backup/$(dirname "$file")"
        cp "$file" "$backup/$file"
        echo "zaxira: $backup/$file"
    fi
done

cat > database/seeders/CourierSeeder.php <<'EOF'
<?php

namespace Database\Seeders;

use App\Enums\CourierStatus;
use App\Enums\CourierVehicle;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\UserRole;
use App\Models\Courier;
use App\Models\Order;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Kuryer qismini qo'lda tekshirish uchun demo ma'lumot. Qayta yurgizilsa, shu ma'lumot boshlang'ich holatga qaytadi.
 * DatabaseSeeder dan chaqirilmaydi: php artisan db:seed --class=CourierSeeder
 */
class CourierSeeder extends Seeder
{
    /** Demo buyurtmalar izohdagi shu belgi bo'yicha topiladi. */
    private const NOTE = 'courier-seed:';

    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('CourierSeeder productionda ishlamaydi.');
        }

        DB::transaction(function (): void {
            $adminId = User::query()->where('role', UserRole::Admin->value)->orderBy('id')->value('id');

            // [email, ism, telefon, transport, haq, holat, smenada]
            $rows = [
                ['courier1@magaziine.test', 'Ali Kuryer', '+998900000001', CourierVehicle::Moto, '2.50', CourierStatus::Active, true],
                ['courier2@magaziine.test', 'Bekzod Kuryer', '+998900000002', CourierVehicle::Car, '3.00', CourierStatus::Active, false],
                ['courier3@magaziine.test', 'Dilshod Kuryer', '+998900000003', CourierVehicle::Bike, '1.50', CourierStatus::Active, false],
                ['courier4@magaziine.test', 'Eldor Kuryer', '+998900000004', CourierVehicle::None, '1.00', CourierStatus::Blocked, false],
            ];

            $couriers = [];

            foreach ($rows as [$email, $name, $phone, $vehicle, $rate, $status, $onShift]) {
                $user = $this->account($email, $name, $phone);
                $courier = Courier::withTrashed()->firstOrNew(['user_id' => $user->id]);

                $courier->forceFill([
                    'phone' => $phone,
                    'vehicle' => $vehicle,
                    'status' => $status,
                    'delivery_rate' => $rate,
                    'added_by' => $adminId,
                    'on_shift' => $onShift,
                    'on_pause' => false,
                    'shift_started_at' => $onShift ? now() : null,
                    'deleted_at' => null,
                ])->save();

                $courier->shifts()->whereNull('ended_at')->update(['ended_at' => now()]);

                if ($onShift) {
                    $courier->shifts()->create(['started_at' => $courier->shift_started_at]);
                }

                $couriers[$email] = $courier;
            }

            $this->account('candidate@magaziine.test', 'Nomzod Mijoz', '+998900000005');
            $client = $this->account('client@magaziine.test', 'Test Mijoz', '+998900000006');
            $busy = $couriers['courier2@magaziine.test'];

            $this->order($client, 'assigned', OrderStatus::Assigned, $busy);
            $this->order($client, 'on-the-way', OrderStatus::OnTheWay, $busy);
            $this->order($client, 'ready', OrderStatus::Ready, null);
        });

        $this->command?->info('Kuryer demo ma\'lumoti tayyor (parol: password).');
    }

    private function account(string $email, string $name, string $phone): User
    {
        $user = User::query()->firstOrNew(['email' => $email]);

        $user->forceFill([
            'name' => $name,
            'phone' => $phone,
            'password' => 'password',
            'role' => UserRole::Customer,
            'is_active' => true,
            'email_verified_at' => now(),
        ])->save();

        return $user;
    }

    /** Mahsulot varianti bog'lanmaydi: bekor qilinsa ham ombor qoldig'i o'zgarmaydi. */
    private function order(User $client, string $key, OrderStatus $status, ?Courier $courier): void
    {
        $order = Order::query()->firstOrNew(['user_id' => $client->id, 'note' => self::NOTE.$key]);

        $order->fill([
            'customer_name' => $client->name,
            'phone' => $client->phone,
            'address' => 'Amir Temur ko\'chasi 1, Toshkent',
            'status' => $status,
            'subtotal' => '10.00',
            'tax' => '0.00',
            'delivery_fee' => '1.99',
            'total_price' => '11.99',
            'delivery_method' => 'evening',
            'payment_method' => 'cod',
            'cash_due' => '11.99',
            'payment_status' => PaymentStatus::Unpaid,
            'courier_id' => $courier?->id,
            'assigned_at' => $courier ? now() : null,
        ])->save();

        if ($order->items()->doesntExist()) {
            $order->items()->create([
                'product_name' => 'Test mahsulot',
                'variant_name' => '1 dona',
                'price' => '10.00',
                'quantity' => 1,
            ]);
        }
    }
}
EOF

cat > tests/Feature/CourierSeederTest.php <<'EOF'
<?php

namespace Tests\Feature;

use App\Models\Courier;
use App\Models\CourierShift;
use App\Models\Order;
use App\Models\User;
use App\Services\CourierService;
use Database\Seeders\CourierSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class CourierSeederTest extends TestCase
{
    use RefreshDatabase;

    private function courier(string $email): Courier
    {
        return User::query()->where('email', $email)->firstOrFail()->courier;
    }

    public function test_seeding_twice_creates_no_duplicates(): void
    {
        $this->seed(CourierSeeder::class);
        $this->seed(CourierSeeder::class);

        $this->assertSame(4, Courier::query()->count());
        $this->assertSame(3, Order::query()->count());
        $this->assertSame(3, Courier::query()->active()->count());
        $this->assertSame(1, CourierShift::query()->whereNull('ended_at')->count());
        $this->assertSame(2, $this->courier('courier2@magaziine.test')->orders()->count());
    }

    public function test_reseeding_restores_a_removed_courier(): void
    {
        $this->seed(CourierSeeder::class);
        app(CourierService::class)->remove($this->courier('courier3@magaziine.test'));

        $this->seed(CourierSeeder::class);

        $this->assertNotNull($this->courier('courier3@magaziine.test'));
        $this->assertSame(4, Courier::withTrashed()->count());
    }

    public function test_busy_courier_cannot_be_removed(): void
    {
        $this->seed(CourierSeeder::class);

        $this->expectException(ValidationException::class);

        app(CourierService::class)->remove($this->courier('courier2@magaziine.test'));
    }

    public function test_candidate_can_be_found_by_phone_and_is_not_a_courier(): void
    {
        $this->seed(CourierSeeder::class);

        $user = app(CourierService::class)->findCustomerByPhone('+998900000005');

        $this->assertSame('candidate@magaziine.test', $user->email);
        $this->assertNull($user->courier);
    }
}
EOF

echo "Tayyor"
