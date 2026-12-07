<?php

namespace Database\Seeders\Demo;

use App\Enums\CourierStatus;
use App\Enums\UserRole;
use App\Models\Apartment;
use App\Models\Brand;
use App\Models\Courier;
use App\Models\User;
use Illuminate\Database\Seeder;

/** Xodimlar, hamkor, mijozlar va kuryerlar. Soxta telegram_id 9000000001... dan boshlanadi (haqiqiy odamga xabar ketmaydi). */
class DemoPeopleSeeder extends Seeder
{
    private const FIRST_TELEGRAM_ID = 9000000001;

    private int $telegram = 0;

    public function run(): void
    {
        $people = require __DIR__.'/data/people.php';
        $domain = $people['domain'];
        $apartments = Apartment::query()->pluck('id', 'slug');
        $main = Apartment::main();

        $admin = $this->staff('admin', 'Admin', UserRole::Admin, $domain);
        $moderator = $this->staff('moderator', 'Moderator', UserRole::Moderator, $domain);
        $all = [$main->id, ...$apartments->only(['chilonzor', 'yunusobod', 'sergeli', 'yakkasaroy-yopiq'])->values()->all()];
        $admin->apartments()->syncWithoutDetaching($all);
        $moderator->apartments()->syncWithoutDetaching($all);

        foreach (['chilonzor' => 1, 'yunusobod' => 2, 'sergeli' => 3] as $slug => $n) {
            $this->staff('operator'.$n, 'Operator '.$n, UserRole::Operator, $domain)->apartments()->syncWithoutDetaching([$apartments[$slug]]);
        }

        $partner = $this->staff('partner', 'Partner', UserRole::Partner, $domain);
        $partner->brands()->syncWithoutDetaching([Brand::query()->where('name', 'FoodMart Farm')->value('id')]);

        foreach ($people['customers'] as [$key, $name, $phone, $locale, $telegram]) {
            $user = $this->account($key.'@'.$domain, $name, $phone, UserRole::Customer, $locale);

            if ($telegram) {
                $this->fakeTelegram($user);
            }
        }

        $this->account('candidate@'.$domain, 'Nomzod Mijoz', '+998901999999', UserRole::Customer, null);

        foreach ($people['couriers'] as [$key, $name, $phone, $vehicle, $rate, $slug, $state]) {
            $user = $this->account($key.'@'.$domain, $name, $phone, UserRole::Customer, null);
            $this->fakeTelegram($user);

            $courier = new Courier(['user_id' => $user->id, 'phone' => $phone, 'vehicle' => $vehicle, 'delivery_rate' => $rate]);
            $courier->forceFill([
                'apartment_id' => $apartments[$slug],
                'added_by' => $admin->id,
                'status' => $state === 'blocked' ? CourierStatus::Blocked : CourierStatus::Active,
                'on_shift' => in_array($state, ['on', 'pause'], true),
                'on_pause' => $state === 'pause',
                'shift_started_at' => in_array($state, ['on', 'pause'], true) ? now() : null,
            ])->save();

            if ($courier->on_shift) {
                $courier->shifts()->create(['started_at' => now()]);
            }
        }
    }

    private function staff(string $key, string $name, UserRole $role, string $domain): User
    {
        return $this->account("{$key}@{$domain}", $name, '+998900'.str_pad((string) (User::query()->count() + 100), 6, '0', STR_PAD_LEFT), $role, null);
    }

    private function account(string $email, string $name, string $phone, UserRole $role, ?string $locale): User
    {
        $user = User::factory()->create([
            'name' => $name, 'email' => $email, 'phone' => $phone, 'password' => 'password', 'role' => $role, 'locale' => $locale,
        ]);

        return $user;
    }

    private function fakeTelegram(User $user): void
    {
        $user->forceFill([
            'telegram_id' => self::FIRST_TELEGRAM_ID + $this->telegram++,
            'telegram_notifications' => true,
            'locale' => $user->locale ?? 'uz',
        ])->save();
    }
}
