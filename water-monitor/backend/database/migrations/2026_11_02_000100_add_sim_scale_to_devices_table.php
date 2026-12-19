<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('devices', function (Blueprint $table) {
            // Bench rigs are scale models: multiply litres/flow by this factor
            // so a 1.5 L/min pump behaves like a 9 L/min shower.
            $table->decimal('sim_scale', 8, 3)->default(1.000)->after('pulses_per_litre');
        });
    }

    public function down(): void
    {
        Schema::table('devices', function (Blueprint $table) {
            $table->dropColumn('sim_scale');
        });
    }
};
