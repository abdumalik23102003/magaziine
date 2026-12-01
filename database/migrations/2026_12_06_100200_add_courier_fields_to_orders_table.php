<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            // Tashqi kalit 2-fazada couriers jadvali bilan birga qo'shiladi.
            $table->unsignedBigInteger('courier_id')->nullable()->index();
            $table->timestamp('assigned_at')->nullable();
            $table->timestamp('eta_at')->nullable();
            // Mijozdan kuryer olishi kerak bo'lgan summa (online to'lovda 0).
            $table->decimal('cash_due', 12, 2)->default(0);
            // unpaid | collected (kuryer oldi) | confirmed (kassir tasdiqladi)
            $table->string('payment_status', 16)->default('unpaid')->index();
            $table->decimal('collected_amount', 12, 2)->nullable();
            $table->timestamp('collected_at')->nullable();
            $table->foreignId('confirmed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('confirmed_at')->nullable();
            $table->string('delivery_code', 8)->nullable();
            $table->string('failed_reason', 120)->nullable();
            $table->text('courier_note')->nullable();
        });

        Schema::table('order_items', function (Blueprint $table) {
            $table->boolean('is_unavailable')->default(false);
            $table->string('unavailable_reason', 120)->nullable();
        });

        // Eski buyurtmalar: olinadigan summa = jami; bekor qilinganlarda 0; yakunlanganlar tasdiqlangan.
        DB::table('orders')->update(['cash_due' => DB::raw('total_price')]);
        DB::table('orders')->where('status', 'cancelled')->update(['cash_due' => 0]);
        DB::table('orders')->where('status', 'completed')->update(['payment_status' => 'confirmed']);
    }

    public function down(): void
    {
        Schema::table('order_items', function (Blueprint $table) {
            $table->dropColumn(['is_unavailable', 'unavailable_reason']);
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->dropConstrainedForeignId('confirmed_by');
            $table->dropColumn([
                'courier_id', 'assigned_at', 'eta_at', 'cash_due', 'payment_status', 'collected_amount',
                'collected_at', 'confirmed_at', 'delivery_code', 'failed_reason', 'courier_note',
            ]);
        });
    }
};
