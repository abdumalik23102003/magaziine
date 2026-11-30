<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Oldingi vaqtinchalik migratsiyalar ba'zi ustunlarni qo'shib bo'lgan bo'lishi mumkin: bor ustun qayta qo'shilmaydi.
        $hasPassword = Schema::hasColumn('users', 'has_password');
        $hasNotifications = Schema::hasColumn('users', 'telegram_notifications');
        $hasLocale = Schema::hasColumn('users', 'locale');

        Schema::table('users', function (Blueprint $table) use ($hasPassword, $hasNotifications, $hasLocale) {
            // false: hisob Telegramda yaratilgan va foydalanuvchi hali parol qo'ymagan.
            if (! $hasPassword) {
                $table->boolean('has_password')->default(true);
            }
            if (! $hasNotifications) {
                $table->boolean('telegram_notifications')->default(true);
            }
            if (! $hasLocale) {
                $table->string('locale', 5)->nullable();
            }
        });

        // Eski ustunning standarti "o'chiq" edi: buyurtma xabarlari yoqiq bo'lishi kerak.
        if ($hasNotifications) {
            Schema::table('users', function (Blueprint $table) {
                $table->boolean('telegram_notifications')->default(true)->change();
            });
            DB::table('users')->update(['telegram_notifications' => true]);
        }

        // Telegramda ochilgan (emaili yo'q) hisoblarda foydalanuvchi biladigan parol yo'q.
        DB::table('users')->whereNotNull('telegram_id')->whereNull('email')->update(['has_password' => false]);

        Schema::create('telegram_tokens', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('purpose', 16);
            $table->string('token_hash', 64)->unique();
            $table->timestamp('expires_at');
            $table->timestamp('used_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('telegram_tokens');

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['has_password', 'telegram_notifications', 'locale']);
        });
    }
};
