<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * FAZA M: zimma (custody) bir buyurtmada bir necha marta ochilib yopilishi mumkin
 * (kuryer olib tashlandi, boshqasi oldi). Shuning uchun (order_id, type) o'rniga (order_id, type, cycle) unikal.
 * collect va earning har doim cycle = 0: ular hanuz bir buyurtmada bir marta.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('courier_transactions', 'cycle')) {
            return;
        }

        Schema::table('courier_transactions', function (Blueprint $table) {
            $table->unsignedSmallInteger('cycle')->default(0)->after('type');
        });

        Schema::table('courier_transactions', function (Blueprint $table) {
            $table->unique(['order_id', 'type', 'cycle']);
        });

        Schema::table('courier_transactions', function (Blueprint $table) {
            $table->dropUnique(['order_id', 'type']);
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('courier_transactions', 'cycle')) {
            return;
        }

        Schema::table('courier_transactions', function (Blueprint $table) {
            $table->unique(['order_id', 'type']);
        });

        Schema::table('courier_transactions', function (Blueprint $table) {
            $table->dropUnique(['order_id', 'type', 'cycle']);
            $table->dropColumn('cycle');
        });
    }
};
