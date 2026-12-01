<?php

namespace Tests\Concerns;

use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Testlar uchun kuryer yaratish: couriers qatori to'g'ridan-to'g'ri yoziladi (model/fabrika tafsilotlariga bog'lanmaydi). */
trait MakesCouriers
{
    /** Telegramga ulangan mijoz hisobi + kuryer profili. */
    protected function makeCourier(string $status = 'active', ?int $telegramId = null, bool $onShift = false, string $name = 'Test Courier'): User
    {
        $user = User::factory()->create(['name' => $name]);
        $user->forceFill(['telegram_id' => $telegramId ?? random_int(100000, 999999999), 'locale' => 'en'])->save();

        DB::table('couriers')->insert([
            'user_id' => $user->id,
            'phone' => '+998901112233',
            'vehicle' => 'none',
            'status' => $status,
            'on_shift' => $onShift,
            'on_pause' => false,
            'shift_started_at' => $onShift ? now() : null,
            'delivery_rate' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        if ($onShift) {
            DB::table('courier_shifts')->insert([
                'courier_id' => (int) DB::table('couriers')->where('user_id', $user->id)->value('id'),
                'started_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        return $user->fresh();
    }
}
