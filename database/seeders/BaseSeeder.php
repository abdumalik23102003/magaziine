<?php

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Models\Apartment;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Database\Seeder;

/** Productionga xavfsiz ma'lumotnoma: birliklar, asosiy punkt, javob shablonlari va (ixtiyoriy) birinchi admin. Demo hisoblar yaratmaydi. */
class BaseSeeder extends Seeder
{
    public function run(): void
    {
        foreach ([['Kilogram', 'kg'], ['Piece', 'pcs'], ['Litre', 'l']] as [$name, $short]) {
            Unit::query()->firstOrCreate(['short_name' => $short], ['name' => $name]);
        }

        Apartment::query()->firstOrCreate(['slug' => Apartment::MAIN_SLUG], [
            'name' => 'Asosiy apartment',
            'radius_km' => 10,
            'is_active' => true,
            'timezone' => 'Asia/Tashkent',
        ]);

        $this->call(CannedReplySeeder::class);

        $email = config('demo.admin_email');
        $password = config('demo.admin_password');

        if (filled($email) && filled($password) && ! User::query()->where('email', $email)->exists()) {
            User::factory()->create(['name' => 'Admin', 'email' => $email, 'password' => $password, 'role' => UserRole::Admin]);
        }
    }
}
