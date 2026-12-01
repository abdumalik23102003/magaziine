<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // Xodim (admin/moderator/operator) botda ishlaydigan Telegram. Mijoz `telegram_id` dan butunlay alohida.
            $table->unsignedBigInteger('staff_telegram_id')->nullable()->unique();
            $table->string('staff_telegram_username', 64)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['staff_telegram_id']);
            $table->dropColumn(['staff_telegram_id', 'staff_telegram_username']);
        });
    }
};
