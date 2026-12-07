<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            if (! Schema::hasColumn('orders', 'route_distance_m')) {
                $table->unsignedInteger('route_distance_m')->nullable();
            }
            if (! Schema::hasColumn('orders', 'route_duration_s')) {
                $table->unsignedInteger('route_duration_s')->nullable();
            }
            if (! Schema::hasColumn('orders', 'route_source')) {
                $table->string('route_source', 12)->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            foreach (['route_distance_m', 'route_duration_s', 'route_source'] as $column) {
                if (Schema::hasColumn('orders', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
