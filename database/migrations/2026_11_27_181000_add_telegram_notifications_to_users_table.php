<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('users', 'telegram_notifications')) {
            Schema::table('users', function (Blueprint $table) {
                $table->boolean('telegram_notifications')->default(false);
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('users', 'telegram_notifications')) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropColumn('telegram_notifications');
            });
        }
    }
};
