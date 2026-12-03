<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** @var list<string> */
    private array $tables = ['orders', 'couriers', 'users'];

    public function up(): void
    {
        foreach ($this->tables as $name) {
            if (! Schema::hasColumn($name, 'apartment_id')) {
                Schema::table($name, function (Blueprint $table) {
                    $table->foreignId('apartment_id')->nullable()->constrained('apartments')->nullOnDelete();
                });
            }
        }

        // Data-migratsiya: hamma narsa "Asosiy apartment" ga ko'chadi (qayta ishga tushsa ham xavfsiz).
        $now = now();
        $id = DB::table('apartments')->where('slug', 'asosiy')->value('id');
        if (! $id) {
            $id = DB::table('apartments')->insertGetId([
                'name' => 'Asosiy apartment',
                'slug' => 'asosiy',
                'radius_km' => 10,
                'is_active' => true,
                'timezone' => 'Asia/Tashkent',
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        DB::table('orders')->whereNull('apartment_id')->update(['apartment_id' => $id]);
        DB::table('couriers')->whereNull('apartment_id')->update(['apartment_id' => $id]);
        DB::table('users')->whereNull('apartment_id')->update(['apartment_id' => $id]);

        DB::table('users')->whereIn('role', ['admin', 'moderator', 'operator'])->pluck('id')->chunk(500)
            ->each(function ($ids) use ($id, $now) {
                $rows = $ids->map(fn ($u) => ['apartment_id' => $id, 'user_id' => $u, 'created_at' => $now, 'updated_at' => $now])->all();
                DB::table('apartment_user')->insertOrIgnore($rows);
            });

        DB::table('products')->pluck('id')->chunk(500)->each(function ($ids) use ($id, $now) {
            $rows = $ids->map(fn ($p) => ['apartment_id' => $id, 'product_id' => $p, 'created_at' => $now, 'updated_at' => $now])->all();
            DB::table('apartment_product')->insertOrIgnore($rows);
        });
    }

    public function down(): void
    {
        foreach ($this->tables as $name) {
            if (Schema::hasColumn($name, 'apartment_id')) {
                Schema::table($name, function (Blueprint $table) {
                    $table->dropConstrainedForeignId('apartment_id');
                });
            }
        }
    }
};
