<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /* Bir joyda ikki punkt bo'lmaydi. NULL lokatsiyalar (hali pin qo'yilmagan) bir-biriga to'sqinlik qilmaydi. */
    public function up(): void
    {
        Schema::table('apartments', function (Blueprint $table) {
            $table->unique(['lat', 'lng'], 'apartments_location_unique');
        });
    }

    public function down(): void
    {
        Schema::table('apartments', function (Blueprint $table) {
            $table->dropUnique('apartments_location_unique');
        });
    }
};
