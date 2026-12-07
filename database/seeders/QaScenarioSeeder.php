<?php

namespace Database\Seeders;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Apartment;
use App\Models\Courier;
use App\Models\Order;
use App\Models\QaMessage;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

/**
 * QA demo: CourierSeeder ustiga har holatdagi buyurtmalar va soxta telegram_id (bot xabarlari qa_outbox ga tushishi uchun).
 * Qayta yurgizilsa demo boshlang'ich holatga qaytadi. Faqat local va testing:
 *   php artisan db:seed --class=QaScenarioSeeder
 */
class QaScenarioSeeder extends Seeder
{
    /** Demo buyurtmalar izohdagi shu belgi bo'yicha topiladi. */
    private const NOTE = 'qa-seed:';

    private const FIRST_TELEGRAM_ID = 9000000001;

    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new RuntimeException('QaScenarioSeeder faqat local va testing muhitida ishlaydi.');
        }

        $this->call(CourierSeeder::class);

        DB::transaction(function (): void {
            $this->fakeTelegramIds();
            $this->orders();

            if (Schema::hasTable('qa_outbox')) {
                QaMessage::query()->delete();
            }
        });

        $this->command?->info('QA demo tayyor: har holatda buyurtma, soxta telegram_id (9000000001...). Parol: password.');
    }

    /** Hamma demo hisobga soxta telegram_id: shunda xabar yuboruvchilar ularni o'tkazib yubormaydi. */
    private function fakeTelegramIds(): void
    {
        $emails = [
            'courier1@magaziine.test', 'courier2@magaziine.test', 'courier3@magaziine.test',
            'courier4@magaziine.test', 'candidate@magaziine.test', 'client@magaziine.test',
        ];

        foreach ($emails as $index => $email) {
            $user = User::query()->where('email', $email)->first();
            if ($user === null) {
                continue;
            }

            $telegramId = self::FIRST_TELEGRAM_ID + $index;
            $taken = User::query()->where('telegram_id', $telegramId)->where('id', '!=', $user->id)->exists();
            if ($taken) {
                continue;
            }

            $user->forceFill(['telegram_id' => $telegramId, 'telegram_notifications' => true, 'locale' => 'uz'])->save();
        }
    }

    private function orders(): void
    {
        $client = User::query()->where('email', 'client@magaziine.test')->firstOrFail();
        $ali = $this->courier('courier1@magaziine.test');
        $bekzod = $this->courier('courier2@magaziine.test');

        // [kalit, holat, kuryer, to'lov holati, buyurtmachi]
        $rows = [
            ['pending', OrderStatus::Pending, null, PaymentStatus::Unpaid, $client],
            ['confirmed', OrderStatus::Confirmed, null, PaymentStatus::Unpaid, $client],
            ['preparing', OrderStatus::Preparing, null, PaymentStatus::Unpaid, $client],
            ['ready', OrderStatus::Ready, null, PaymentStatus::Unpaid, $client],
            // Faol buyurtmalar Bekzodda: Alining 3 ta limiti bo'sh qoladi (QA da "Ali olsin" sinovi uchun).
            ['assigned', OrderStatus::Assigned, $bekzod, PaymentStatus::Unpaid, $client],
            ['on-the-way', OrderStatus::OnTheWay, $bekzod, PaymentStatus::Unpaid, $client],
            ['arrived', OrderStatus::Arrived, $bekzod, PaymentStatus::Unpaid, $client],
            ['delivered', OrderStatus::Delivered, $ali, PaymentStatus::Collected, $client],
            ['completed', OrderStatus::Completed, $ali, PaymentStatus::Confirmed, $client],
            ['failed', OrderStatus::Failed, $ali, PaymentStatus::Unpaid, $client],
            ['cancelled', OrderStatus::Cancelled, null, PaymentStatus::Unpaid, $client],
            // Kuryerning o'z buyurtmasi: o'zi ola olmasligini ko'rsatish uchun (own_order qoidasi).
            ['own-ready', OrderStatus::Ready, null, PaymentStatus::Unpaid, $ali->user],
        ];

        $main = Apartment::main();

        foreach ($rows as [$key, $status, $courier, $payment, $owner]) {
            $this->order($owner, $key, $status, $courier, $payment, $main);
        }

        $this->secondApartment($client);
    }

    /** Ikkinchi punkt: kuryer, ochiq va kutilayotgan buyurtma. Punktlar aralashmasligini qo'lda sinash uchun. */
    private function secondApartment(User $client): void
    {
        $south = Apartment::query()->updateOrCreate(
            ['slug' => 'qa-janub'],
            ['name' => 'QA Janub punkti', 'address' => 'Chilonzor, Toshkent', 'lat' => 41.2750, 'lng' => 69.2040, 'radius_km' => 8, 'is_active' => true, 'timezone' => 'Asia/Tashkent'],
        );

        $courier = $this->courier('courier3@magaziine.test');
        $courier->forceFill(['apartment_id' => $south->id])->save();

        $this->order($client, 'south-ready', OrderStatus::Ready, null, PaymentStatus::Unpaid, $south);
        $this->order($client, 'south-pending', OrderStatus::Pending, null, PaymentStatus::Unpaid, $south);
    }

    private function courier(string $email): Courier
    {
        return Courier::withTrashed()
            ->whereHas('user', fn ($query) => $query->where('email', $email))
            ->with('user')
            ->firstOrFail();
    }

    /** Hodisalarsiz yoziladi (xabar va jurnal chiqmasin); mahsulot varianti bog'lanmaydi. */
    private function order(User $owner, string $key, OrderStatus $status, ?Courier $courier, PaymentStatus $payment, ?Apartment $apartment = null): void
    {
        Order::withoutEvents(function () use ($owner, $key, $status, $courier, $payment, $apartment): void {
            $order = Order::query()->firstOrNew(['user_id' => $owner->id, 'note' => self::NOTE.$key]);

            $paid = $payment !== PaymentStatus::Unpaid;

            $order->fill([
                'customer_name' => $owner->name,
                'phone' => $owner->phone,
                'address' => 'Amir Temur ko\'chasi 1, Toshkent',
                'status' => $status,
                'subtotal' => '150000',
                'tax' => '0',
                'delivery_fee' => '20000',
                'total_price' => '170000',
                'delivery_method' => 'evening',
                'payment_method' => 'cod',
                'cash_due' => '170000',
                'payment_status' => $payment,
                'courier_id' => $courier?->id,
                'apartment_id' => $apartment?->id,
                'assigned_at' => $courier ? now() : null,
                'eta_at' => null,
                'collected_amount' => $paid ? '170000' : null,
                'collected_at' => $paid ? now() : null,
                'confirmed_at' => $payment === PaymentStatus::Confirmed ? now() : null,
                'delivery_code' => null,
                'failed_reason' => $status === OrderStatus::Failed ? 'no_answer' : null,
            ])->save();

            if ($order->items()->doesntExist()) {
                $order->items()->create([
                    'product_name' => 'Test mahsulot',
                    'variant_name' => '1 dona',
                    'price' => '150000',
                    'quantity' => 1,
                ]);
            }
        });
    }
}
