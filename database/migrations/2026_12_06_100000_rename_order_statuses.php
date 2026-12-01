<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('orders')->where('status', 'processing')->update(['status' => 'preparing']);
        DB::table('orders')->where('status', 'shipped')->update(['status' => 'on_the_way']);
    }

    /** Yangi holatlar eng yaqin eskisiga qaytariladi. */
    public function down(): void
    {
        $back = [
            'preparing' => 'processing', 'ready' => 'processing', 'assigned' => 'processing',
            'on_the_way' => 'shipped', 'arrived' => 'shipped',
            'confirmed' => 'pending', 'delivered' => 'completed', 'failed' => 'cancelled',
        ];

        foreach ($back as $new => $old) {
            DB::table('orders')->where('status', $new)->update(['status' => $old]);
        }
    }
};
