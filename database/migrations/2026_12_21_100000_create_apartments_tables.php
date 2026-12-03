<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('apartments', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->string('address')->nullable();
            $table->decimal('lat', 10, 7)->nullable();
            $table->decimal('lng', 10, 7)->nullable();
            $table->decimal('radius_km', 6, 2)->default(10);
            $table->boolean('is_active')->default(true);
            $table->string('timezone')->default('Asia/Tashkent');
            $table->string('phone')->nullable();
            $table->timestamps();
        });

        // Xodim (admin/moderator/operator) bir necha nuqtada ishlashi mumkin.
        Schema::create('apartment_user', function (Blueprint $table) {
            $table->id();
            $table->foreignId('apartment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['apartment_id', 'user_id']);
        });

        // Mahsulot nuqtada: qoldiq (null = umumiy qoldiq) va ixtiyoriy narx (null = umumiy narx).
        Schema::create('apartment_product', function (Blueprint $table) {
            $table->id();
            $table->foreignId('apartment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('stock')->nullable();
            $table->decimal('price', 12, 2)->nullable();
            $table->timestamps();
            $table->unique(['apartment_id', 'product_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('apartment_product');
        Schema::dropIfExists('apartment_user');
        Schema::dropIfExists('apartments');
    }
};
