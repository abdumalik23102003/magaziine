<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('order_status_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->string('from_status', 32)->nullable();
            $table->string('to_status', 32);
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            // customer | courier | staff | system
            $table->string('actor_type', 16)->default('system');
            $table->string('note', 500)->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['order_id', 'created_at']);
        });

        // Eski buyurtmalar: hozirgi holati bilan bitta boshlang'ich yozuv.
        DB::table('orders')->orderBy('id')->chunkById(500, function ($orders): void {
            DB::table('order_status_logs')->insert($orders->map(fn ($order): array => [
                'order_id' => $order->id,
                'from_status' => null,
                'to_status' => $order->status,
                'actor_id' => null,
                'actor_type' => 'system',
                'note' => 'backfill',
                'created_at' => $order->created_at,
            ])->all());
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_status_logs');
    }
};
