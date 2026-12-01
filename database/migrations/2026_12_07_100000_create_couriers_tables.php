<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Kuryer = alohida profil. Hisob roli `customer` bo'lib qoladi.
        Schema::create('couriers', function (Blueprint $table) {
            $table->id();
            // Kuryer hisobi o'chib ketmasin: kassa kitobi shunga bog'lanadi (AccountMerger profilni ko'chiradi).
            $table->foreignId('user_id')->unique()->constrained('users')->restrictOnDelete();
            $table->string('phone', 32);
            // none | bike | moto | car
            $table->string('vehicle', 16)->default('none');
            // active | blocked
            $table->string('status', 16)->default('active')->index();
            $table->boolean('on_shift')->default(false)->index();
            $table->boolean('on_pause')->default(false);
            $table->timestamp('shift_started_at')->nullable();
            // Har bir yetkazish uchun kuryer haqi.
            $table->decimal('delivery_rate', 12, 2)->default(0);
            $table->foreignId('added_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('courier_shifts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('courier_id')->constrained('couriers')->cascadeOnDelete();
            $table->timestamp('started_at');
            $table->timestamp('ended_at')->nullable();
            $table->unsignedInteger('orders_count')->default(0);
            $table->decimal('cash_collected', 12, 2)->default(0);
            $table->decimal('cash_handed', 12, 2)->default(0);
            $table->decimal('difference', 12, 2)->default(0);
            $table->foreignId('closed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['courier_id', 'ended_at']);
        });

        // Bir martalik taklif havolasi: bazada faqat token xeshi turadi.
        Schema::create('courier_invites', function (Blueprint $table) {
            $table->id();
            $table->string('token_hash', 64)->unique();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('expires_at');
            $table->foreignId('used_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('used_at')->nullable();
            $table->timestamps();
        });

        // 1-fazada courier_id tashqi kalitsiz qo'shilgan edi.
        if (DB::getDriverName() !== 'sqlite') {
            Schema::table('orders', function (Blueprint $table) {
                $table->foreign('courier_id')->references('id')->on('couriers')->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'sqlite') {
            Schema::table('orders', function (Blueprint $table) {
                $table->dropForeign(['courier_id']);
            });
        }

        Schema::dropIfExists('courier_invites');
        Schema::dropIfExists('courier_shifts');
        Schema::dropIfExists('couriers');
    }
};
