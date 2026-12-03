<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Bot rejimi: customer | courier (bo'sh bo'lsa faol kuryer uchun courier, boshqalar uchun customer). */
    public function up(): void
    {
        if (Schema::hasColumn('users', 'bot_mode')) {
            return;
        }

        Schema::table('users', function (Blueprint $table): void {
            $table->string('bot_mode', 16)->nullable();
        });
    }

    public function down(): void
    {
        if (Schema::hasColumn('users', 'bot_mode')) {
            Schema::table('users', function (Blueprint $table): void {
                $table->dropColumn('bot_mode');
            });
        }
    }
};
