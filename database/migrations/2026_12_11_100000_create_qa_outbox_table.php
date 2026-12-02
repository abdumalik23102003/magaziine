<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // QA fake rejimida botdan chiqmoqchi bo'lgan xabarlar jurnali (haqiqiy Telegramga ketmaydi).
        Schema::create('qa_outbox', function (Blueprint $table) {
            $table->id();
            $table->string('chat_id', 32)->index();
            // sendMessage | editMessageText | sendPhoto ...
            $table->string('method', 40);
            $table->text('text')->nullable();
            $table->json('markup')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('qa_outbox');
    }
};
